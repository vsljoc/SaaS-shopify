<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Models\SiteProduct;
use App\Site\Catalogue\ListingSource;
use App\Site\Catalogue\ProductListing;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use Illuminate\Support\Collection;

/**
 * Products in tabs, one tab per category (the owner's choice, or the top-level categories): the
 * visitor switches tabs without leaving the page; without script every tab's products show one
 * after another under their own heading. Each tab lists its category and everything below it.
 * Queries: one per tab for the ids, then one load of every product with its card data.
 */
final class ProductTabs extends SectionType
{
    public const MAX_TABS = 6;

    public function key(): string { return 'product-tabs'; }

    public function name(): string { return 'Products by category'; }

    public function group(): string { return 'commerce'; }

    public function description(): string { return 'Tabs that switch between your categories.'; }

    public function kinds(): array
    {
        return [self::KIND_STORE];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::categories('categories', 'Tabs', self::MAX_TABS)->help('Each category is a tab. Leave empty to use your top-level categories.'),
            Field::range('limit', 'Products in each tab', 4, 12, 8),
            Field::select('sort', 'Order', ['featured' => 'Featured first', 'newest' => 'Newest first']),
            Field::toggle('show_link', 'Show a link to the whole category', true),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'New in the shop'];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $catalogue = $context->catalogue();
        if ($context->demo || ! $catalogue || ! $catalogue->available()) {
            return null;
        }
        $tree = $catalogue->tree();
        $chosen = is_array($settings['categories'] ?? null) ? $settings['categories'] : [];
        $nodes = $chosen !== []
            ? array_values(array_filter(array_map(static fn ($id) => $tree->node((int) $id), $chosen)))
            : $tree->roots(menuOnly: true);
        $nodes = array_slice($nodes, 0, self::MAX_TABS);
        $limit = max(4, min(12, (int) ($settings['limit'] ?? 8)));
        $listing = app(ProductListing::class);

        $ids = [];
        foreach ($nodes as $node) {
            $query = $listing->base(ListingSource::category($node['id'], $tree->descendantIds($node['id'])));
            if (($settings['sort'] ?? 'featured') === 'newest') {
                $query->orderByDesc('site_products.created_at');
            } else {
                $query->orderByDesc('site_products.featured');
            }
            $ids[$node['id']] = $query->orderByDesc('site_products.id')->limit($limit)->pluck('site_products.id')->map('intval')->all();
        }
        $all = array_values(array_unique(array_merge([], ...array_values($ids))));
        if ($all === []) {
            return null;
        }
        /** @var Collection<int, SiteProduct> $products */
        $products = SiteProduct::query()->whereIn('id', $all)->with(ProductListing::cardRelations())->get()->keyBy('id');

        $tabs = [];
        foreach ($nodes as $node) {
            $list = collect($ids[$node['id']])->map(static fn (int $id) => $products->get($id))->filter()->values();
            if ($list->isNotEmpty()) {
                $tabs[] = ['id' => $node['id'], 'name' => $node['name'], 'url' => $context->pageUrl('shop/'.$node['path']), 'products' => $list];
            }
        }

        return $tabs === [] ? null : ['tabs' => $tabs];
    }
}
