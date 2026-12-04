<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use App\Models\SiteProduct;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SiteProductVariant;
use App\Site\Sections\RenderContext;
use App\Support\Money;
use App\Support\Stock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;

/**
 * Everything the product page shows beyond the product row: the gallery (main picture first,
 * then the rest, then variant pictures not already in it), the variant data the pickers run on,
 * breadcrumbs by primary category and related products. Runs inside the tenant; one query per
 * relation, never per variant.
 *
 * Variant JSON (in the page as <script type="application/json" data-cat-json>):
 *   {product_id, options: [{name, values: [{label, swatch}]}], variants: [{id, title,
 *    option_values: {Name: Value}, price, price_label, compare_at, compare_at_label, off, stock,
 *    stock_state, stock_label, sku, media_id, media_index}], selected: ?id, price_label,
 *    compare_at_label, off, max_quantity}
 */
final class ProductPage
{
    public const MAX_QUANTITY = 99;

    public function __construct(private readonly StoreCatalogue $catalogue) {}

    /** A published product by slug with what the page needs, or null. */
    public function find(string $slug): ?SiteProduct
    {
        $product = SiteProduct::query()->where('status', 'published')->where('slug', $slug)->first();
        if (! $product) {
            return null;
        }
        if ($this->catalogue->available()) {
            $product->load([
                'images' => static fn ($q) => $q->with('media'),
                'options',
                'variants' => static fn ($q) => $q->where('is_active', true),
                'categories' => static fn ($q) => $q->select('site_categories.id', 'site_categories.name'),
            ]);
        } else {
            foreach (['images', 'options', 'variants', 'categories'] as $relation) {
                $product->setRelation($relation, new Collection);
            }
        }

        return $product;
    }

    /**
     * Pictures in order: the gallery, then any variant picture not in it.
     *
     * @return list<array{media_id: ?int, src: string, srcset: string, alt: string, width: int, height: int, thumb: string}>
     */
    public function gallery(SiteProduct $product): array
    {
        $out = [];
        $seen = [];
        foreach ($product->images as $image) {
            if ($image->media instanceof SiteMedia && ! isset($seen[$image->media_id])) {
                $seen[$image->media_id] = true;
                $out[] = ['media_id' => (int) $image->media_id] + ProductCard::image($image->media, trim((string) $image->alt) !== '' ? (string) $image->alt : ($image->media->alt ?: $product->name));
            }
        }
        $extra = $product->variants->pluck('media_id')->filter()->map('intval')->reject(static fn (int $id) => isset($seen[$id]))->unique()->values()->all();
        if ($extra !== []) {
            $media = SiteMedia::query()->whereIn('id', $extra)->get()->keyBy('id');
            foreach ($extra as $id) {
                if ($media->has($id)) {
                    $variant = $product->variants->firstWhere('media_id', $id);
                    $out[] = ['media_id' => $id] + ProductCard::image($media[$id], $media[$id]->alt ?: $product->name.($variant ? ', '.$variant->title : ''));
                }
            }
        }
        if ($out === [] && ($legacy = ProductCard::mainImage($product, (string) $product->name))) {
            $out[] = ['media_id' => null, 'thumb' => $legacy['src']] + $legacy;
        }

        return $out;
    }

    /** Variant id from ?variant= when it is one of this product's active variants. */
    public function preselect(SiteProduct $product, mixed $requested): ?int
    {
        $id = is_string($requested) && ctype_digit($requested) ? (int) $requested : (is_int($requested) ? $requested : 0);
        if ($id > 0 && $product->variants->contains('id', $id)) {
            return $id;
        }

        return $product->variants->count() === 1 ? (int) $product->variants->first()->id : null;
    }

    /** @param list<array{media_id: ?int}> $gallery */
    public function variantData(SiteProduct $product, array $gallery, ?int $selected): array
    {
        $index = [];
        foreach ($gallery as $i => $picture) {
            if ($picture['media_id'] !== null) {
                $index[$picture['media_id']] ??= $i;
            }
        }
        $options = [];
        foreach ($product->options as $option) {
            $values = [];
            foreach (is_array($option->values) ? $option->values : [] as $value) {
                $label = is_array($value) ? trim((string) ($value['label'] ?? '')) : '';
                if ($label === '') {
                    continue;
                }
                $swatch = is_array($value) && is_string($value['swatch'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $value['swatch']) ? strtolower($value['swatch']) : null;
                $values[] = ['label' => $label, 'swatch' => $swatch];
            }
            if ($values !== []) {
                $options[] = ['name' => (string) $option->name, 'values' => $values];
            }
        }

        $currency = (string) ($product->currency ?? 'INR');
        $variants = [];
        foreach ($product->variants as $variant) {
            $variants[] = $this->variant($product, $variant, $index, $currency);
        }
        if ($variants === []) {
            // A product saved before variants existed: one choice with the product's own stock.
            $stock = max(0, (int) $product->stock_quantity);
            $compare = $product->compare_at_minor !== null && (int) $product->compare_at_minor > (int) $product->price_minor ? (int) $product->compare_at_minor : null;
            $variants[] = [
                'id' => null, 'title' => 'Default', 'option_values' => (object) [],
                'price' => (int) $product->price_minor, 'price_label' => Money::format($product->price_minor, $currency),
                'compare_at' => $compare, 'compare_at_label' => $compare ? Money::format($compare, $currency) : null,
                'off' => $compare ? (int) round(($compare - (int) $product->price_minor) / $compare * 100) : 0,
                'stock' => $stock, 'stock_state' => Stock::state($stock), 'stock_label' => Stock::label($stock),
                'sku' => null, 'media_id' => null, 'media_index' => null,
            ];
        }
        $options = $this->onlyOptionsInUse($options, $variants);

        $prices = array_column($variants, 'price');
        $low = min($prices);
        $high = max($prices);
        $cheapest = $variants[array_search($low, $prices, true)];

        return [
            'product_id' => (int) $product->id,
            'options' => $options,
            'variants' => $variants,
            'selected' => $selected,
            'price_label' => $low === $high ? Money::format($low, $currency) : Money::format($low, $currency).' – '.Money::format($high, $currency),
            'compare_at_label' => $low === $high ? $cheapest['compare_at_label'] : null,
            'off' => $low === $high ? (int) $cheapest['off'] : 0,
            'max_quantity' => self::MAX_QUANTITY,
        ];
    }

    /**
     * Shopper links above the title: Shop, then the primary category's chain.
     *
     * @return list<array{label: string, url: string}>
     */
    public function breadcrumbs(SiteProduct $product, RenderContext $ctx): array
    {
        $crumbs = [['label' => 'Shop', 'url' => $ctx->pageUrl('shop')]];
        $primary = $this->primaryCategory($product);
        if ($primary) {
            $tree = $this->catalogue->tree();
            foreach (array_merge($tree->ancestors($primary['id']), [$primary]) as $node) {
                $crumbs[] = ['label' => $node['name'], 'url' => $ctx->pageUrl('shop/'.$node['path'])];
            }
        }

        return $crumbs;
    }

    /** The primary category when it is public, else the first public one. */
    public function primaryCategory(SiteProduct $product): ?array
    {
        $tree = $this->catalogue->tree();
        $categories = $product->categories->sortByDesc(static fn ($c) => (bool) ($c->pivot->is_primary ?? false));
        foreach ($categories as $category) {
            if ($node = $tree->node((int) $category->id)) {
                return $node;
            }
        }

        return null;
    }

    /** Same primary category first, then products sharing a tag; published, never this one. */
    public function related(SiteProduct $product, int $limit = 4): Collection
    {
        if (! $this->catalogue->available()) {
            return new Collection;
        }
        $found = new Collection;
        $primary = $this->primaryCategory($product);
        if ($primary) {
            $found = SiteProduct::query()->where('status', 'published')->whereKeyNot($product->id)
                ->whereExists(static fn (Builder $s) => $s->selectRaw('1')->from('site_category_product as rcp')
                    ->whereColumn('rcp.product_id', 'site_products.id')->where('rcp.category_id', $primary['id']))
                ->orderByDesc('featured')->orderByDesc('id')->limit($limit)->get();
        }
        $tags = array_values(array_filter(array_map('strval', is_array($product->tags) ? $product->tags : []), static fn (string $t) => $t !== ''));
        if ($found->count() < $limit && $tags !== []) {
            $more = SiteProduct::query()->where('status', 'published')->whereKeyNot($product->id)
                ->whereNotIn('id', $found->modelKeys())
                ->whereExists(static fn (Builder $s) => $s->selectRaw('1')
                    ->fromRaw('jsonb_array_elements_text(site_products.tags) as related_tag(value)')
                    ->whereIn('related_tag.value', array_slice($tags, 0, 20)))
                ->orderByDesc('featured')->orderByDesc('id')->limit($limit - $found->count())->get();
            $found = $found->concat($more);
        }
        $found = new Collection($found->all());
        $found->load(ProductListing::cardRelations());

        return $found;
    }

    /**
     * The pickers as the page first draws them (the script redraws them on every choice): the
     * preselected variant's values, or an option's only value; a value is disabled when no variant
     * in stock has it together with the choices made in the options before it.
     *
     * @return array{options: list<array{name: string, swatch: bool, chosen: ?string, values: list<array{label: string, swatch: ?string, checked: bool, disabled: bool}>}>, variant: ?array, missing: list<string>, any_stock: bool}
     */
    public static function pickers(array $data): array
    {
        $variants = $data['variants'];
        $selected = null;
        foreach ($variants as $variant) {
            if ($data['selected'] !== null && $variant['id'] === $data['selected']) {
                $selected = $variant;
            }
        }
        $chosen = [];
        foreach ($data['options'] as $i => $option) {
            $value = $selected ? (((array) $selected['option_values'])[$option['name']] ?? null) : null;
            $chosen[$i] = $value ?? (count($option['values']) === 1 ? $option['values'][0]['label'] : null);
        }
        $available = static function (int $i, string $value) use ($variants, $data, $chosen): bool {
            foreach ($variants as $variant) {
                $values = (array) $variant['option_values'];
                if ($variant['stock'] <= 0 || ($values[$data['options'][$i]['name']] ?? null) !== $value) {
                    continue;
                }
                $ok = true;
                for ($j = 0; $j < $i; $j++) {
                    if ($chosen[$j] !== null && ($values[$data['options'][$j]['name']] ?? null) !== $chosen[$j]) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) {
                    return true;
                }
            }

            return false;
        };
        $options = [];
        $missing = [];
        foreach ($data['options'] as $i => $option) {
            $values = [];
            foreach ($option['values'] as $value) {
                $values[] = $value + ['checked' => $chosen[$i] === $value['label'], 'disabled' => ! $available($i, $value['label'])];
            }
            $options[] = [
                'name' => $option['name'],
                'swatch' => count(array_filter($option['values'], static fn (array $v) => $v['swatch'] !== null)) > 0,
                'chosen' => $chosen[$i],
                'values' => $values,
            ];
            if ($chosen[$i] === null) {
                $missing[] = mb_strtolower($option['name']);
            }
        }
        if ($selected === null && $missing === [] && $data['options'] !== []) {
            // Every option has one value: that combination is the choice.
            foreach ($variants as $variant) {
                $values = (array) $variant['option_values'];
                $match = true;
                foreach ($data['options'] as $i => $option) {
                    $match = $match && ($values[$option['name']] ?? null) === $chosen[$i];
                }
                if ($match) {
                    $selected = $variant;
                }
            }
        }
        if ($data['options'] === [] && count($variants) === 1) {
            $selected = $variants[0];
        }

        return [
            'options' => $options,
            'variant' => $selected,
            'missing' => $missing,
            'any_stock' => count(array_filter($variants, static fn (array $v) => $v['stock'] > 0)) > 0,
        ];
    }

    /** Rows for the "Product details" table. @return list<array{label: string, value: string}> */
    public static function details(SiteProduct $product): array
    {
        $out = [];
        foreach (is_array($product->details) ? $product->details : [] as $row) {
            $label = is_array($row) ? trim((string) ($row['label'] ?? '')) : '';
            $value = is_array($row) ? trim((string) ($row['value'] ?? '')) : '';
            if ($label !== '' && $value !== '') {
                $out[] = ['label' => $label, 'value' => $value];
            }
        }

        return $out;
    }

    /** @param array<int, int> $index media id => gallery position */
    private function variant(SiteProduct $product, SiteProductVariant $variant, array $index, string $currency): array
    {
        $price = $variant->effectivePriceMinor($product);
        $compare = $variant->compare_at_minor ?? $product->compare_at_minor;
        $compare = $compare !== null && (int) $compare > $price ? (int) $compare : null;
        $stock = max(0, (int) $variant->stock_quantity);
        $values = [];
        foreach (is_array($variant->option_values) ? $variant->option_values : [] as $name => $value) {
            $values[(string) $name] = (string) $value;
        }

        return [
            'id' => (int) $variant->id,
            'title' => (string) $variant->title,
            'option_values' => (object) $values,
            'price' => $price,
            'price_label' => Money::format($price, $currency),
            'compare_at' => $compare,
            'compare_at_label' => $compare ? Money::format($compare, $currency) : null,
            'off' => $compare ? (int) round(($compare - $price) / $compare * 100) : 0,
            'stock' => $stock,
            'stock_state' => Stock::state($stock),
            'stock_label' => Stock::label($stock),
            'sku' => $variant->sku !== null && $variant->sku !== '' ? (string) $variant->sku : null,
            'media_id' => $variant->media_id,
            'media_index' => $variant->media_id !== null ? ($index[$variant->media_id] ?? null) : null,
        ];
    }

    /**
     * Options whose values some variant actually carries (a value no variant uses is not offered),
     * and only when the product has more than its default variant.
     */
    private function onlyOptionsInUse(array $options, array $variants): array
    {
        $out = [];
        foreach ($options as $option) {
            $used = [];
            foreach ($variants as $variant) {
                $value = ((array) $variant['option_values'])[$option['name']] ?? null;
                if ($value !== null) {
                    $used[$value] = true;
                }
            }
            $values = array_values(array_filter($option['values'], static fn (array $v) => isset($used[$v['label']])));
            if ($values !== []) {
                $out[] = ['name' => $option['name'], 'values' => $values];
            }
        }

        return $out;
    }
}
