<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Formats integer minor units for display. Whole amounts drop the zero paise (₹1,450);
 * anything else keeps two decimals (₹1,450.50). INR uses Indian digit grouping.
 */
final class Money
{
    private const SYMBOLS = ['INR' => '₹', 'USD' => '$'];

    public static function format(int|string|null $minor, string $currency = 'INR'): string
    {
        $minor = (int) ($minor ?? 0);
        $negative = $minor < 0;
        $minor = abs($minor);
        $major = intdiv($minor, 100);
        $paise = $minor % 100;
        $grouped = strtoupper($currency) === 'INR' ? self::indianGrouping($major) : number_format($major);
        $text = (self::SYMBOLS[strtoupper($currency)] ?? strtoupper($currency).' ').$grouped.($paise > 0 ? '.'.str_pad((string) $paise, 2, '0', STR_PAD_LEFT) : '');

        return $negative ? '−'.$text : $text;
    }

    /** For the scale of a chart: ₹950, ₹12.5k, ₹1.5 L, ₹2 Cr. */
    public static function short(int $minor, string $currency = 'INR'): string
    {
        $major = $minor / 100;
        $steps = strtoupper($currency) === 'INR' ? [[10000000, ' Cr'], [100000, ' L'], [1000, 'k']] : [[1000000, 'M'], [1000, 'k']];
        [$by, $word] = [1, ''];
        foreach ($steps as [$step, $name]) {
            if (abs($major) >= $step) {
                [$by, $word] = [$step, $name];
                break;
            }
        }

        return (self::SYMBOLS[strtoupper($currency)] ?? strtoupper($currency).' ').rtrim(rtrim(number_format($major / $by, 1, '.', ''), '0'), '.').$word;
    }

    private static function indianGrouping(int $value): string
    {
        $digits = (string) $value;
        if (strlen($digits) <= 3) {
            return $digits;
        }
        $last3 = substr($digits, -3);
        $rest = substr($digits, 0, -3);

        return preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;
    }
}
