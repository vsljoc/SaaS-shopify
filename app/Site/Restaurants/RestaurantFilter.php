<?php

declare(strict_types=1);

namespace App\Site\Restaurants;

use Illuminate\Support\Str;

/**
 * The filter a "Restaurant list" section reads from the page address and keeps in step as visitors
 * pick a cuisine, type in the search box or change the order. The query string is the contract, so a
 * backend (a restaurants table, a delivery partner's API) can answer the same links later:
 *
 *   cuisine  a cuisine slug, as slug() makes it from the label ("North Indian" -> "north-indian")
 *   q        free text, up to 80 characters, matched against name, cuisines and tags
 *   sort     recommended (the owner's order, default), rating (highest first) or offers (offers first)
 *
 * fromQuery() never throws: an unknown value is dropped. A backend that must refuse bad input
 * validates with rules() first, e.g. `$request->validate(RestaurantFilter::rules())`.
 *
 * apply() filters and orders a list of restaurants shaped like RestaurantList::data() builds them
 * (name, cuisines [slug => label], rating, tags), so a backend can hand its rows to the same view.
 */
final class RestaurantFilter
{
    public const FIELDS = ['cuisine', 'q', 'sort'];

    public const SORTS = ['recommended' => 'Recommended', 'rating' => 'Top rated', 'offers' => 'Offers first'];

    private function __construct(
        public readonly string $cuisine,
        public readonly string $q,
        public readonly string $sort,
    ) {}

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $cuisine = self::slug((string) ($query['cuisine'] ?? ''));
        $q = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($query['q'] ?? ''))) ?? '');
        $sort = (string) ($query['sort'] ?? '');

        return new self(mb_substr($cuisine, 0, 40), mb_substr($q, 0, 80), array_key_exists($sort, self::SORTS) ? $sort : 'recommended');
    }

    /** Laravel validation rules for the same fields. */
    public static function rules(): array
    {
        return [
            'cuisine' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]*$/'],
            'q' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', 'in:'.implode(',', array_keys(self::SORTS))],
        ];
    }

    /** The slug a cuisine label is filtered by ("North Indian" -> "north-indian"). */
    public static function slug(string $label): string
    {
        return Str::slug(mb_substr(trim($label), 0, 60));
    }

    /** True when the visitor narrowed or reordered the list. */
    public function isFiltered(): bool
    {
        return $this->cuisine !== '' || $this->q !== '' || $this->sort !== 'recommended';
    }

    /**
     * Whether one restaurant passes the cuisine and the search words (every word must appear).
     *
     * @param array{name: string, cuisines: array<string, string>, tags?: list<string>} $restaurant
     */
    public function matches(array $restaurant): bool
    {
        if ($this->cuisine !== '' && ! array_key_exists($this->cuisine, $restaurant['cuisines'])) {
            return false;
        }
        if ($this->q === '') {
            return true;
        }
        $haystack = self::haystack($restaurant);
        foreach (preg_split('/\s+/u', mb_strtolower($this->q)) ?: [] as $word) {
            if ($word !== '' && ! str_contains($haystack, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The restaurants that match, in the chosen order (a stable sort: ties keep the owner's order).
     *
     * @param list<array{name: string, cuisines: array<string, string>, rating?: ?float, tags?: list<string>}> $restaurants
     * @return list<array>
     */
    public function apply(array $restaurants): array
    {
        $kept = array_values(array_filter($restaurants, fn (array $r) => $this->matches($r)));

        return $this->order($kept);
    }

    /**
     * @param list<array> $restaurants
     * @return list<array>
     */
    public function order(array $restaurants): array
    {
        if ($this->sort === 'recommended') {
            return $restaurants;
        }
        $keyed = [];
        foreach ($restaurants as $n => $r) {
            $keyed[] = [$this->sort === 'rating' ? -(float) ($r['rating'] ?? 0) : (self::hasOffer($r) ? 0 : 1), $n, $r];
        }
        usort($keyed, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(fn ($row) => $row[2], $keyed);
    }

    /** @return array<string, string> */
    public function toQuery(): array
    {
        return array_filter(['cuisine' => $this->cuisine, 'q' => $this->q, 'sort' => $this->sort === 'recommended' ? '' : $this->sort], fn ($v) => $v !== '');
    }

    /** A tag such as "15% off" or "Deal" marks an offer. */
    public static function hasOffer(array $restaurant): bool
    {
        foreach ($restaurant['tags'] ?? [] as $tag) {
            if (preg_match('/%|\boff\b|\bdeal\b|\bfree\b/i', (string) $tag)) {
                return true;
            }
        }

        return false;
    }

    /** The lower-case words a search looks through. */
    public static function haystack(array $restaurant): string
    {
        return mb_strtolower(implode(' ', [$restaurant['name'], ...array_values($restaurant['cuisines']), ...($restaurant['tags'] ?? [])]));
    }
}
