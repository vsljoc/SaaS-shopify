<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Amounts typed the way people write them ("1,450", "₹1,450.50", "1,00,000") to integer paise.
 * normalize() only drops the rupee sign and thousands commas that sit between digits; the result
 * still has to pass PATTERN, and nothing ever becomes a float.
 */
final class Rupees
{
    /** Up to ₹99,99,999.99, at most two decimal places. */
    public const PATTERN = '/\A(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?\z/';

    public static function normalize(mixed $typed): mixed
    {
        if (! is_string($typed)) {
            return $typed;
        }
        $clean = trim($typed);
        $clean = trim((string) preg_replace('/\A(?:₹|rs\.?|inr)\s*/iu', '', $clean));
        // Indian (1,00,000) or international (100,000) grouping only, so "1,45" is not read as 145.
        if (preg_match('/\A[0-9]{1,3}(?:(?:,[0-9]{2})*|(?:,[0-9]{3})*),[0-9]{3}(?:\.[0-9]+)?\z/', $clean) === 1) {
            $clean = str_replace(',', '', $clean);
        }

        return $clean;
    }

    /** A string that matched PATTERN, in paise. */
    public static function toMinor(string $rupees): int
    {
        [$whole, $paise] = array_pad(explode('.', $rupees, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($paise, 2, '0');
    }

    /** Paise as the form shows them: "8450" or "8450.50". */
    public static function forInput(?int $minor): string
    {
        if ($minor === null) {
            return '';
        }

        return $minor % 100 === 0 ? (string) intdiv($minor, 100) : number_format($minor / 100, 2, '.', '');
    }
}
