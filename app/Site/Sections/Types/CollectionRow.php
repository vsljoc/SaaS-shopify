<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Models\SiteProduct;
use App\Site\Catalogue\ProductListing;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * One published collection as a row of products in the owner's order, with a link to the whole
 * collection. A draft or deleted collection hides the section.
 */
final class CollectionRow extends SectionType
{
    public function key(): string { return 'collection-row'; }

    public function name(): string { return 'Collection'; }

    public function group(): string { return 'commerce'; }

    public function description(): string { return 'One of your collections as a row of products.'; }

    public function kinds(): array
    {
        return [self::KIND_STORE];
    }

    public function fields(): array
    {
        return [
            Field::collection('collection', 'Collection'),
            Field::text('heading', 'Heading', 120)->help('Leave empty to use the collection’s name.'),
            Field::textarea('text', 'Text under the heading', 300),
            Field::range('limit', 'How many products', 2, 12, 8),
            Field::select('layout', 'Layout', ['row' => 'One row (swipes on phones)', 'grid' => 'Grid']),
            Field::toggle('show_link', 'Show a link to the whole collection', true),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $catalogue = $context->catalogue();
        $id = is_numeric($settings['collection'] ?? null) ? (int) $settings['collection'] : 0;
        if ($context->demo || ! $catalogue || ! $catalogue->available() || $id <= 0) {
            return null;
        }
        $collection = $catalogue->collection($id);
        if (! $collection) {
            return null;
        }
        $limit = max(2, min(12, (int) ($settings['limit'] ?? 8)));
        $products = SiteProduct::query()->where('site_products.status', 'published')
            ->join('site_collection_product as rc', static fn ($join) => $join->on('rc.product_id', '=', 'site_products.id')->where('rc.collection_id', '=', $id))
            ->orderBy('rc.sort_order')->orderByDesc('site_products.id')
            ->limit($limit)->select('site_products.*')
            ->with(ProductListing::cardRelations())->get();
        if ($products->isEmpty()) {
            return null;
        }

        return [
            'collection' => $collection,
            'url' => $context->pageUrl('collections/'.$collection['slug']),
            'products' => $products,
        ];
    }
}
