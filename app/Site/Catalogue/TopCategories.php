<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use App\Site\Sections\MediaLookup;
use App\Site\Sections\RenderContext;

/**
 * A store's top-level categories as links, for the header's "All categories" list and the footer's
 * category column. Empty for websites, the template gallery's demo and stores without a catalogue.
 */
final class TopCategories
{
    /** @return list<array{label: string, url: string, image: ?array}> */
    public static function links(RenderContext $ctx, int $limit, bool $images = false): array
    {
        $catalogue = $ctx->catalogue();
        if ($ctx->demo || ! $ctx->isStore() || ! $catalogue || ! $catalogue->available()) {
            return [];
        }
        $nodes = array_slice($catalogue->tree()->roots(menuOnly: true), 0, $limit);
        $pictures = $images
            ? app(MediaLookup::class)->resolve(array_values(array_filter(array_column($nodes, 'image_media_id'))))
            : [];
        $links = [];
        foreach ($nodes as $node) {
            $links[] = [
                'label' => (string) $node['name'],
                'url' => $ctx->pageUrl('shop/'.$node['path']),
                'image' => $node['image_media_id'] ? ($pictures[$node['image_media_id']] ?? null) : null,
            ];
        }

        return $links;
    }
}
