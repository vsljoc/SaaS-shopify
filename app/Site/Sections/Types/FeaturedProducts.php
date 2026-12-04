<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Models\SiteProduct;
use App\Repositories\SiteProductRepository;
use App\Site\Catalogue\ListingSource;
use App\Site\Catalogue\ProductListing;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\TemplateDemo;
use Illuminate\Support\Collection;

/**
 * Product cards from the store's published catalogue: the newest, products the owner picks, the
 * products of a category (and everything below it, featured first) or of a collection (in the
 * owner's order). With search on, the visitor's ?q= and ?sort= filter the newest list (like the
 * old home page). Template demos (RenderContext::demo) use TemplateDemo's sample products and
 * never query. Cards carry their gallery picture, price range, MRP and colours when the store has
 * the catalogue tables (App\Site\Catalogue\ProductCard).
 */
final class FeaturedProducts extends SectionType
{
    public const SORTS = ['newest', 'price_low', 'price_high', 'name'];

    public function key(): string { return 'featured-products'; }

    public function name(): string { return 'Products'; }

    public function group(): string { return 'commerce'; }

    public function description(): string { return 'Your newest products, a category, a collection or ones you choose.'; }

    public function kinds(): array
    {
        return [self::KIND_STORE];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::select('source', 'Show', ['newest' => 'My newest products', 'selected' => 'Products I choose', 'category' => 'Products in a category', 'collection' => 'A collection']),
            Field::products('products', 'Products to show', 24)->help('Used when "Products I choose" is selected.'),
            Field::category('category', 'Category')->help('Used when "Products in a category" is selected. Products in its sub-categories show too.'),
            Field::collection('collection', 'Collection')->help('Used when "A collection" is selected, in the collection’s order.'),
            Field::range('limit', 'How many products', 2, 24, 8),
            Field::select('layout', 'Layout', ['grid' => 'Grid', 'horizontal' => 'Rows with a small picture', 'featured' => 'First product larger']),
            Field::select('card_icon', 'Card button', ['arrow' => 'Arrow', 'plus' => 'Plus', 'none' => 'None']),
            Field::select('fit', 'Picture fit', ['cover' => 'Fill the card', 'contain' => 'Show the whole picture']),
            Field::toggle('show_search', 'Show search and sort', true),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'The collection', 'anchor' => 'shop'];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $limit = max(2, min(24, (int) ($settings['limit'] ?? 8)));
        $source = in_array($settings['source'] ?? 'newest', ['newest', 'selected', 'category', 'collection'], true) ? $settings['source'] : 'newest';
        $selected = $source === 'selected';
        $ids = $selected ? array_values(array_filter(array_map('intval', is_array($settings['products'] ?? null) ? $settings['products'] : []), static fn (int $id) => $id > 0)) : [];
        $searchable = (bool) ($settings['show_search'] ?? true) && $source === 'newest';
        $search = $searchable && ! $context->demo ? self::search($context->query) : '';
        $sort = $searchable && ! $context->demo ? self::sort($context->query) : 'newest';
        $catalogue = $context->catalogue();
        $rich = $catalogue !== null && $catalogue->available();
        $more = null;

        if ($context->demo) {
            /** @var Collection $all */
            $all = collect(TemplateDemo::for((string) ($context->template['key'] ?? ''))['products']);
            if ($ids !== []) {
                $all = $all->filter(static fn (object $p) => in_array((int) $p->id, $ids, true));
            }
            $products = $all->take($limit)->values();
            $total = $all->count();
        } elseif ($source === 'category' || $source === 'collection') {
            if (! $rich) {
                return null;
            }
            $id = is_numeric($settings[$source] ?? null) ? (int) $settings[$source] : 0;
            $tree = $catalogue->tree();
            if ($source === 'category') {
                $node = $id > 0 ? $tree->node($id) : null;
                if (! $node) {
                    return null;
                }
                $query = app(ProductListing::class)->base(ListingSource::category($node['id'], $tree->descendantIds($node['id'])))
                    ->orderByDesc('site_products.featured')->orderByDesc('site_products.id');
                $more = ['label' => 'See all of '.$node['name'], 'url' => $context->pageUrl('shop/'.$node['path'])];
            } else {
                $collection = $id > 0 ? $catalogue->collection($id) : null;
                if (! $collection) {
                    return null;
                }
                $query = app(ProductListing::class)->base(ListingSource::collection($collection['id']))
                    ->orderByRaw('(select min(fc.sort_order) from site_collection_product fc where fc.product_id = site_products.id and fc.collection_id = ?) asc', [$collection['id']])
                    ->orderByDesc('site_products.id');
                $more = ['label' => 'See the whole collection', 'url' => $context->pageUrl('collections/'.$collection['slug'])];
            }
            $total = (clone $query)->count();
            $products = $query->limit($limit)->with(ProductListing::cardRelations())->get();
            if ($total <= $limit) {
                $more = null;
            }
        } elseif ($selected) {
            if ($ids === []) {
                return null;
            }
            $query = SiteProduct::query()->where('status', 'published')->whereIn('id', $ids);
            $found = ($rich ? $query->with(ProductListing::cardRelations()) : $query)->get()->keyBy('id');
            $products = collect($ids)->map(static fn (int $id) => $found->get($id))->filter()->take($limit)->values();
            $total = $products->count();
        } else {
            $repository = app(SiteProductRepository::class);
            $products = $repository->publishedForCurrentTenant($limit, $search !== '' ? $search : null, $sort);
            if ($rich) {
                $products->load(ProductListing::cardRelations());
            }
            // The total ignores the search, so "no results" and "nothing published" read differently.
            $total = $repository->publishedCountForCurrentTenant();
        }

        if ($total === 0 || ($products->isEmpty() && $search === '')) {
            return null;
        }

        return ['products' => $products, 'total' => $total, 'search' => $search, 'sort' => $sort, 'searchable' => $searchable, 'more' => $more];
    }

    /** @param array<string, mixed> $query */
    private static function search(array $query): string
    {
        $q = $query['q'] ?? '';

        return is_string($q) ? trim(mb_substr($q, 0, 100)) : '';
    }

    /** @param array<string, mixed> $query */
    private static function sort(array $query): string
    {
        $sort = $query['sort'] ?? 'newest';

        return is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : 'newest';
    }
}
