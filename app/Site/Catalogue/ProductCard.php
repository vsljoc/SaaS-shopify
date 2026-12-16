<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use App\Models\SiteProduct;
use App\Models\Tenant\SiteMedia;
use App\Site\Sections\RenderContext;
use App\Support\Money;
use App\Support\SiteContent;
use App\Support\Stock;

/**
 * What a product card shows, worked out once: the main picture, the price ("From ₹1,950" when
 * variants differ), MRP and % off, stock wording and up to four colour dots. Works on real
 * products (with images, variants and options eager-loaded; nothing here queries) and on the
 * template demo's sample objects.
 */
final class ProductCard
{
    /**
     * @return array{name: string, url: ?string, image: ?array{src: string, srcset: string, alt: string, width: int, height: int},
     *     initial: string, price: string, from: bool, compare: ?string, off: ?int, stock: string, stock_label: string,
     *     dots: list<string>, dots_more: int, dot_name: string, dot_count: int, excerpt: string,
 *     id: ?int, simple: bool}
     */
    public static function make(object $product, RenderContext $ctx): array
    {
        $name = (string) ($product->name ?? '');
        $isModel = $product instanceof SiteProduct;
        $base = (int) ($product->price_minor ?? 0);
        $compareBase = isset($product->compare_at_minor) && $product->compare_at_minor !== null ? (int) $product->compare_at_minor : null;

        // Price range across active variants (each variant's own price or the product's).
        $prices = [];
        $cheapest = null;
        if ($isModel && $product->relationLoaded('variants')) {
            foreach ($product->variants as $variant) {
                if (! $variant->is_active) {
                    continue;
                }
                $price = $variant->price_minor ?? $base;
                $prices[] = $price;
                if ($cheapest === null || $price < ($cheapest->price_minor ?? $base)) {
                    $cheapest = $variant;
                }
            }
        }
        $low = $prices === [] ? $base : min($prices);
        $high = $prices === [] ? $base : max($prices);
        $compare = $cheapest && $cheapest->compare_at_minor !== null ? (int) $cheapest->compare_at_minor : $compareBase;
        $off = $compare !== null && $compare > $low ? (int) round(($compare - $low) / $compare * 100) : null;
        if ($off !== null && $off < 1) {
            $off = null;
        }

        // Colour dots: the first option that has swatches.
        $dots = [];
        $dotName = '';
        $dotCount = 0;
        if ($isModel && $product->relationLoaded('options')) {
            foreach ($product->options as $option) {
                $values = is_array($option->values) ? $option->values : [];
                $swatches = [];
                foreach ($values as $value) {
                    $hex = is_array($value) ? ($value['swatch'] ?? null) : null;
                    if (is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
                        $swatches[] = strtolower($hex);
                    }
                }
                if (count($swatches) > 1) {
                    $dots = array_slice($swatches, 0, 4);
                    $dotCount = count($swatches);
                    $dotName = mb_strtolower((string) $option->name);
                    break;
                }
            }
        }

        $stock = (int) ($product->stock_quantity ?? 0);
        $slug = (string) ($product->slug ?? '');
        $short = trim((string) ($product->short_description ?? ''));

        return [
            'name' => $name,
            'url' => $ctx->demo || $slug === '' ? null : $ctx->pageUrl('products/'.$slug),
            'image' => self::mainImage($product, $name),
            'initial' => mb_strtoupper(mb_substr(trim($name), 0, 1)),
            'price' => Money::format($low, (string) ($product->currency ?? 'INR')),
            'from' => $high > $low,
            'compare' => $off !== null ? Money::format($compare, (string) ($product->currency ?? 'INR')) : null,
            'off' => $off,
            'stock' => Stock::state($stock),
            'stock_label' => Stock::label($stock),
            'dots' => $dots,
            'dots_more' => max(0, $dotCount - count($dots)),
            'dot_name' => $dotName,
            'dot_count' => $dotCount,
            'excerpt' => $short !== '' ? $short : SiteContent::excerpt((string) ($product->description ?? ''), 120),
            // Quick add (site style quick_add): a real product without options goes straight to the cart.
            'id' => $isModel ? (int) $product->id : null,
            'featured' => (bool) ($product->featured ?? false),
            'simple' => $isModel && $product->relationLoaded('options') && $product->options->isEmpty(),
        ];
    }

    /** First gallery picture, else the old single picture, else none. */
    public static function mainImage(object $product, string $alt = ''): ?array
    {
        if ($product instanceof SiteProduct && $product->relationLoaded('images')) {
            foreach ($product->images as $image) {
                $media = $image->relationLoaded('media') ? $image->media : null;
                if ($media instanceof SiteMedia) {
                    return self::image($media, trim((string) $image->alt) !== '' ? (string) $image->alt : ($media->alt ?: $alt));
                }
            }
        }
        $url = SiteContent::imageUrl($product);

        return $url ? ['src' => $url, 'srcset' => '', 'alt' => $alt, 'width' => 800, 'height' => 800] : null;
    }

    /** @return array{src: string, srcset: string, alt: string, width: int, height: int, thumb: string} */
    public static function image(SiteMedia $media, string $alt): array
    {
        return [
            'src' => $media->url(),
            'srcset' => $media->srcset(),
            'alt' => $alt,
            'width' => (int) ($media->width ?: 800),
            'height' => (int) ($media->height ?: 800),
            'thumb' => SiteMedia::urlFor($media->thumbPath()),
        ];
    }
}
