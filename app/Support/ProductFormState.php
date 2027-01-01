<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Everything the product form shows, from the form's old input (after a failed save) or else from
 * the saved product (SiteProductRepository::formData). Keeps the view free of reshaping logic.
 */
final class ProductFormState
{
    /**
     * @param  ?array  $product  formData()['product'] or null when adding
     * @param  array<int, array>  $media  media id => SiteMedia::summary()
     * @param  ?array  $old  the session's old input, or null when there is none
     */
    public static function build(?array $product, array $media, ?array $old): array
    {
        $useOld = is_array($old) && array_key_exists('name', $old);
        $get = static fn (string $key, mixed $fallback) => $useOld ? ($old[$key] ?? $fallback) : $fallback;

        // Options.
        $options = [];
        $source = $useOld ? (is_array($old['options'] ?? null) ? $old['options'] : []) : ($product['options'] ?? []);
        foreach ($source as $option) {
            if (! is_array($option)) {
                continue;
            }
            $values = [];
            foreach (is_array($option['values'] ?? null) ? $option['values'] : [] as $value) {
                if (is_array($value) && trim((string) ($value['label'] ?? '')) !== '') {
                    $values[] = ['label' => (string) $value['label'], 'swatch' => (string) ($value['swatch'] ?? '')];
                }
            }
            $name = (string) ($option['name'] ?? '');
            if ($name === '' && $values === []) {
                continue;
            }
            $swatches = $useOld ? ! empty($option['swatches']) : array_filter($values, static fn ($v) => $v['swatch'] !== '') !== [];
            $options[] = ['name' => $name, 'swatches' => $swatches, 'values' => $values];
        }
        $usable = array_values(array_filter($options, static fn ($o) => $o['name'] !== '' && $o['values'] !== []));

        // Gallery.
        $images = [];
        $sourceImages = $useOld ? (is_array($old['images'] ?? null) ? $old['images'] : []) : ($product['images'] ?? []);
        foreach ($sourceImages as $image) {
            $id = is_array($image) ? (int) ($image['media_id'] ?? 0) : 0;
            if ($id > 0 && isset($media[$id])) {
                $images[] = ['media_id' => $id, 'alt' => (string) ($image['alt'] ?? ''), 'thumb' => $media[$id]['thumb'] ?? $media[$id]['url'], 'name' => $media[$id]['name'] ?? null];
            }
        }
        $galleryIds = array_column($images, 'media_id');

        // Variants.
        $variants = [];
        $swatchOf = static function (array $labels) use ($usable): string {
            foreach ($usable as $i => $option) {
                if (! $option['swatches']) {
                    continue;
                }
                foreach ($option['values'] as $value) {
                    if (mb_strtolower($value['label']) === mb_strtolower((string) ($labels[$i] ?? '')) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $value['swatch']) === 1) {
                        return strtolower($value['swatch']);
                    }
                }
            }

            return '';
        };
        if ($usable !== []) {
            $rows = [];
            if ($useOld) {
                foreach (is_array($old['variants'] ?? null) ? $old['variants'] : [] as $row) {
                    $labels = is_array($row) ? json_decode((string) ($row['key'] ?? ''), true) : null;
                    if (is_array($labels) && count($labels) === count($usable)) {
                        $rows[] = [
                            'labels' => array_map('strval', $labels), 'id' => $row['id'] ?? '', 'sku' => (string) ($row['sku'] ?? ''),
                            'price' => (string) ($row['price'] ?? ''), 'stock' => (string) ($row['stock'] ?? '0'), 'stock_was' => (string) ($row['stock_was'] ?? ''),
                            'active' => ! empty($row['active']), 'media_id' => (string) ($row['media_id'] ?? ''),
                        ];
                    }
                }
            } else {
                foreach ($product['variants'] ?? [] as $v) {
                    $labels = array_map(static fn (array $o) => (string) ($v['values'][$o['name']] ?? ''), $usable);
                    $rows[] = [
                        'labels' => $labels, 'id' => (string) $v['id'], 'sku' => (string) ($v['sku'] ?? ''),
                        'price' => Rupees::forInput($v['price_minor']), 'stock' => (string) $v['stock'], 'stock_was' => (string) $v['stock'],
                        'active' => (bool) $v['active'], 'media_id' => $v['media_id'] !== null ? (string) $v['media_id'] : '',
                    ];
                }
            }
            // Same order as the combinations; combinations without a row start empty.
            $byKey = [];
            foreach ($rows as $row) {
                $byKey[mb_strtolower(implode("\x1F", $row['labels']))] = $row;
            }
            foreach (VariantPlanner::combinations($usable) as $combo) {
                $row = $byKey[mb_strtolower(implode("\x1F", $combo['labels']))] ?? ['id' => '', 'sku' => '', 'price' => '', 'stock' => '0', 'stock_was' => '', 'active' => true, 'media_id' => ''];
                $variants[] = $row + [
                    'labels' => $combo['labels'],
                    'title' => $combo['title'],
                    'values' => $combo['values'],
                    'key' => json_encode($combo['labels'], JSON_UNESCAPED_UNICODE),
                    'swatch' => $swatchOf($combo['labels']),
                ];
                $last = array_key_last($variants);
                $variants[$last]['labels'] = $combo['labels'];
                if (! in_array((int) $variants[$last]['media_id'], $galleryIds, true)) {
                    $variants[$last]['media_id'] = '';
                }
            }
        }
        $default = $product !== null && ($product['options'] ?? []) === [] ? ($product['variants'][0] ?? null) : null;

        $details = [];
        foreach ($useOld ? (is_array($old['details'] ?? null) ? $old['details'] : []) : ($product['details'] ?? []) as $row) {
            if (is_array($row) && (($row['label'] ?? '') !== '' || ($row['value'] ?? '') !== '')) {
                $details[] = ['label' => (string) ($row['label'] ?? ''), 'value' => (string) ($row['value'] ?? '')];
            }
        }

        $tags = $useOld ? (string) (is_string($old['tags'] ?? null) ? $old['tags'] : '') : implode(', ', $product['tags'] ?? []);
        $categories = array_map('intval', (array) $get('categories', $product['categories'] ?? []));
        $primary = $get('primary_category', $product['primary_category'] ?? null);

        return [
            'name' => (string) $get('name', $product['name'] ?? ''),
            'short_description' => (string) $get('short_description', $product['short_description'] ?? ''),
            'description' => (string) $get('description', $product['description'] ?? ''),
            'price' => (string) $get('price', isset($product['price_minor']) ? Rupees::forInput((int) $product['price_minor']) : ''),
            'compare_at' => (string) $get('compare_at', Rupees::forInput($product['compare_at_minor'] ?? null)),
            'status' => (string) $get('status', $product['status'] ?? 'draft'),
            'featured' => (bool) $get('featured', $product['featured'] ?? false),
            'weight_grams' => (string) $get('weight_grams', isset($product['weight_grams']) ? (string) $product['weight_grams'] : ''),
            'tax_rate' => (string) $get('tax_rate', isset($product['tax_rate']) ? (string) $product['tax_rate'] : ''),
            'hsn_code' => (string) $get('hsn_code', $product['hsn_code'] ?? ''),
            'options' => $options,
            'has_options' => $usable !== [],
            'variants' => $variants,
            'stock' => (string) $get('stock_quantity', $default ? (string) $default['stock'] : '0'),
            'stock_was' => (string) $get('stock_was', $default ? (string) $default['stock'] : ''),
            'sku' => (string) $get('sku', $default['sku'] ?? ''),
            'images' => $images,
            'details' => $details,
            'tags' => $tags,
            'categories' => $categories,
            'primary_category' => $primary !== null && $primary !== '' ? (int) $primary : null,
            'collections' => array_map('intval', (array) $get('collections', $product['collections'] ?? [])),
            'seo_title' => (string) $get('seo_title', $product['seo_title'] ?? ''),
            'seo_description' => (string) $get('seo_description', $product['seo_description'] ?? ''),
            'price_hint' => isset($product['price_minor']) ? mb_substr(Money::format((int) $product['price_minor']), 1) : '',
        ];
    }
}
