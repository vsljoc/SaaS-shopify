<?php

declare(strict_types=1);

namespace App\Services\Calendar\Payments;

/** Prices are whole minor units (paise, cents). Only two-decimal currencies both providers take. */
final class Money
{
    public const CURRENCIES = ['INR' => '₹', 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'AUD' => 'A$', 'CAD' => 'C$', 'SGD' => 'S$', 'AED' => 'AED '];

    /** Smallest price, in minor units: 1.00. Below this, card fees are more than the price. */
    public const MIN_MINOR = 100;

    public const MAX_MINOR = 100_000_000;

    public static function format(int $minor, string $currency): string
    {
        $symbol = self::CURRENCIES[strtoupper($currency)] ?? strtoupper($currency).' ';

        return $symbol.number_format($minor / 100, 2);
    }

    /** "1,250.5" → 125050. Null for blank. */
    public static function toMinor(?string $amount): ?int
    {
        $amount = str_replace([',', ' '], '', trim((string) $amount));
        if ($amount === '') {
            return null;
        }
        if (! preg_match('/^\d{1,7}(\.\d{1,2})?$/', $amount)) {
            throw new \InvalidArgumentException('Enter a price such as 500 or 499.99.');
        }
        [$whole, $part] = array_pad(explode('.', $amount), 2, '0');

        return (int) $whole * 100 + (int) str_pad($part, 2, '0');
    }

    public static function toInput(?int $minor): string
    {
        return $minor === null ? '' : number_format($minor / 100, 2, '.', '');
    }
}
