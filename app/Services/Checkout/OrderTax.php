<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Support\Gst;

/** Shares a discount between the lines of an order and works out the GST inside each of them. Everything in paise. */
final class OrderTax
{
    /**
     * @param  array<int|string, array{minor: int, rate: int}>  $lines
     * @param  int  $extra  delivery and cash handling: taxed like the highest rate in the order
     * @return array{lines: array<int|string, array{discount: int, tax: int}>, tax: int}
     */
    public static function share(array $lines, int $discount, int $extra): array
    {
        $left = $discount;
        $rest = array_sum(array_column($lines, 'minor'));
        $out = [];
        $total = 0;
        $highest = 0;
        foreach ($lines as $key => $line) {
            // The last line takes what rounding left over.
            $part = $rest > 0 ? (int) round($left * $line['minor'] / $rest) : 0;
            $left -= $part;
            $rest -= $line['minor'];
            $tax = Gst::inside($line['minor'] - $part, $line['rate']);
            $total += $tax;
            $highest = max($highest, $line['rate']);
            $out[$key] = ['discount' => $part, 'tax' => $tax];
        }

        return ['lines' => $out, 'tax' => $total + Gst::inside($extra, $highest)];
    }
}
