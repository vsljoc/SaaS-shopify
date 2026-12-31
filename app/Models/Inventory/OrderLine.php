<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderLine extends InventoryModel
{
    protected $table = 'inv_order_lines';

    protected $fillable = ['order_id', 'workspace_id', 'item_id', 'listing_id', 'external_id', 'sku', 'title', 'quantity', 'cancelled', 'unit_price_minor', 'taken'];

    protected $attributes = ['sku' => '', 'title' => '', 'cancelled' => 0, 'unit_price_minor' => 0, 'taken' => 0];

    protected $casts = ['quantity' => 'integer', 'cancelled' => 'integer', 'unit_price_minor' => 'integer', 'taken' => 'integer', 'item_id' => 'integer', 'listing_id' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
