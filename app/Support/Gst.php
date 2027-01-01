<?php

declare(strict_types=1);

namespace App\Support;

/** Goods and services tax, for prices that include it. Everything in paise. */
final class Gst
{
    public const GSTIN = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    /** The rates a product can have, in hundredths of a percent. */
    public const RATES = [0, 25, 300, 500, 1200, 1800, 2800, 4000];

    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi',
        '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram',
        '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala',
        '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
    ];

    /** The tax inside a price. */
    public static function inside(int $minor, int $rate): int
    {
        return $rate <= 0 ? 0 : (int) round($minor * $rate / (10000 + $rate));
    }

    public static function percent(int $rate): string
    {
        return rtrim(rtrim(number_format($rate / 100, 2, '.', ''), '0'), '.').'%';
    }

    /** Is the buyer in the state of the seller? Then the tax is split in two halves. */
    public static function sameState(string $gstin, ?string $state): bool
    {
        $home = self::STATES[substr($gstin, 0, 2)] ?? null;
        $plain = static fn (?string $s): string => preg_replace('/[^a-z]/', '', strtolower(str_replace('&', 'and', (string) $s)));

        return $home !== null && $plain($home) === $plain($state);
    }

    /** @return array<string, int> name => amount */
    public static function split(int $tax, bool $sameState): array
    {
        return $sameState ? ['CGST' => intdiv($tax, 2), 'SGST' => $tax - intdiv($tax, 2)] : ['IGST' => $tax];
    }
}
