<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use App\Site\Sections\MediaLookup;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionView;

/**
 * The header menu with mega panels: the theme's menu (SectionView::menu rules: items that point
 * nowhere and have no children are dropped) where an item that links to a category with visible
 * children gets `mega`: the category's children as columns (each with its own children as links),
 * an "All {category}" link and the category picture. The phone drawer shows the same data as an
 * accordion. One media query for every picture in the menu.
 */
final class StoreMenu
{
    private const MAX_COLUMNS = 8;
    private const MAX_LINKS = 8;

    /**
     * @return list<array{label: string, href: ?string, current: bool, children: list<array>, mega: ?array{all: string,
     *     tagline: string, image: ?array, columns: list<array{label: string, href: string, current: bool, links: list<array{label: string, href: string, current: bool}>}>}}>
     */
    public static function header(RenderContext $ctx, ?string $currentUrl = null): array
    {
        $items = SectionView::menu($ctx, 'header', $currentUrl);
        $raw = is_array($ctx->theme['menus']['header'] ?? null) ? $ctx->theme['menus']['header'] : [];
        $catalogue = $ctx->catalogue();
        if (! $ctx->isStore() || ! $catalogue || $items === []) {
            return array_map(static fn (array $item) => $item + ['mega' => null], $items);
        }

        // SectionView::menu keeps the theme's order and drops some items; match them back by label and href.
        $byKey = [];
        foreach ($raw as $item) {
            if (is_array($item) && ($item['link']['kind'] ?? null) === 'category') {
                $key = trim((string) ($item['label'] ?? '')).'|'.$ctx->href($item['link']);
                $byKey[$key] = (int) ($item['link']['id'] ?? 0);
            }
        }
        if ($byKey === []) {
            return array_map(static fn (array $item) => $item + ['mega' => null], $items);
        }

        $tree = $catalogue->tree();
        $current = $currentUrl !== null ? rtrim($currentUrl, '/') : null;
        $isCurrent = static fn (string $href): bool => $current !== null && rtrim($href, '/') === $current;
        $url = static fn (array $node): string => $ctx->pageUrl('shop/'.$node['path']);
        $imageIds = [];
        foreach ($items as $i => $item) {
            $items[$i]['mega'] = null;
            $id = $byKey[$item['label'].'|'.$item['href']] ?? null;
            $node = $id ? $tree->node($id) : null;
            $children = $node ? $tree->children($node['id'], menuOnly: true) : [];
            if (! $node || $children === []) {
                continue;
            }
            $columns = [];
            foreach (array_slice($children, 0, self::MAX_COLUMNS) as $child) {
                $links = [];
                foreach (array_slice($tree->children($child['id'], menuOnly: true), 0, self::MAX_LINKS) as $leaf) {
                    $links[] = ['label' => $leaf['name'], 'href' => $url($leaf), 'current' => $isCurrent($url($leaf))];
                }
                $columns[] = ['label' => $child['name'], 'href' => $url($child), 'current' => $isCurrent($url($child)), 'links' => $links];
            }
            // Links the owner put under this item in the menu editor follow the sub-categories.
            foreach ($item['children'] as $extra) {
                $columns[] = ['label' => $extra['label'], 'href' => $extra['href'], 'current' => $extra['current'], 'links' => []];
            }
            $items[$i]['mega'] = [
                'all' => 'All '.mb_strtolower($node['name']),
                'name' => $node['name'],
                'tagline' => $node['tagline'],
                'image_id' => $node['image_media_id'],
                'image' => null,
                'columns' => $columns,
            ];
            $items[$i]['current'] = $items[$i]['current'] || in_array(true, array_column($columns, 'current'), true)
                || in_array(true, array_merge([], ...array_map(static fn (array $c) => array_column($c['links'], 'current'), $columns)), true);
            if ($node['image_media_id']) {
                $imageIds[] = $node['image_media_id'];
            }
        }

        if ($imageIds !== []) {
            $images = app(MediaLookup::class)->resolve($imageIds);
            foreach ($items as $i => $item) {
                $id = $item['mega']['image_id'] ?? null;
                if ($id && isset($images[$id])) {
                    $items[$i]['mega']['image'] = $images[$id];
                }
            }
        }

        return $items;
    }
}
