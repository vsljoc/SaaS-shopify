<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Catalogue\CatalogueRequest;
use App\Models\Tenant\SiteProductOption;
use App\Models\Tenant\SiteProductVariant;
use App\Support\Rupees;
use App\Support\VariantPlanner;
use Illuminate\Validation\Validator;

/**
 * Create or edit a product: basics, price and MRP, gallery (media ids from the site's library plus
 * optional uploads), options and the variant table, details rows, tags, categories (one primary),
 * collections and SEO. References to other rows (media, categories, collections, SKUs used by other
 * products) are checked inside the site by the repository.
 *
 * Without options, `stock_quantity` and `sku` belong to the single Default variant, so a client that
 * posts only the old fields (name, description, price, stock_quantity, status) keeps working; parts
 * of the form it did not send are left as they are.
 */
class SiteProductRequest extends CatalogueRequest
{
    use Concerns\AsksTheSite;

    public const MAX_IMAGES = 20;
    public const MAX_UPLOADS = 10;
    public const MAX_DETAILS = 30;
    public const MAX_TAGS = 20;
    public const MAX_CATEGORIES = 30;
    public const SKU_PATTERN = '/\A[A-Z0-9][A-Z0-9._\/-]*\z/';

    protected function prepareForValidation(): void
    {
        $merge = [
            'name' => self::line($this->input('name')),
            'description' => self::text($this->input('description')),
            'short_description' => self::text($this->input('short_description')),
            'price' => Rupees::normalize($this->input('price')),
            'compare_at' => Rupees::normalize($this->input('compare_at')),
            'sku' => self::sku($this->input('sku')),
            'seo_title' => self::line($this->input('seo_title')),
            'seo_description' => self::line($this->input('seo_description')),
            'primary_category' => $this->input('primary_category') === '' ? null : $this->input('primary_category'),
            'stock_was' => $this->input('stock_was') === '' ? null : $this->input('stock_was'),
        ];

        // Options: drop blank values and options that have neither a name nor a value.
        $options = $this->input('options');
        if (is_array($options)) {
            $clean = [];
            foreach ($options as $option) {
                if (! is_array($option)) {
                    continue;
                }
                $values = [];
                foreach (is_array($option['values'] ?? null) ? $option['values'] : [] as $value) {
                    if (! is_array($value)) {
                        continue;
                    }
                    $label = self::line($value['label'] ?? '');
                    if (! is_string($label) || $label === '') {
                        continue;
                    }
                    $swatch = is_string($value['swatch'] ?? null) ? strtolower(trim($value['swatch'])) : '';
                    $values[] = ['label' => $label, 'swatch' => $swatch === '' ? null : $swatch];
                }
                $name = self::line($option['name'] ?? '');
                if ((! is_string($name) || $name === '') && $values === []) {
                    continue;
                }
                $clean[] = ['name' => $name, 'swatches' => ! empty($option['swatches']), 'values' => $values];
            }
            $merge['options'] = $clean;
        }

        $variants = $this->input('variants');
        if (is_array($variants)) {
            $merge['variants'] = array_values(array_map(static fn ($row) => is_array($row) ? array_merge($row, [
                'sku' => self::sku($row['sku'] ?? null),
                'price' => Rupees::normalize($row['price'] ?? null),
                'media_id' => ($row['media_id'] ?? '') === '' ? null : $row['media_id'],
                'id' => ($row['id'] ?? '') === '' ? null : $row['id'],
                'stock_was' => ($row['stock_was'] ?? '') === '' ? null : $row['stock_was'],
            ]) : $row, $variants));
        }

        $images = $this->input('images');
        if (is_array($images)) {
            $seen = [];
            $merge['images'] = array_values(array_filter(array_map(static function ($row) use (&$seen) {
                if (! is_array($row) || ! isset($row['media_id']) || $row['media_id'] === '' || isset($seen[(string) $row['media_id']])) {
                    return null;
                }
                $seen[(string) $row['media_id']] = true;

                return ['media_id' => $row['media_id'], 'alt' => self::line($row['alt'] ?? '') ?? ''];
            }, $images)));
        }

        $details = $this->input('details');
        if (is_array($details)) {
            $merge['details'] = array_values(array_filter(array_map(static fn ($row) => is_array($row)
                ? ['label' => self::line($row['label'] ?? '') ?? '', 'value' => self::line($row['value'] ?? '') ?? '']
                : null, $details), static fn ($row) => $row !== null && ($row['label'] !== '' || $row['value'] !== '')));
        }

        foreach (['categories', 'collections'] as $list) {
            $ids = $this->input($list);
            if (is_array($ids)) {
                $merge[$list] = array_values(array_unique(array_filter($ids, static fn ($id) => $id !== null && $id !== '')));
            }
        }

        $tags = $this->input('tags');
        if (is_string($tags) || $tags === null) {
            $merge['tag_list'] = self::tags((string) $tags);
        } elseif (is_array($tags)) {
            $merge['tag_list'] = self::tags(implode(',', array_filter($tags, 'is_string')));
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $amount = ['nullable', 'regex:'.Rupees::PATTERN];

        return [
            'name' => ['required', 'string', 'max:160'],
            'short_description' => ['nullable', 'string', 'max:300'],
            'description' => ['required', 'string', 'max:4000'],
            'price' => ['required', 'regex:'.Rupees::PATTERN],
            'compare_at' => $amount,
            'status' => ['required', 'in:draft,published'],
            'featured' => ['nullable', 'boolean'],
            'weight_grams' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'tax_rate' => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\Gst::RATES)],
            'hsn_code' => ['nullable', 'string', 'regex:/^(?:[0-9]{4}|[0-9]{6}|[0-9]{8})$/'],
            'sku' => ['nullable', 'string', 'max:64', 'regex:'.self::SKU_PATTERN],
            'stock_quantity' => $this->hasOptions() ? ['nullable'] : ['required', 'integer', 'min:0', 'max:1000000'],
            'stock_was' => ['nullable', 'integer', 'min:0'],

            'options' => ['nullable', 'array', 'max:'.SiteProductOption::MAX_OPTIONS],
            'options.*.name' => ['required', 'string', 'max:40'],
            'options.*.swatches' => ['boolean'],
            'options.*.values' =>['required', 'array', 'min:1', 'max:'.SiteProductOption::MAX_VALUES],
            'options.*.values.*.label' => ['required', 'string', 'max:40'],
            'options.*.values.*.swatch' => ['nullable', 'regex:/\A#[0-9a-f]{6}\z/'],

            'variants' => ['nullable', 'array', 'max:'.SiteProductVariant::MAX_VARIANTS],
            'variants.*.key' => ['required', 'string', 'max:2000'],
            'variants.*.id' => ['nullable', 'integer', 'min:1'],
            'variants.*.sku' => ['nullable', 'string', 'max:64', 'regex:'.self::SKU_PATTERN],
            'variants.*.price' => $amount,
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants.*.stock_was' => ['nullable', 'integer', 'min:0'],
            'variants.*.active' => ['nullable', 'boolean'],
            'variants.*.media_id' => ['nullable', 'integer', 'min:1'],

            'images' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            'images.*.media_id' => ['required', 'integer', 'min:1'],
            'images.*.alt' => ['nullable', 'string', 'max:200'],
            'new_images' => ['nullable', 'array', 'max:'.self::MAX_UPLOADS],
            'new_images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'],

            'details' => ['nullable', 'array', 'max:'.self::MAX_DETAILS],
            'details.*.label' => ['required', 'string', 'max:60'],
            'details.*.value' => ['required', 'string', 'max:300'],

            'tag_list' => ['array', 'max:'.self::MAX_TAGS],
            'tag_list.*' => ['string', 'max:40'],

            'categories' => ['nullable', 'array', 'max:'.self::MAX_CATEGORIES],
            'categories.*' => ['integer', 'min:1'],
            'primary_category' => ['nullable', 'integer', 'min:1'],
            'collections' => ['nullable', 'array', 'max:50'],
            'collections.*' => ['integer', 'min:1'],

            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:160'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->askSite($validator, function (): array {
            $skus = $this->hasOptions()
                ? collect((array) $this->input('variants'))->mapWithKeys(static fn ($row, $k): array => ["variants.$k.sku" => is_array($row) ? ($row['sku'] ?? null) : null])->all()
                : ['sku' => $this->input('sku')];
            $name = $this->input('name');

            return app(\App\Repositories\SiteProductRepository::class)->refusals(
                $this->route('productId') === null ? null : (int) $this->route('productId'), is_string($name) ? $name : '',
                array_filter($skus, static fn ($sku): bool => is_string($sku) && $sku !== ''));
        });
        $validator->after(function (Validator $v): void {
            $errors = $v->errors();
            $price = $this->input('price');
            $mrp = $this->input('compare_at');
            if (! $errors->hasAny(['price', 'compare_at']) && is_string($mrp) && $mrp !== '' && is_string($price)
                && Rupees::toMinor($mrp) <= Rupees::toMinor($price)) {
                $errors->add('compare_at', 'The MRP must be more than the price, or leave it empty.');
            }

            $options = $this->input('options');
            $optionErrors = array_filter(array_keys($errors->messages()), static fn (string $k): bool => $k === 'options' || str_starts_with($k, 'options.'));
            if (is_array($options) && $optionErrors === []) {
                $names = [];
                foreach ($options as $i => $option) {
                    $name = mb_strtolower((string) $option['name']);
                    if (isset($names[$name])) {
                        $errors->add("options.$i.name", 'Each option needs its own name. "'.$option['name'].'" is used twice.');
                    }
                    $names[$name] = true;
                    $labels = [];
                    foreach ($option['values'] as $j => $value) {
                        $label = mb_strtolower((string) $value['label']);
                        if (isset($labels[$label])) {
                            $errors->add("options.$i.values.$j.label", '"'.$value['label'].'" is listed twice under '.$option['name'].'.');
                        }
                        $labels[$label] = true;
                    }
                }
                $count = VariantPlanner::count($options);
                if ($count > SiteProductVariant::MAX_VARIANTS) {
                    $errors->add('options', 'These options make '.number_format($count).' variants. A product can have up to '.SiteProductVariant::MAX_VARIANTS.'; remove some values.');
                }
            }

            $skus = [];
            foreach (is_array($this->input('variants')) && $this->hasOptions() ? $this->input('variants') : [] as $k => $row) {
                $sku = is_array($row) ? ($row['sku'] ?? null) : null;
                if (is_string($sku) && $sku !== '') {
                    if (isset($skus[$sku])) {
                        $errors->add("variants.$k.sku", 'Each variant needs its own SKU. '.$sku.' is used twice.');
                    }
                    $skus[$sku] = true;
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Give the product a name.',
            'hsn_code.regex' => 'An HSN code has 4, 6 or 8 digits.',
            'name.max' => 'Keep the name to 160 characters.',
            'short_description.max' => 'Keep the short description to 300 characters.',
            'description.required' => 'Write a short description.',
            'description.max' => 'Keep the description to 4,000 characters.',
            'price.required' => 'Enter a price in rupees.',
            'price.regex' => 'Enter the price in rupees, like 1450 or 1,450.50, with at most 2 decimal places.',
            'compare_at.regex' => 'Enter the MRP in rupees, like 1650, or leave it empty.',
            'status.required' => 'Choose Draft or Published.',
            'status.in' => 'Choose Draft or Published.',
            'sku.max' => 'Keep the SKU to 64 characters.',
            'sku.regex' => 'Use letters, numbers, hyphens, dots or slashes in the SKU, like VAR-CHN-01.',
            'stock_quantity.required' => 'Enter how many are in stock. Use 0 if none are ready.',
            'stock_quantity.integer' => 'Enter stock as a whole number.',
            'stock_quantity.min' => 'Stock can\'t be below 0.',
            'stock_quantity.max' => 'Stock can be at most 1,000,000.',
            'options.max' => 'A product can have up to 3 options, like Colour, Size and Fabric.',
            'options.*.name.required' => 'Give this option a name, like Colour or Size.',
            'options.*.name.max' => 'Keep the option name to 40 characters.',
            'options.*.values.required' => 'Add at least one value to this option, or remove it.',
            'options.*.values.min' => 'Add at least one value to this option, or remove it.',
            'options.*.values.max' => 'An option can have up to 30 values.',
            'options.*.values.*.label.max' => 'Keep each value to 40 characters.',
            'options.*.values.*.swatch.regex' => 'Write the swatch colour as # and six digits or letters a–f, like #2e3a5c.',
            'variants.max' => 'A product can have up to 100 variants.',
            'variants.*.key.*' => 'The variant table is out of date. Reload the page and try again.',
            'variants.*.id.*' => 'The variant table is out of date. Reload the page and try again.',
            'variants.*.stock_was.*' => 'The variant table is out of date. Reload the page and try again.',
            'variants.*.sku.max' => 'Keep the SKU to 64 characters.',
            'variants.*.sku.regex' => 'Use letters, numbers, hyphens, dots or slashes in the SKU, like VAR-CHN-01.',
            'variants.*.price.regex' => 'Enter the price in rupees, like 1450, or leave it empty to use the product price.',
            'variants.*.stock.required' => 'Enter the stock for this variant. Use 0 if none are ready.',
            'variants.*.stock.integer' => 'Enter stock as a whole number.',
            'variants.*.stock.min' => 'Stock can\'t be below 0.',
            'variants.*.stock.max' => 'Stock can be at most 1,000,000.',
            'variants.*.media_id.*' => 'Choose the variant\'s picture from this product\'s pictures.',
            'images.max' => 'A product can have up to '.self::MAX_IMAGES.' pictures.',
            'images.*.media_id.*' => 'This picture is no longer in your media library. Remove it and choose another.',
            'images.*.alt.max' => 'Keep each picture description to 200 characters.',
            'new_images.max' => 'Upload up to '.self::MAX_UPLOADS.' pictures at a time.',
            'new_images.*.uploaded' => 'A picture did not upload. Try again with files of 8 MB or less.',
            'new_images.*.file' => 'Choose JPG, PNG or WebP pictures.',
            'new_images.*.image' => 'Choose JPG, PNG or WebP pictures.',
            'new_images.*.mimes' => 'Choose JPG, PNG or WebP pictures.',
            'new_images.*.mimetypes' => 'Choose JPG, PNG or WebP pictures.',
            'new_images.*.max' => 'Choose pictures of 8 MB or less.',
            'details.max' => 'A product can have up to '.self::MAX_DETAILS.' detail rows.',
            'details.*.label.required' => 'Fill in the label for this row, like Fabric, or clear the row.',
            'details.*.label.max' => 'Keep each label to 60 characters.',
            'details.*.value.required' => 'Fill in the value for this row, or clear the row.',
            'details.*.value.max' => 'Keep each value to 300 characters.',
            'tag_list.max' => 'Keep to '.self::MAX_TAGS.' tags.',
            'tag_list.*.max' => 'Keep each tag to 40 characters.',
            'categories.max' => 'A product can be in up to '.self::MAX_CATEGORIES.' categories.',
            'categories.*' => 'One of the categories is no longer in your shop. Reload the page.',
            'primary_category.*' => 'Choose the primary category from the ones you ticked.',
            'collections.*' => 'One of the collections is no longer in your shop. Reload the page.',
            'seo_title.max' => 'Keep the search title to 70 characters.',
            'seo_description.max' => 'Keep the search description to 160 characters.',
        ];
    }

    public function attributes(): array
    {
        return ['stock_quantity' => 'stock', 'compare_at' => 'MRP'];
    }

    /** The validated product, in the shape SiteProductService expects (uploads are separate). */
    public function product(): array
    {
        $d = $this->validated();
        $options = [];
        foreach ($d['options'] ?? [] as $option) {
            $options[] = [
                'name' => $option['name'],
                'values' => array_map(static fn (array $v): array => [
                    'label' => $v['label'],
                    'swatch' => ! empty($option['swatches']) && ! empty($v['swatch']) ? $v['swatch'] : null,
                ], $option['values']),
            ];
        }
        $rows = [];
        foreach ($d['variants'] ?? [] as $row) {
            $labels = json_decode((string) $row['key'], true);
            if (! is_array($labels) || count($labels) !== count($options) || $options === []) {
                continue;
            }
            $values = [];
            foreach (array_values($options) as $i => $option) {
                if (! is_string($labels[$i] ?? null)) {
                    continue 2;
                }
                $values[$option['name']] = trim($labels[$i]);
            }
            $rows[] = [
                'values' => $values,
                'id' => isset($row['id']) ? (int) $row['id'] : null,
                'sku' => ($row['sku'] ?? null) ?: null,
                'price_minor' => isset($row['price']) && $row['price'] !== '' ? Rupees::toMinor((string) $row['price']) : null,
                'stock' => (int) $row['stock'],
                'stock_was' => isset($row['stock_was']) ? (int) $row['stock_was'] : null,
                'active' => (bool) ($row['active'] ?? false),
                'media_id' => isset($row['media_id']) ? (int) $row['media_id'] : null,
            ];
        }
        if ($options === []) {
            $rows = [[
                'values' => [],
                'id' => null,
                'sku' => ($d['sku'] ?? null) ?: null,
                'price_minor' => null,
                'stock' => (int) ($d['stock_quantity'] ?? 0),
                'stock_was' => isset($d['stock_was']) ? (int) $d['stock_was'] : null,
                'active' => true,
                'media_id' => null,
            ]];
        }

        return [
            'name' => $d['name'],
            'short_description' => (string) ($d['short_description'] ?? ''),
            'description' => $d['description'],
            'price_minor' => Rupees::toMinor((string) $d['price']),
            'compare_at_minor' => isset($d['compare_at']) && $d['compare_at'] !== '' ? Rupees::toMinor((string) $d['compare_at']) : null,
            'status' => $d['status'],
            'featured' => $this->boolean('featured'),
            'tax_rate' => isset($d['tax_rate']) && $d['tax_rate'] !== '' ? (int) $d['tax_rate'] : null,
            'hsn_code' => ($d['hsn_code'] ?? null) ?: null,
            'weight_grams' => isset($d['weight_grams']) && $d['weight_grams'] !== '' ? (int) $d['weight_grams'] : null,
            'options' => $options,
            'variants' => $rows,
            'images' => array_map(static fn (array $i): array => ['media_id' => (int) $i['media_id'], 'alt' => (string) ($i['alt'] ?? '')], $d['images'] ?? []),
            'details' => array_map(static fn (array $r): array => ['label' => $r['label'], 'value' => $r['value']], $d['details'] ?? []),
            'tags' => $d['tag_list'] ?? [],
            'categories' => array_map('intval', $d['categories'] ?? []),
            'primary_category' => isset($d['primary_category']) ? (int) $d['primary_category'] : null,
            'collections' => array_map('intval', $d['collections'] ?? []),
            'seo_title' => (string) ($d['seo_title'] ?? ''),
            'seo_description' => (string) ($d['seo_description'] ?? ''),
            // What the form sent: on update, parts an older client did not send stay as they are.
            'sent' => [
                'options' => $this->has('options') || $this->has('options_sent'),
                'sku' => $this->has('sku'),
                'gallery' => $this->has('images') || $this->has('gallery_sent'),
                'organisation' => $this->has('organisation_sent') || $this->has('categories') || $this->has('collections'),
                'details' => $this->has('details') || $this->has('details_sent'),
                'tags' => $this->has('tags'),
                'short_description' => $this->has('short_description'),
                'seo' => $this->has('seo_title') || $this->has('seo_description'),
                'compare_at' => $this->has('compare_at'),
                'featured' => $this->has('featured') || $this->has('featured_sent'),
                'weight' => $this->has('weight_grams'),
                'tax' => $this->has('tax_rate'),
            ],
        ];
    }

    public function hasOptions(): bool
    {
        $options = $this->input('options');

        return is_array($options) && $options !== [];
    }

    private static function sku(mixed $value): mixed
    {
        return is_string($value) ? strtoupper(trim($value)) : $value;
    }

    /** @return list<string> lowercase, unique, in the order typed */
    private static function tags(string $typed): array
    {
        $tags = [];
        foreach (explode(',', $typed) as $tag) {
            $tag = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', ltrim(trim($tag), '#'))));
            if ($tag !== '' && ! in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }
        }

        return $tags;
    }
}
