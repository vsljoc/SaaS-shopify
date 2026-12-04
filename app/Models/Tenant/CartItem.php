<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Models\SiteProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a cart: one variant of a product (unique per cart) at the price it was added at. */
class CartItem extends Model
{
    protected $fillable = ['cart_id', 'product_id', 'variant_id', 'quantity', 'unit_price_minor'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'variant_id' => 'integer', 'quantity' => 'integer', 'unit_price_minor' => 'integer'];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(SiteProduct::class, 'product_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(SiteProductVariant::class, 'variant_id');
    }

    public function lineTotalMinor(): int
    {
        return $this->quantity * $this->unit_price_minor;
    }
}
