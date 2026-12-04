<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SiteProduct;
use App\Models\Tenant\CartItem;

/**
 * One cart line as the shopper sees it, with anything that blocks checkout.
 * problem: null | 'unavailable' (deleted or unpublished) | 'sold_out' | 'over_stock'.
 */
final class CartLine
{
    public function __construct(
        public readonly CartItem $item,
        public readonly ?SiteProduct $product,
        public readonly ?string $problem,
    ) {}

    public static function for(CartItem $item): self
    {
        $product = $item->product;
        $problem = match (true) {
            ! $product || $product->status !== 'published' => 'unavailable',
            $product->stock_quantity <= 0 => 'sold_out',
            $item->quantity > $product->stock_quantity => 'over_stock',
            default => null,
        };

        return new self($item, $product, $problem);
    }

    public function name(): string
    {
        return $this->product?->name ?? 'Removed item';
    }

    public function stock(): int
    {
        return (int) ($this->product?->stock_quantity ?? 0);
    }

    public function totalMinor(): int
    {
        return (int) $this->item->quantity * (int) $this->item->unit_price_minor;
    }

    /** Stepper ceiling: what is in stock, capped by the request rule (99). */
    public function maxQuantity(): int
    {
        return max(1, min(99, $this->stock()));
    }

    public function problemMessage(): ?string
    {
        return match ($this->problem) {
            'unavailable' => 'No longer available. Remove it to check out.',
            'sold_out' => 'Sold out since you added it. Remove it to check out.',
            'over_stock' => 'Only '.$this->stock().' left. Lower the quantity to '.$this->stock().' to check out.',
            default => null,
        };
    }
}
