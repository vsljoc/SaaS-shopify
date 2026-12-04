<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProduct;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SiteProductImage;
use App\Models\Tenant\SiteProductVariant;

/**
 * The picture beside a cart or order line: the variant's own picture, else the product's first
 * gallery picture, else the product's legacy image_path. Returns storage paths (as stored in
 * order_items.product_image_path), picking a copy wide enough for a 2x thumbnail.
 */
class LinePictureRepository
{
    /** The smallest stored copy at least this wide is used (cart thumbnails are 176px at 2x). */
    public const MIN_WIDTH = 400;

    /**
     * Two queries for any number of lines.
     *
     * @template TKey of array-key
     * @param  array<TKey, array{0: ?SiteProduct, 1: ?SiteProductVariant}>  $lines
     * @return array<TKey, ?string>
     */
    public function paths(array $lines): array
    {
        $productIds = [];
        $mediaIds = [];
        foreach ($lines as [$product, $variant]) {
            if ($product) {
                $productIds[] = (int) $product->id;
            }
            if ($variant?->media_id) {
                $mediaIds[] = (int) $variant->media_id;
            }
        }

        $firstPicture = $productIds === [] ? collect() : SiteProductImage::query()
            ->whereIn('product_id', array_values(array_unique($productIds)))
            ->orderBy('product_id')->orderBy('sort_order')->orderBy('id')
            ->get(['product_id', 'media_id'])
            ->unique('product_id')
            ->mapWithKeys(static fn (SiteProductImage $image): array => [(int) $image->product_id => (int) $image->media_id]);

        $mediaIds = array_values(array_unique([...$mediaIds, ...$firstPicture->values()->all()]));
        $media = $mediaIds === [] ? collect() : SiteMedia::query()->whereKey($mediaIds)->get()->keyBy('id');

        $paths = [];
        foreach ($lines as $key => [$product, $variant]) {
            $galleryId = $product ? $firstPicture->get((int) $product->id) : null;
            $picture = ($variant?->media_id ? $media->get((int) $variant->media_id) : null)
                ?? ($galleryId !== null ? $media->get($galleryId) : null);
            $paths[$key] = $picture ? $this->pathOf($picture) : (filled($product?->image_path) ? (string) $product->image_path : null);
        }

        return $paths;
    }

    private function pathOf(SiteMedia $media): string
    {
        $widths = [];
        foreach (is_array($media->widths) ? $media->widths : [] as $width => $path) {
            if (is_numeric($width) && is_string($path) && $path !== '') {
                $widths[(int) $width] = $path;
            }
        }
        ksort($widths);
        foreach ($widths as $width => $path) {
            if ($width >= self::MIN_WIDTH) {
                return $path;
            }
        }

        return (string) $media->path;
    }
}
