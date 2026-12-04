<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant\SiteProductVariant;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Stock wording and thresholds, for one variant or for a product's total. A quantity of LOW or
 * fewer reads "Only N left". A product's total (site_products.stock_quantity) is the sum of its
 * active variants' stock; an inactive variant counts as out of stock.
 */
final class Stock
{
    public const LOW = 5;

    public const STATES = ['in', 'low', 'out'];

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

    /** What a shopper can buy of this variant: its stock, or 0 when the owner switched it off. */
    public static function available(SiteProductVariant $variant): int
    {
        return $variant->is_active ? max(0, (int) $variant->stock_quantity) : 0;
    }

    public static function variantState(SiteProductVariant $variant): string
    {
        return self::state(self::available($variant));
    }

    public static function variantLabel(SiteProductVariant $variant): string
    {
        return $variant->is_active ? self::label((int) $variant->stock_quantity) : 'Unavailable';
    }

    /**
     * A product's total: the sum of its active variants' stock (what site_products.stock_quantity
     * must hold).
     *
     * @param  iterable<SiteProductVariant>  $variants
     */
    public static function total(iterable $variants): int
    {
        $total = 0;
        foreach ($variants as $variant) {
            $total += self::available($variant);
        }

        return $total;
    }

    /**
     * Narrows a product query (by its total) or a variant query to one stock state, e.g. the
     * admin products list's "Low stock" filter: Stock::whereState(SiteProduct::query(), 'low').
     */
    public static function whereState(Builder $query, string $state, string $column = 'stock_quantity'): Builder
    {
        return match ($state) {
            'out' => $query->where($column, '<=', 0),
            'low' => $query->whereBetween($column, [1, self::LOW]),
            'in' => $query->where($column, '>', self::LOW),
            default => throw new InvalidArgumentException('Unknown stock state '.$state.'.'),
        };
    }
}
