<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Shopper-facing stock wording. A product with LOW or fewer pieces left shows "Only N left".
 */
final class Stock
{
    public const LOW = 5;

    /** in | low | out */
    public static function state(int $quantity): string
    {
        return match (true) {
            $quantity <= 0 => 'out',
            $quantity <= self::LOW => 'low',
            default => 'in',
        };
    }

    public static function label(int $quantity): string
    {
        return match (self::state($quantity)) {
            'out' => 'Sold out',
            'low' => 'Only '.$quantity.' left',
            default => 'In stock',
        };
    }
}
