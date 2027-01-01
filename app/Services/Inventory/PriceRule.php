<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Support\Money;

/** How a channel's price comes from the price here: another currency, so many percent, a fixed amount, then a nice ending. */
final class PriceRule
{
    public const EXACT = 'none';
    public const WHOLE = 'whole';
    public const NINE = 'nine';
    public const NINETY_NINE = 'ninetynine';
    public const CENTS = 'cents';

    /** name => words, and examples for a price of 412.40 */
    public const ROUND = [
        self::EXACT => ['Leave it exact', '412.40'], self::WHOLE => ['Whole numbers', '412'], self::NINE => ['Ending in 9', '409 or 419'],
        self::NINETY_NINE => ['Ending in 99', '399 or 499'], self::CENTS => ['Ending in .99', '411.99 or 412.99'],
    ];

    /** Money without cents. */
    private const NO_CENTS = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /** @param array<string, float> $rates "INR>USD" => how many INR one USD is worth */
    public function __construct(
        public readonly float $percent = 0,
        public readonly int $fixedMinor = 0,
        public readonly string $round = self::EXACT,
        public readonly array $rates = [],
        public readonly bool $belowCost = false,
    ) {}

    public static function of(Channel $channel): self
    {
        $r = $channel->price_rule ?? [];

        return new self((float) ($r['percent'] ?? 0), (int) ($r['fixed_minor'] ?? 0), isset(self::ROUND[$r['round'] ?? '']) ? $r['round'] : self::EXACT, array_map(floatval(...), $r['rates'] ?? []), (bool) ($r['below_cost'] ?? false));
    }

    /** @return array<string, mixed> as it is kept with the channel */
    public function toArray(): array
    {
        return ['percent' => $this->percent, 'fixed_minor' => $this->fixedMinor, 'round' => $this->round, 'rates' => $this->rates, 'below_cost' => $this->belowCost];
    }

    /** Flipkart takes whole rupees only, and some money has no smaller part. */
    public static function wholeOnly(string $kind, string $currency): bool
    {
        return $kind === 'flipkart' || in_array(strtoupper($currency), self::NO_CENTS, true);
    }

    /** The price at the channel. Null: the exchange rate is missing. 0: the rule leaves nothing. */
    public function price(int $minor, string $from, string $to, bool $whole = false): ?int
    {
        $there = $this->convert($minor, $from, $to);
        if ($there === null) {
            return null;
        }
        $how = $whole && in_array($this->round, [self::EXACT, self::CENTS], true) ? self::WHOLE : $this->round;

        return max(0, self::rounded((int) round($there * (1 + $this->percent / 100) + $this->fixedMinor), $how));
    }

    /** The same amount in the money of the channel, without the rest of the rule. */
    public function convert(int $minor, string $from, string $to): ?float
    {
        if ($from === $to) {
            return $minor;
        }
        $rate = $this->rates[self::pair($from, $to)] ?? 0;

        return $rate > 0 ? $minor / $rate : null;
    }

    public static function pair(string $from, string $to): string
    {
        return $from.'>'.$to;
    }

    /** The price here that gives this price there, as a whole number when one does. */
    public function undo(int $shown, bool $whole = false): int
    {
        $exact = ($shown - $this->fixedMinor) / (1 + $this->percent / 100);
        foreach ([(int) round($exact / 100) * 100, (int) round($exact)] as $try) {
            if ($try > 0 && $this->price($try, '', '', $whole) === $shown) {
                return $try;
            }
        }

        return $exact >= 1 ? (int) round($exact) : $shown;
    }

    /** Whether channels of the same currency simply show the price here. */
    public function isPlain(): bool
    {
        return $this->percent == 0 && $this->fixedMinor === 0 && $this->round === self::EXACT;
    }

    /** "12% more, plus ₹10, ending in 9" */
    public function words(string $currency = 'INR'): string
    {
        $say = array_filter([
            $this->percent == 0 ? null : rtrim(rtrim(number_format(abs($this->percent), 2, '.', ''), '0'), '.').'% '.($this->percent > 0 ? 'more' : 'less'),
            $this->fixedMinor === 0 ? null : ($this->fixedMinor > 0 ? 'plus ' : 'minus ').Money::format(abs($this->fixedMinor), $currency),
            $this->round === self::EXACT ? null : lcfirst(self::ROUND[$this->round][0]),
        ]);

        return $say === [] ? 'The same as your price here' : 'Your price here, '.implode(', ', $say);
    }

    /** To the nearest. An ending that would leave nothing of a small price gives way to the next simpler one. */
    private static function rounded(int $minor, string $how): int
    {
        $to = static fn (int $step, int $less): int => (int) round(($minor + $less) / $step) * $step - $less;
        $price = match ($how) {
            self::WHOLE => $to(100, 0), self::NINE => $to(1000, 100), self::CENTS => $to(100, 1),
            self::NINETY_NINE => $minor >= 50000 ? $to(10000, 100) : $to(1000, 100), default => $minor,
        };

        return $price > 0 || $how === self::WHOLE || $how === self::EXACT ? $price : self::rounded($minor, $how === self::CENTS ? self::EXACT : self::WHOLE);
    }
}
