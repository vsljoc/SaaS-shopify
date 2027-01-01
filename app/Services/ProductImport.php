<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Requests\ImportedProduct;
use App\Models\Tenant\SiteCategory;
use App\Models\Tenant;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Support\Rupees;
use App\Support\TenantScope;
use Illuminate\Validation\ValidationException;

/**
 * Products from a CSV file: our own columns, or the file Shopify exports. Rows with the same handle (or name, when there
 * is no handle) are one product with variants. A product whose SKU is in the shop already is updated.
 */
final class ProductImport
{
    public const MOST = 500;

    /** our field => headings that mean it, in small letters */
    private const COLUMNS = [
        'handle' => ['handle'], 'name' => ['name', 'title', 'product name'], 'description' => ['description', 'body (html)', 'body html'], 'short_description' => ['short description'],
        'price' => ['price', 'variant price', 'selling price'], 'compare_at' => ['mrp', 'compare at', 'variant compare at price', 'compare at price'], 'sku' => ['sku', 'variant sku'],
        'stock_quantity' => ['stock', 'quantity', 'variant inventory qty', 'inventory'], 'status' => ['status'], 'published' => ['published'], 'tags' => ['tags'], 'category' => ['category', 'type'],
        'weight_grams' => ['weight in grams', 'weight (g)', 'variant grams'], 'gst' => ['gst', 'gst rate', 'gst %'], 'hsn_code' => ['hsn', 'hsn code'],
        'option1' => ['option 1 name', 'option1 name'], 'value1' => ['option 1 value', 'option1 value'], 'option2' => ['option 2 name', 'option2 name'], 'value2' => ['option 2 value', 'option2 value'],
        'option3' => ['option 3 name', 'option3 name'], 'value3' => ['option 3 value', 'option3 value'],
    ];

    /** The first line of the sample file. */
    public const HEADINGS = ['Name', 'Description', 'Price', 'MRP', 'SKU', 'Stock', 'Status', 'Category', 'Tags', 'GST %', 'HSN code', 'Weight in grams', 'Option 1 name', 'Option 1 value'];

    public function __construct(private readonly SiteProductService $products) {}

    /** @return array{added: int, updated: int, problems: list<array{line: int, name: string, why: string}>} */
    public function run(User $actor, Tenant $site, string $csv, bool $save): array
    {
        $this->products->ensureCanManage($actor, $site);
        $groups = $this->read($csv);
        [$skus, $categories] = TenantScope::run($site, static fn (): array => [
            SiteProductVariant::query()->whereNotNull('sku')->pluck('product_id', 'sku')->all(),
            SiteCategory::query()->pluck('id', 'name')->mapWithKeys(static fn ($id, $name): array => [mb_strtolower((string) $name) => (int) $id])->all(),
        ]);
        $done = ['added' => 0, 'updated' => 0, 'problems' => []];
        $seen = [];
        foreach ($groups as $rows) {
            $first = $rows[0];
            try {
                $fields = $this->fields($rows, $categories);
                $mine = array_values(array_filter(array_map(static fn (array $r): string => mb_strtoupper(trim($r['sku'] ?? '')), $rows)));
                foreach ($mine as $sku) {
                    if (isset($seen[$sku])) {
                        throw ValidationException::withMessages(['sku' => 'The SKU '.$sku.' is in this file twice.']);
                    }
                    $seen[$sku] = true;
                }
                $known = array_values(array_unique(array_filter(array_map(static fn (string $sku) => $skus[$sku] ?? null, $mine))));
                if ($known !== [] && (count($known) > 1 || isset($fields['options']))) {
                    throw ValidationException::withMessages(['sku' => 'This SKU is in your shop already, in a product with variants. Change it there.']);
                }
                $known === [] ? $this->add($actor, $site, $fields, $save) : $this->change($actor, $site, (int) $known[0], $first, $fields, $save);
                $done[$known === [] ? 'added' : 'updated']++;
            } catch (ValidationException $problem) {
                $done['problems'][] = ['line' => $first['line'], 'name' => mb_substr($first['name'] ?? '', 0, 80), 'why' => collect($problem->errors())->flatten()->first()];
            }
        }

        return $done;
    }

    private function add(User $actor, Tenant $site, array $fields, bool $save): void
    {
        $data = ImportedProduct::check($fields);
        if ($save) {
            $this->products->create($actor, $site, $data);

            return;
        }
        $skus = isset($fields['options']) ? array_column($fields['variants'], 'sku') : [$fields['sku'] ?? null];
        $refused = TenantScope::run($site, fn (): array => app(\App\Repositories\SiteProductRepository::class)->refusals(null, (string) $data['name'], array_filter(array_map(static fn ($s): string => mb_strtoupper((string) $s), $skus))));
        if ($refused !== []) {
            throw ValidationException::withMessages($refused);
        }
    }

    /** Only what the file has a column for changes; everything else stays as it is in the shop. */
    private function change(User $actor, Tenant $site, int $id, array $row, array $fields, bool $save): void
    {
        $now = $this->products->find($actor, $site, $id);
        if (TenantScope::run($site, static fn (): bool => $now->options()->exists())) {
            throw ValidationException::withMessages(['sku' => 'This SKU is in your shop already, in a product with variants. Change it there.']);
        }
        $has = static fn (string $key): bool => trim($row[$key] ?? '') !== '';
        $keep = ['name' => $now->name, 'description' => $now->description, 'price' => Rupees::forInput($now->price_minor), 'status' => $now->status, 'stock_quantity' => $now->stock_quantity];
        foreach ($keep as $key => $value) {
            $fields[$key] = $has($key) || ($key === 'status' && $has('published')) ? $fields[$key] : $value;
        }
        $fields = array_filter($fields, static fn ($value, string $key): bool => isset($keep[$key]) || $value !== null && $value !== [] && $value !== '', ARRAY_FILTER_USE_BOTH);
        $data = ImportedProduct::check($fields);
        // Saying "not sent" keeps it: pictures, tags, the MRP and the rest are not in this file.
        $data['sent'] = ['options' => false, 'gallery' => false, 'details' => false, 'seo' => false, 'featured' => false, 'sku' => true,
            'organisation' => $has('category'), 'tags' => $has('tags'), 'short_description' => $has('short_description'), 'compare_at' => $has('compare_at'),
            'weight' => $has('weight_grams'), 'tax' => $has('gst') || $has('hsn_code')];
        $data['tax_rate'] = $has('gst') ? $data['tax_rate'] : $now->tax_rate;
        $data['hsn_code'] = $has('hsn_code') ? $data['hsn_code'] : $now->hsn_code;
        $data['collections'] = TenantScope::run($site, static fn (): array => $now->collections()->pluck('site_collections.id')->map(static fn ($id): int => (int) $id)->all());
        if ($save) {
            $this->products->update($actor, $site, $id, $data);
        }
    }

    /** @param list<array<string, mixed>> $rows one product @param array<string, int> $categories @return array<string, mixed> */
    private function fields(array $rows, array $categories): array
    {
        $r = $rows[0];
        $get = static fn (string $key): string => trim((string) ($r[$key] ?? ''));
        $category = $get('category');
        if ($category !== '' && ! isset($categories[mb_strtolower($category)])) {
            throw ValidationException::withMessages(['category' => 'There is no category “'.mb_substr($category, 0, 60).'” in your shop. Add it first, or leave this empty.']);
        }
        $status = match (true) {
            in_array(mb_strtolower($get('status')), ['published', 'active', 'live'], true) => 'published',
            $get('status') === '' && in_array(mb_strtolower($get('published')), ['true', 'yes', '1'], true) => 'published',
            in_array(mb_strtolower($get('status')), ['', 'draft', 'archived'], true) => 'draft',
            default => $get('status'),
        };
        $gst = rtrim(trim($get('gst')), '% ');
        $fields = ['name' => $get('name'), 'description' => $this->plain($get('description')) ?: $get('name'), 'price' => $this->amount($get('price')), 'compare_at' => $this->amount($get('compare_at')), 'sku' => $get('sku'),
            'stock_quantity' => $get('stock_quantity') === '' ? '0' : $get('stock_quantity'), 'status' => $status, 'tags' => $get('tags') === '' ? null : $get('tags'), 'categories' => $category === '' ? null : [$categories[mb_strtolower($category)]],
            'weight_grams' => in_array($get('weight_grams'), ['', '0', '0.0'], true) ? null : (is_numeric($get('weight_grams')) ? (int) round((float) $get('weight_grams')) : $get('weight_grams')),
            'tax_rate' => $gst === '' ? null : (is_numeric($gst) ? (int) round((float) $gst * 100) : $gst), 'hsn_code' => $get('hsn_code') ?: null, 'short_description' => $get('short_description') ?: null];
        $names = array_values(array_filter([$get('option1'), $get('option2'), $get('option3')], static fn (string $n): bool => $n !== ''));
        if ($names === [] || ($names === ['Title'] && $get('value1') === 'Default Title')) {
            if (count($rows) > 1 && trim((string) ($rows[1]['price'] ?? '')) !== '') {
                throw ValidationException::withMessages(['name' => 'This product is in the file twice. For variants, fill in the option names and values.']);
            }

            return array_filter($fields, static fn ($v): bool => $v !== null);
        }
        $options = array_map(static fn (string $name): array => ['name' => $name, 'values' => []], $names);
        $variants = [];
        foreach ($rows as $row) {
            $labels = array_map(static fn (int $i): string => trim((string) ($row['value'.($i + 1)] ?? '')), array_keys($names));
            if (array_filter($labels) === []) {
                continue; // A line of Shopify's file that only adds a picture.
            }
            if (in_array('', $labels, true)) {
                throw ValidationException::withMessages(['options' => 'On line '.$row['line'].' an option has no value.']);
            }
            foreach ($labels as $i => $label) {
                in_array($label, array_column($options[$i]['values'], 'label'), true) ?: $options[$i]['values'][] = ['label' => $label];
            }
            $price = $this->amount(trim((string) ($row['price'] ?? '')));
            $variants[] = ['key' => json_encode($labels, JSON_UNESCAPED_UNICODE), 'sku' => trim((string) ($row['sku'] ?? '')), 'price' => $price === $fields['price'] ? '' : $price, 'stock' => trim((string) ($row['stock_quantity'] ?? '')) ?: '0', 'active' => '1'];
        }
        unset($fields['sku'], $fields['stock_quantity']);

        return array_filter($fields, static fn ($v): bool => $v !== null) + ['options' => $options, 'variants' => $variants];
    }

    /** 1,450.00 and ₹ 1450 as the form wants them. */
    private function amount(string $value): string
    {
        return trim(str_replace(['₹', 'Rs.', 'INR'], '', $value));
    }

    private function plain(string $html): string
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('~<(?:br|/p|/li|/h\d|/div)[^>]*>~i', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /** @return list<list<array<string, mixed>>> the rows of each product, in the order of the file */
    private function read(string $csv): array
    {
        $csv = preg_replace('/\A\xEF\xBB\xBF/', '', $csv);
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252'); // What Excel saves when nobody chose UTF-8.
        }
        $file = fopen('php://temp', 'r+');
        fwrite($file, $csv);
        rewind($file);
        $head = (string) strtok($csv, "\r\n");
        $by = substr_count($head, ';') > substr_count($head, ',') ? ';' : ',';
        $columns = [];
        foreach (fgetcsv($file, null, $by, '"', '') ?: [] as $i => $heading) {
            $heading = mb_strtolower(trim((string) $heading));
            foreach (self::COLUMNS as $field => $names) {
                if (in_array($heading, $names, true) && ! in_array($field, $columns, true)) {
                    $columns[$i] = $field;
                }
            }
        }
        if (array_diff(['name', 'price'], $columns) !== []) {
            throw ValidationException::withMessages(['file' => 'The first line needs at least the headings Name and Price. Download the sample file to see how it looks.']);
        }
        $groups = [];
        for ($line = 2; ($cells = fgetcsv($file, null, $by, '"', '')) !== false; $line++) {
            $row = ['line' => $line];
            foreach ($columns as $i => $field) {
                $row[$field] = (string) ($cells[$i] ?? '');
            }
            if (trim(implode('', array_diff_key($row, ['line' => 1]))) === '') {
                continue;
            }
            $key = mb_strtolower(trim($row['handle'] ?? '') ?: trim($row['name']));
            $groups[$key === '' ? 'line '.$line : $key][] = $row;
        }
        if ($groups === [] || count($groups) > self::MOST) {
            throw ValidationException::withMessages(['file' => $groups === [] ? 'There are no products in this file.' : 'This file has '.number_format(count($groups)).' products. Split it into files of '.self::MOST.'.']);
        }

        return array_values($groups);
    }
}
