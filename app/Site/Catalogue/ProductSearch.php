<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Query\Builder;

/**
 * Store search (STORE.md §2): every word must appear, case-insensitively, in the product's name,
 * short description, tags, the name of a public category it is in, an option value of one of its
 * variants, or a variant's SKU. Up to five words of up to 40 characters; LIKE wildcards in the
 * words are matched literally.
 */
final class ProductSearch
{
    public const MAX_LENGTH = 100;
    private const MAX_WORDS = 5;

    /** The query as typed, tidied: trimmed, single spaces, at most 100 characters. */
    public static function clean(mixed $query): string
    {
        $query = is_string($query) ? $query : '';
        $query = trim((string) preg_replace('/\s+/u', ' ', $query));

        return mb_substr($query, 0, self::MAX_LENGTH);
    }

    /** @return list<string> */
    public static function words(string $query): array
    {
        $words = array_values(array_unique(array_filter(explode(' ', mb_strtolower(self::clean($query))), static fn (string $w) => $w !== '')));

        return array_map(static fn (string $w) => mb_substr($w, 0, 40), array_slice($words, 0, self::MAX_WORDS));
    }

    /** An ILIKE pattern that matches the word anywhere, with % _ and \ taken literally. */
    public static function pattern(string $word): string
    {
        return '%'.addcslashes($word, '\\%_').'%';
    }

    /**
     * Adds the search to a query on site_products. $categoryIds are the public categories (hidden
     * ones never make a product match).
     *
     * @param  list<int>  $categoryIds
     */
    public static function apply(BuilderContract $query, string $search, array $categoryIds): void
    {
        foreach (self::words($search) as $word) {
            $like = self::pattern($word);
            $query->where(function ($w) use ($like, $categoryIds): void {
                $w->where('site_products.name', 'ilike', $like)
                    ->orWhere('site_products.short_description', 'ilike', $like)
                    ->orWhereExists(static fn (Builder $s) => $s->selectRaw('1')
                        ->fromRaw('jsonb_array_elements_text(site_products.tags) as search_tag(value)')
                        ->where('search_tag.value', 'ilike', $like))
                    ->orWhereExists(static fn (Builder $s) => $s->selectRaw('1')->from('site_product_variants as sv')
                        ->whereColumn('sv.product_id', 'site_products.id')->where('sv.is_active', true)
                        ->where(static fn (Builder $o) => $o->where('sv.sku', 'ilike', $like)
                            ->orWhereExists(static fn (Builder $e) => $e->selectRaw('1')
                                ->fromRaw('jsonb_each_text(sv.option_values) as search_option(key, value)')
                                ->where('search_option.value', 'ilike', $like))));
                if ($categoryIds !== []) {
                    $w->orWhereExists(static fn (Builder $s) => $s->selectRaw('1')->from('site_category_product as scp')
                        ->join('site_categories as sc', 'sc.id', '=', 'scp.category_id')
                        ->whereColumn('scp.product_id', 'site_products.id')
                        ->whereIn('scp.category_id', $categoryIds)
                        ->where('sc.name', 'ilike', $like));
                }
            });
        }
    }

    /** SQL rank for "Best match": the whole phrase in the name first, then any word in the name. */
    public static function rank(string $search): array
    {
        $words = self::words($search);
        if ($words === []) {
            return ['0', []];
        }
        $phrase = self::pattern(mb_strtolower(self::clean($search)));
        $first = self::pattern($words[0]);

        return ["case when site_products.name ilike ? then 0 when site_products.name ilike ? then 1 else 2 end", [$phrase, $first]];
    }
}
