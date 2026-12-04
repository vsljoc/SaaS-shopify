<?php

declare(strict_types=1);

namespace App\Shipping;

/**
 * Studio shipping: the platform's rate card (central platform_settings key "shipping"). Stores
 * that choose Studio shipping charge these rates; the platform arranges couriers (courier APIs
 * and the shipping wallet come later).
 */
final class PlatformShipping
{
    public const KEY = 'shipping';

    public static function defaults(): array
    {
        return [
            'within_state_minor' => 6000,
            'rest_of_india_minor' => 9000,
            'extra_per_500g_minor' => 3000,
            'free_over_minor' => null,
            'cod_fee_minor' => 4000,
            'eta' => '3–7 working days',
        ];
    }

    public static function normalise(mixed $doc): array
    {
        $doc = is_array($doc) ? $doc : [];
        $out = self::defaults();
        foreach (['within_state_minor', 'rest_of_india_minor', 'extra_per_500g_minor', 'cod_fee_minor'] as $key) {
            if (isset($doc[$key]) && is_numeric($doc[$key]) && (int) $doc[$key] >= 0) {
                $out[$key] = (int) $doc[$key];
            }
        }
        $out['free_over_minor'] = isset($doc['free_over_minor']) && is_numeric($doc['free_over_minor']) && (int) $doc['free_over_minor'] > 0 ? (int) $doc['free_over_minor'] : null;
        if (is_string($doc['eta'] ?? null)) {
            $out['eta'] = mb_substr(trim($doc['eta']), 0, 60);
        }

        return $out;
    }
}
