<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SiteProduct;
use App\Models\Tenant\CartItem;
use App\Models\Tenant\SiteProductVariant;

/**
 * One cart line (one variant of a product) as the shopper sees it, with anything that blocks
 * checkout. problem: null | 'unavailable' (product deleted or unpublished, variant missing,
 * switched off or not this product's) | 'sold_out' | 'over_stock'. Stock is the variant's.
 */
final class CartLine
{
    public function __construct(
        public readonly CartItem $item,
        public readonly ?SiteProduct $product,
        public readonly ?SiteProductVariant $variant,
        public readonly ?string $problem,
        public readonly ?string $imagePath = null,
    ) {}

    /** Needs the item's product and variant loaded; $imagePath comes from CartService::picturePaths(). */
    public static function for(CartItem $item, ?string $imagePath = null): self
    {
        $product = $item->product;
        $variant = $item->variant;
        $problem = match (true) {
            ! self::buyable($product, $variant) => 'unavailable',
            $variant->stock_quantity <= 0 => 'sold_out',
            $item->quantity > $variant->stock_quantity => 'over_stock',
            default => null,
        };

        return new self($item, $product, $variant, $problem, $imagePath);
    }

    /** A published product and one of its own, switched-on variants. */
    public static function buyable(?SiteProduct $product, ?SiteProductVariant $variant): bool
    {
        return $product !== null && $product->status === 'published'
            && $variant !== null && $variant->is_active && (int) $variant->product_id === (int) $product->id;
    }

    public function name(): string
    {
        return $this->product?->name ?? 'Removed item';
    }

    /** "Indigo / M"; null for a product without options (its "Default" variant). */
    public function variantTitle(): ?string
    {
        return self::titleOf($this->variant);
    }

    /** Product name with the variant, for messages: "Chanderi saree (Indigo / M)". */
    public function label(): string
    {
        return self::labelFor($this->product, $this->variant);
    }

    public static function titleOf(?SiteProductVariant $variant): ?string
    {
        if (! $variant || $variant->isDefault()) {
            return null;
        }
        $title = trim((string) $variant->title);

        return $title === '' || $title === 'Default' ? null : $title;
    }

    public static function labelFor(?SiteProduct $product, ?SiteProductVariant $variant): string
    {
        $name = $product?->name ?? 'An item';
        $title = self::titleOf($variant);

        return $title === null ? $name : $name.' ('.$title.')';
    }

    public function stock(): int
    {
        return $this->variant ? Stock::available($this->variant) : 0;
    }

    public function imageUrl(): ?string
    {
        return $this->imagePath !== null && $this->imagePath !== '' ? global_asset('storage/'.ltrim($this->imagePath, '/')) : null;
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
