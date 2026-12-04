<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Models\SiteProduct;
use App\Repositories\SiteProductRepository;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\TemplateDemo;
use Illuminate\Support\Collection;

/**
 * Product cards from the store's published catalogue: the newest, or products the owner picks.
 * With search on, the visitor's ?q= and ?sort= filter the newest list (like the old home page).
 * Template demos (RenderContext::demo) use TemplateDemo's sample products and never query.
 */
final class FeaturedProducts extends SectionType
{
    public const SORTS = ['newest', 'price_low', 'price_high', 'name'];

    public function key(): string { return 'featured-products'; }

    public function name(): string { return 'Products'; }

    public function group(): string { return 'commerce'; }

    public function description(): string { return 'Your newest products, or ones you choose, with search and sort.'; }

    public function kinds(): array
    {
        return [self::KIND_STORE];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::select('source', 'Show', ['newest' => 'My newest products', 'selected' => 'Products I choose']),
            Field::products('products', 'Products to show', 24)->help('Used when "Products I choose" is selected.'),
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
        $selected = ($settings['source'] ?? 'newest') === 'selected';
        $ids = $selected ? array_values(array_filter(array_map('intval', is_array($settings['products'] ?? null) ? $settings['products'] : []), static fn (int $id) => $id > 0)) : [];
        $searchable = (bool) ($settings['show_search'] ?? true) && ! $selected;
        $search = $searchable && ! $context->demo ? self::search($context->query) : '';
        $sort = $searchable && ! $context->demo ? self::sort($context->query) : 'newest';

        if ($context->demo) {
            /** @var Collection $all */
            $all = collect(TemplateDemo::for((string) ($context->template['key'] ?? ''))['products']);
            if ($ids !== []) {
                $all = $all->filter(static fn (object $p) => in_array((int) $p->id, $ids, true));
            }
            $products = $all->take($limit)->values();
            $total = $all->count();
        } elseif ($selected) {
            if ($ids === []) {
                return null;
            }
            $found = SiteProduct::query()->where('status', 'published')->whereIn('id', $ids)->get()->keyBy('id');
            $products = collect($ids)->map(static fn (int $id) => $found->get($id))->filter()->take($limit)->values();
            $total = $products->count();
        } else {
            $repository = app(SiteProductRepository::class);
            $products = $repository->publishedForCurrentTenant($limit, $search !== '' ? $search : null, $sort);
            // The total ignores the search, so "no results" and "nothing published" read differently.
            $total = $repository->publishedCountForCurrentTenant();
        }

        if ($total === 0 || ($products->isEmpty() && $search === '')) {
            return null;
        }

        return ['products' => $products, 'total' => $total, 'search' => $search, 'sort' => $sort, 'searchable' => $searchable];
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
