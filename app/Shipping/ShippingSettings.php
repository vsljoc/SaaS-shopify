<?php

declare(strict_types=1);

namespace App\Shipping;

/**
 * A store's shipping document (site_settings key "shipping", design/notes/PAYMENTS.md §1) and the
 * cash-on-delivery document (key "cod"). normalise() fills defaults and drops anything invalid,
 * so readers can trust the shape; the admin form request validates before saving.
 */
final class ShippingSettings
{
    public const KEY = 'shipping';

    public const COD_KEY = 'cod';

    public const MAX_PINCODES = 2000;

    public static function defaults(): array
    {
        return [
            'mode' => 'own',
            'origin_state' => null,
            'origin_pincode' => null,
            'rates' => [
                'type' => 'flat',
                'flat_minor' => 0,
                'slabs' => [],
                'extra_per_500g_minor' => 0,
                'free_over_minor' => null,
                'state_extra' => [],
            ],
            'eta' => '',
            'pincodes' => ['mode' => 'all', 'list' => []],
        ];
    }

    public static function normalise(mixed $doc): array
    {
        $doc = is_array($doc) ? $doc : [];
        $out = self::defaults();
        $out['mode'] = ($doc['mode'] ?? 'own') === 'platform' ? 'platform' : 'own';
        $out['origin_state'] = IndianStates::canonical($doc['origin_state'] ?? null);
        $out['origin_pincode'] = self::pincode($doc['origin_pincode'] ?? null);
        $rates = is_array($doc['rates'] ?? null) ? $doc['rates'] : [];
        $out['rates']['type'] = ($rates['type'] ?? 'flat') === 'weight' ? 'weight' : 'flat';
        $out['rates']['flat_minor'] = self::money($rates['flat_minor'] ?? 0) ?? 0;
        $slabs = [];
        foreach (is_array($rates['slabs'] ?? null) ? $rates['slabs'] : [] as $slab) {
            $grams = is_numeric($slab['up_to_grams'] ?? null) ? (int) $slab['up_to_grams'] : 0;
            $minor = self::money($slab['minor'] ?? null);
            if ($grams >= 1 && $grams <= 100000 && $minor !== null) {
                $slabs[$grams] = ['up_to_grams' => $grams, 'minor' => $minor];
            }
        }
        ksort($slabs);
        $out['rates']['slabs'] = array_values(array_slice($slabs, 0, 20, true));
        $out['rates']['extra_per_500g_minor'] = self::money($rates['extra_per_500g_minor'] ?? 0) ?? 0;
        $out['rates']['free_over_minor'] = self::money($rates['free_over_minor'] ?? null);
        $extras = [];
        foreach (is_array($rates['state_extra'] ?? null) ? $rates['state_extra'] : [] as $row) {
            $state = IndianStates::canonical($row['state'] ?? null);
            $minor = self::money($row['minor'] ?? null);
            if ($state !== null && $minor !== null) {
                $extras[$state] = ['state' => $state, 'minor' => $minor];
            }
        }
        $out['rates']['state_extra'] = array_values($extras);
        $out['eta'] = mb_substr(trim(is_string($doc['eta'] ?? null) ? $doc['eta'] : ''), 0, 60);
        $pin = is_array($doc['pincodes'] ?? null) ? $doc['pincodes'] : [];
        $out['pincodes']['mode'] = in_array($pin['mode'] ?? 'all', ['all', 'only', 'except'], true) ? ($pin['mode'] ?? 'all') : 'all';
        $out['pincodes']['list'] = self::pincodeList($pin['list'] ?? []);

        return $out;
    }

    public static function codDefaults(): array
    {
        return ['enabled' => true, 'fee_minor' => 0, 'max_order_minor' => null];
    }

    public static function normaliseCod(mixed $doc): array
    {
        $doc = is_array($doc) ? $doc : [];

        return [
            'enabled' => (bool) ($doc['enabled'] ?? true),
            'fee_minor' => self::money($doc['fee_minor'] ?? 0) ?? 0,
            'max_order_minor' => self::money($doc['max_order_minor'] ?? null),
        ];
    }

    /** Pincodes and prefixes ("3020*") from a list or text (one per line, or comma separated). @return list<string> */
    public static function pincodeList(mixed $input): array
    {
        $items = is_array($input) ? $input : preg_split('/[\s,;]+/', (string) $input);
        $out = [];
        foreach ($items ?: [] as $item) {
            $item = trim((string) $item);
            if (preg_match('/^\d{6}$/', $item) || preg_match('/^\d{1,5}\*$/', $item)) {
                $out[$item] = true;
            }
            if (count($out) >= self::MAX_PINCODES) {
                break;
            }
        }

        // Numeric keys come back as integers: keep pincodes as strings.
        return array_map('strval', array_keys($out));
    }

    /** Whether a pincode matches a list entry (exact, or "3020*" prefix). */
    public static function pincodeMatches(string $pincode, array $list): bool
    {
        foreach ($list as $entry) {
            $entry = (string) $entry;
            if (str_ends_with($entry, '*') ? str_starts_with($pincode, rtrim($entry, '*')) : $pincode === $entry) {
                return true;
            }
        }

        return false;
    }

    public static function pincode(mixed $value): ?string
    {
        $value = preg_replace('/\s+/', '', (string) $value);

        return preg_match('/^\d{6}$/', (string) $value) ? $value : null;
    }

    private static function money(mixed $value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }
        $minor = (int) $value;

        return $minor >= 0 && $minor <= 100_000_000 ? $minor : null;
    }
}
