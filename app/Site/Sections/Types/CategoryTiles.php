<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\MediaLookup;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * Pictures that open the store's categories: the featured ones, the top-level ones or ones the
 * owner picks, each with its tagline and, optionally, its sub-categories as links. Hidden
 * categories never show. Template demos have no categories, so the section stays out of them.
 */
final class CategoryTiles extends SectionType
{
    public const MAX = 12;

    public function key(): string { return 'category-tiles'; }

    public function name(): string { return 'Category tiles'; }

    public function group(): string { return 'commerce'; }

    public function description(): string { return 'Pictures that open your categories.'; }

    public function kinds(): array
    {
        return [self::KIND_STORE];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::select('source', 'Show', ['top' => 'My top-level categories', 'featured' => 'Categories marked as featured', 'chosen' => 'Categories I choose']),
            Field::categories('categories', 'Categories to show', self::MAX)->help('Used when "Categories I choose" is selected.'),
            Field::select('layout', 'Layout', ['grid' => 'Grid', 'row' => 'One row (swipes on phones)']),
            Field::select('shape', 'Pictures', ['auto' => 'Template style', 'round' => 'Small and round, like dishes on a menu'])->help('Round pictures in one row scroll sideways with arrows when there are more than fit.'),
            Field::toggle('show_children', 'List sub-categories under each picture', false),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Shop by category', 'source' => 'top'];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $catalogue = $context->catalogue();
        if ($context->demo || ! $catalogue || ! $catalogue->available()) {
            return null;
        }
        $tree = $catalogue->tree();
        $nodes = match ($settings['source'] ?? 'top') {
            'featured' => $tree->featured(),
            'chosen' => array_values(array_filter(array_map(
                static fn ($id) => $tree->node((int) $id),
                is_array($settings['categories'] ?? null) ? $settings['categories'] : [],
            ))),
            default => $tree->roots(),
        };
        $nodes = array_slice($nodes, 0, self::MAX);
        if ($nodes === []) {
            return null;
        }
        $images = app(MediaLookup::class)->resolve(array_values(array_filter(array_column($nodes, 'image_media_id'))));
        $tiles = [];
        foreach ($nodes as $node) {
            $children = [];
            if ($settings['show_children'] ?? false) {
                foreach (array_slice($tree->children($node['id'], menuOnly: true), 0, 6) as $child) {
                    $children[] = ['label' => $child['name'], 'url' => $context->pageUrl('shop/'.$child['path'])];
                }
            }
            $tiles[] = [
                'name' => $node['name'],
                'url' => $context->pageUrl('shop/'.$node['path']),
                'tagline' => $node['tagline'],
                'image' => $node['image_media_id'] ? ($images[$node['image_media_id']] ?? null) : null,
                'children' => $children,
            ];
        }

        return ['tiles' => $tiles];
    }
}
