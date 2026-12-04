<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use App\Models\SiteProduct;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Filtering, sorting and paging for every product list on the store: /shop, categories (with
 * everything below them), collections (in the owner's order) and search. Runs inside the tenant.
 *
 * Query (STORE.md §2): sort, min / max (whole rupees), in_stock=1, o[Option][]=Value, page.
 * Option filters are OR within an option and AND across options, and they match one variant:
 * Colour=Indigo with Size=M finds products that have an Indigo M, and with in_stock=1 an Indigo M
 * in stock. The price range also applies per variant (its own price or the product's). Products
 * saved before variants existed are judged by their own price and stock.
 *
 * Facet counts are disjunctive: each option's counts apply every other filter but not its own,
 * so choosing Indigo still shows how many products come in Madder.
 */
final class ProductListing
{
    public const PER_PAGE = 24;
    private const MAX_OPTIONS = 6;
    private const MAX_VALUES = 40;
    private const MAX_PAGE = 500;

    /** Lowest price a shopper can pay for the product (active variants, else the product's own). */
    public const MIN_PRICE_SQL = '(coalesce((select min(coalesce(lv.price_minor, site_products.price_minor)) from site_product_variants lv where lv.product_id = site_products.id and lv.is_active), site_products.price_minor))';
    private const MAX_PRICE_SQL = '(coalesce((select max(coalesce(hv.price_minor, site_products.price_minor)) from site_product_variants hv where hv.product_id = site_products.id and hv.is_active), site_products.price_minor))';

    /**
     * @param  array<string, mixed>  $query  the request's query values
     * @param  string  $path  this listing's address ("/shop/cloth"), for filter and page links
     * @param  array<string, string>  $keep  query values every link keeps (the search words)
     */
    public function run(ListingSource $source, array $query, string $path, array $keep = []): array
    {
        $state = $this->parse($source, $query);
        $filtered = $this->filtered($source, $state);
        $this->order($filtered, $source, $state['sort']);

        $products = $filtered->with(self::cardRelations())
            ->paginate(self::PER_PAGE, ['site_products.*'], 'page', $state['page']);
        $total = $products->total();
        $hasFilters = $state['options'] !== [] || $state['min'] !== null || $state['max'] !== null || $state['in_stock'];
        $unfiltered = $hasFilters ? $this->base($source)->count() : $total;

        $links = new ListingLinks($path, $state, $keep, $source->defaultSort());
        $facets = $unfiltered > 0 ? $this->facets($source, $state) : [];
        $inStockCount = $state['in_stock'] ? $total : ($unfiltered > 0 ? $this->filtered($source, ['in_stock' => true] + $state)->count() : 0);
        $bounds = $unfiltered > 0 ? $this->bounds($source) : ['min' => 0, 'max' => 0];

        $shownFrom = $total === 0 ? 0 : ($products->currentPage() - 1) * self::PER_PAGE + 1;
        $shownTo = min($total, $products->currentPage() * self::PER_PAGE);

        return [
            'products' => $products,
            'total' => $total,
            'unfiltered' => $unfiltered,
            'filtered' => $hasFilters,
            'facets' => $facets,
            'price' => ['min' => $bounds['min'], 'max' => $bounds['max'], 'from' => $state['min'], 'to' => $state['max']],
            'in_stock' => ['checked' => $state['in_stock'], 'count' => $inStockCount],
            'sort' => $state['sort'],
            'sorts' => $source->sorts(),
            'chips' => $links->chips(),
            'filter_count' => $links->count(),
            'clear_url' => $links->clear(),
            'hidden' => $links->hidden(),
            'path' => $path,
            'keep' => $keep,
            'page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'shown_from' => $shownFrom,
            'shown_to' => $shownTo,
            'next_url' => $products->currentPage() < $products->lastPage() ? $links->page($products->currentPage() + 1) : null,
            'prev_url' => $products->currentPage() > 1 ? $links->page($products->currentPage() - 1) : null,
            'page_url' => static fn (int $page) => $links->page($page),
        ];
    }

    /** Eager loads for product cards: pictures, active variants (price range, stock) and options (colours). */
    public static function cardRelations(): array
    {
        return [
            'images' => static fn ($q) => $q->with('media'),
            'variants' => static fn ($q) => $q->where('is_active', true),
            'options',
        ];
    }

    /**
     * The shopper's choices, cleaned: unknown keys dropped, prices as whole rupees, option names
     * and values as text of up to 40 characters.
     *
     * @return array{sort: string, min: ?int, max: ?int, in_stock: bool, options: array<string, list<string>>, page: int}
     */
    public function parse(ListingSource $source, array $query): array
    {
        $sort = is_string($query['sort'] ?? null) && array_key_exists($query['sort'], $source->sorts()) ? $query['sort'] : $source->defaultSort();
        $rupees = static function (mixed $value): ?int {
            if (is_string($value)) {
                $value = trim(str_replace([',', '₹', ' '], '', $value));
            }
            if ((! is_string($value) && ! is_int($value)) || $value === '' || ! preg_match('/^\d{1,9}$/', (string) $value)) {
                return null;
            }

            return (int) $value;
        };
        $min = $rupees($query['min'] ?? null);
        $max = $rupees($query['max'] ?? null);
        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }
        $options = [];
        foreach (is_array($query['o'] ?? null) ? $query['o'] : [] as $name => $values) {
            $name = is_string($name) ? trim($name) : '';
            if ($name === '' || mb_strlen($name) > 40 || count($options) >= self::MAX_OPTIONS) {
                continue;
            }
            $clean = [];
            foreach (is_array($values) ? $values : [$values] as $value) {
                if (is_string($value) && trim($value) !== '' && mb_strlen(trim($value)) <= 40) {
                    $clean[trim($value)] = true;
                }
            }
            if ($clean !== []) {
                $options[$name] = array_slice(array_keys($clean), 0, 30);
            }
        }
        $page = is_string($query['page'] ?? null) && ctype_digit($query['page']) ? (int) $query['page'] : (is_int($query['page'] ?? null) ? $query['page'] : 1);

        return [
            'sort' => $sort,
            'min' => $min,
            'max' => $max,
            'in_stock' => in_array($query['in_stock'] ?? null, ['1', 1, true, 'true', 'on'], true),
            'options' => $options,
            'page' => max(1, min(self::MAX_PAGE, $page)),
        ];
    }

    /** Published products in the source, before any filter. */
    public function base(ListingSource $source): EloquentBuilder
    {
        $query = SiteProduct::query()->where('site_products.status', 'published');
        match ($source->kind) {
            'category' => $query->whereExists(static fn (Builder $s) => $s->selectRaw('1')->from('site_category_product as lcp')
                ->whereColumn('lcp.product_id', 'site_products.id')->whereIn('lcp.category_id', $source->categoryIds)),
            'collection' => $query->whereExists(static fn (Builder $s) => $s->selectRaw('1')->from('site_collection_product as lcl')
                ->whereColumn('lcl.product_id', 'site_products.id')->where('lcl.collection_id', $source->collectionId)),
            'search' => ProductSearch::apply($query, $source->search, $source->categoryIds),
            default => null,
        };

        return $query;
    }

    /** @param array{min: ?int, max: ?int, in_stock: bool, options: array<string, list<string>>} $state */
    private function filtered(ListingSource $source, array $state): EloquentBuilder
    {
        $query = $this->base($source);
        $options = $state['options'];
        if ($options === [] && $state['min'] === null && $state['max'] === null && ! $state['in_stock']) {
            return $query;
        }

        return $query->where(function (EloquentBuilder $w) use ($state, $options): void {
            $w->whereExists(fn (Builder $s) => $this->variantWhere(
                $s->selectRaw('1')->from('site_product_variants as v')->whereColumn('v.product_id', 'site_products.id')->where('v.is_active', true),
                $state,
            ));
            if ($options === []) {
                // Products saved before variants existed: their own price and stock decide.
                $w->orWhere(function (EloquentBuilder $legacy) use ($state): void {
                    $legacy->whereNotExists(static fn (Builder $s) => $s->selectRaw('1')->from('site_product_variants as nv')->whereColumn('nv.product_id', 'site_products.id'));
                    if ($state['min'] !== null) {
                        $legacy->where('site_products.price_minor', '>=', $state['min'] * 100);
                    }
                    if ($state['max'] !== null) {
                        $legacy->where('site_products.price_minor', '<=', $state['max'] * 100);
                    }
                    if ($state['in_stock']) {
                        $legacy->where('site_products.stock_quantity', '>', 0);
                    }
                });
            }
        });
    }

    /**
     * Conditions on variant alias "v" (site_products in scope for the price fallback). $except
     * leaves one option out, for its own facet counts.
     */
    private function variantWhere(Builder $query, array $state, ?string $except = null): Builder
    {
        foreach ($state['options'] as $name => $values) {
            if ($name === $except) {
                continue;
            }
            $query->whereRaw('(v.option_values ->> ?) in ('.implode(', ', array_fill(0, count($values), '?')).')', [$name, ...$values]);
        }
        if ($state['min'] !== null) {
            $query->whereRaw('coalesce(v.price_minor, site_products.price_minor) >= ?', [$state['min'] * 100]);
        }
        if ($state['max'] !== null) {
            $query->whereRaw('coalesce(v.price_minor, site_products.price_minor) <= ?', [$state['max'] * 100]);
        }
        if ($state['in_stock']) {
            $query->where('v.stock_quantity', '>', 0);
        }

        return $query;
    }

    private function order(EloquentBuilder $query, ListingSource $source, string $sort): void
    {
        match ($sort) {
            'relevance' => $query->orderByRaw(...ProductSearch::rank($source->search))->orderByDesc('site_products.featured'),
            'newest' => $query->orderByDesc('site_products.created_at'),
            'price_low' => $query->orderByRaw(self::MIN_PRICE_SQL.' asc'),
            'price_high' => $query->orderByRaw(self::MIN_PRICE_SQL.' desc'),
            'name' => $query->orderByRaw('lower(site_products.name) asc'),
            default => match ($source->kind) {
                // The owner's order inside the collection.
                'collection' => $query->orderByRaw('(select min(oc.sort_order) from site_collection_product oc where oc.product_id = site_products.id and oc.collection_id = ?) asc nulls last', [$source->collectionId]),
                // Featured first, then the owner's order inside this exact category, then newest.
                'category' => $query->orderByDesc('site_products.featured')
                    ->orderByRaw('(select min(oc.sort_order) from site_category_product oc where oc.product_id = site_products.id and oc.category_id = ?) asc nulls last', [$source->categoryId]),
                default => $query->orderByDesc('site_products.featured'),
            },
        };
        $query->orderByDesc('site_products.id');
    }

    /**
     * Filters built from the option values present among the source's products, with counts.
     *
     * @return list<array{name: string, swatch: bool, chosen: int, values: list<array{label: string, swatch: ?string, count: int, checked: bool}>}>
     */
    private function facets(ListingSource $source, array $state): array
    {
        $ids = $this->base($source)->select('site_products.id')->toBase();
        $rows = DB::connection('tenant')->table('site_product_options as o')
            ->crossJoin(DB::raw('jsonb_array_elements(o."values") with ordinality as e(value, ordinality)'))
            ->whereIn('o.product_id', $ids)
            ->selectRaw("o.name, e.value ->> 'label' as label, min(e.value ->> 'swatch') as swatch, min(o.position) as pos, min(e.ordinality) as ord")
            ->groupBy('o.name', DB::raw("e.value ->> 'label'"))
            ->orderBy('pos')->orderBy('o.name')->orderBy('ord')
            ->limit(self::MAX_OPTIONS * self::MAX_VALUES)
            ->get();

        $facets = [];
        foreach ($rows as $row) {
            $name = (string) $row->name;
            $label = trim((string) $row->label);
            if ($label === '' || (! isset($facets[$name]) && count($facets) >= self::MAX_OPTIONS)) {
                continue;
            }
            $facets[$name] ??= ['name' => $name, 'values' => []];
            if (count($facets[$name]['values']) < self::MAX_VALUES) {
                $swatch = is_string($row->swatch) && preg_match('/^#[0-9a-fA-F]{6}$/', $row->swatch) ? strtolower($row->swatch) : null;
                $facets[$name]['values'][$label] = ['label' => $label, 'swatch' => $swatch, 'count' => 0, 'checked' => in_array($label, $state['options'][$name] ?? [], true)];
            }
        }

        $out = [];
        foreach ($facets as $name => $facet) {
            $counts = $this->variantWhere(
                DB::connection('tenant')->table('site_product_variants as v')
                    ->join('site_products', 'site_products.id', '=', 'v.product_id')
                    ->where('v.is_active', true)
                    ->whereIn('v.product_id', $ids)
                    ->whereRaw('(v.option_values ->> ?) is not null', [$name]),
                $state,
                $name,
            )->selectRaw('(v.option_values ->> ?) as value, count(distinct v.product_id) as n', [$name])
                ->groupByRaw('1')
                ->pluck('n', 'value');
            $values = [];
            foreach ($facet['values'] as $label => $value) {
                $value['count'] = (int) ($counts[$label] ?? 0);
                // Values no product has with the other choices drop out, unless chosen.
                if ($value['count'] > 0 || $value['checked']) {
                    $values[] = $value;
                }
            }
            if ($values !== []) {
                $out[] = [
                    'name' => $name,
                    'swatch' => count(array_filter($values, static fn (array $v) => $v['swatch'] !== null)) > 0,
                    'chosen' => count(array_filter($values, static fn (array $v) => $v['checked'])),
                    'values' => $values,
                ];
            }
        }

        return $out;
    }

    /** Lowest and highest price in whole rupees across the source. @return array{min: int, max: int} */
    private function bounds(ListingSource $source): array
    {
        $row = $this->base($source)->toBase()->selectRaw('min('.self::MIN_PRICE_SQL.') as lo, max('.self::MAX_PRICE_SQL.') as hi')->first();

        return ['min' => (int) floor(((int) ($row->lo ?? 0)) / 100), 'max' => (int) ceil(((int) ($row->hi ?? 0)) / 100)];
    }

    /** "₹500 to ₹2,000", "From ₹500", "Up to ₹2,000". */
    public static function priceLabel(?int $min, ?int $max): string
    {
        return match (true) {
            $min !== null && $max !== null => Money::format($min * 100).' to '.Money::format($max * 100),
            $min !== null => 'From '.Money::format($min * 100),
            default => 'Up to '.Money::format((int) $max * 100),
        };
    }
}
