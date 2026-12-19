<?php

declare(strict_types=1);

namespace App\Site\Properties;

/**
 * The filter a "Property list" section reads from the page address and keeps in step as visitors
 * choose. The query string is the contract, so filtered lists can be shared, menus and buttons can
 * open one ("/?deal=rent#homes"), and a backend can answer the same links later:
 *
 *   deal    sale or rent
 *   beds    1, 2, 3 or 4 (4 means four or more)
 *   budget  a deal and the most to pay in rupees, e.g. sale-10000000 or rent-40000; it implies the deal
 *   q       free text, up to 80 characters; every word must appear in the property
 *   sort    recommended (the owner's order, default), low or high (by price)
 *
 * fromQuery() never throws: an unknown value is dropped.
 */
final class PropertyFilter
{
    public const DEALS = ['sale' => 'Buy', 'rent' => 'Rent'];

    public const SORTS = ['recommended' => 'Recommended', 'low' => 'Price: low to high', 'high' => 'Price: high to low'];

    /** Budget steps in rupees; the list offers only those that leave some homes out and some in. */
    public const STEPS = [
        'sale' => [2500000, 5000000, 7500000, 10000000, 15000000, 20000000, 30000000, 50000000, 100000000],
        'rent' => [10000, 20000, 30000, 40000, 60000, 80000, 100000, 150000, 250000],
    ];

    private function __construct(
        public readonly string $deal,
        public readonly int $beds,
        public readonly int $max,
        public readonly string $q,
        public readonly string $sort,
    ) {}

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $text = static fn (string $key): string => is_string($query[$key] ?? null) ? $query[$key] : '';
        $deal = array_key_exists($text('deal'), self::DEALS) ? $text('deal') : '';
        $max = 0;
        // A budget for the other deal is left over from an earlier choice: the deal wins.
        if (preg_match('/^(sale|rent)-(\d{4,10})$/', $text('budget'), $m) && ($deal === '' || $deal === $m[1])) {
            [$deal, $max] = [$m[1], (int) $m[2]];
        }
        $beds = ctype_digit($text('beds')) ? (int) $text('beds') : 0;
        $q = trim(preg_replace('/\s+/u', ' ', strip_tags($text('q'))) ?? '');

        return new self($deal, $beds >= 1 && $beds <= 4 ? $beds : 0, $max, mb_substr($q, 0, 80), array_key_exists($text('sort'), self::SORTS) ? $text('sort') : 'recommended');
    }

    public function budget(): string
    {
        return $this->max > 0 ? $this->deal.'-'.$this->max : '';
    }

    /** @param array{deal: string, beds: int, amount: ?int, find: string} $property */
    public function matches(array $property): bool
    {
        if ($this->deal !== '' && $property['deal'] !== $this->deal) {
            return false;
        }
        if ($this->beds > 0 && ($this->beds === 4 ? $property['beds'] < 4 : $property['beds'] !== $this->beds)) {
            return false;
        }
        // "Price on request" has no amount and stays in: better one call too many than a hidden home.
        if ($this->max > 0 && $property['amount'] !== null && $property['amount'] > $this->max) {
            return false;
        }
        foreach (array_filter(explode(' ', mb_strtolower($this->q))) as $word) {
            if (! str_contains($property['find'], $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The list in the chosen order; homes without an amount go last.
     *
     * @template T of array
     * @param list<T> $properties
     * @return list<T>
     */
    public function sort(array $properties): array
    {
        if ($this->sort !== 'recommended') {
            $way = $this->sort === 'low' ? 1 : -1;
            usort($properties, static fn (array $a, array $b): int => [$a['amount'] === null, $way * (int) $a['amount']] <=> [$b['amount'] === null, $way * (int) $b['amount']]);
        }

        return $properties;
    }

    /**
     * The rupees in a price as the owner writes it: "₹1.35 crore", "₹85 lakh", "₹42,000 a month",
     * "45k". Null when it names no amount ("Price on request"). A range counts from its first number.
     */
    public static function amount(string $price): ?int
    {
        if (! preg_match('/(\d[\d,]*(?:\.\d+)?)\s*(crores?|cr|lakhs?|lacs?|l|k|thousand)?\b/iu', $price, $m)) {
            return null;
        }
        // "₹1.2 – 1.5 crore": the first number takes the unit written after the second.
        $unit = strtolower($m[2] ?? '');
        if ($unit === '' && preg_match('/^\s*(?:-|–|to)\s*[₹]?\s*[\d,.]+\s*(crores?|cr|lakhs?|lacs?|l|k)\b/iu', substr($price, (int) strpos($price, $m[1]) + strlen($m[1])), $n)) {
            $unit = strtolower($n[1]);
        }
        $times = match (true) {
            str_starts_with($unit, 'cr') => 10000000,
            str_starts_with($unit, 'l') => 100000,
            $unit === 'k', $unit === 'thousand' => 1000,
            default => 1,
        };
        $amount = (int) round((float) str_replace(',', '', $m[1]) * $times);

        return $amount > 0 ? $amount : null;
    }

    /** A budget step as people say it: "₹1.5 crore", "₹75 lakh", "₹40,000". */
    public static function say(int $rupees): string
    {
        $short = static fn (float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

        return '₹'.match (true) {
            $rupees >= 10000000 => $short($rupees / 10000000).' crore',
            $rupees >= 100000 => $short($rupees / 100000).' lakh',
            default => number_format($rupees),
        };
    }

    /**
     * Budget choices per deal for these homes.
     *
     * @param list<array{deal: string, amount: ?int}> $properties
     * @return array<string, array<string, string>> deal => [value => label]
     */
    public static function budgets(array $properties): array
    {
        $out = [];
        foreach (self::STEPS as $deal => $steps) {
            $amounts = array_filter(array_map(static fn (array $p) => $p['deal'] === $deal ? $p['amount'] : null, $properties));
            foreach ($steps as $step) {
                if ($amounts !== [] && $step >= min($amounts) && $step < max($amounts)) {
                    $out[$deal][$deal.'-'.$step] = 'Up to '.self::say($step);
                }
            }
        }

        return $out;
    }
}
