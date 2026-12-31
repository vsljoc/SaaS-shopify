<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One product of an order at a supplier: how many were ordered, and how many are here. */
class PurchaseLine extends InventoryModel
{
    protected $table = 'inv_purchase_lines';

    protected $fillable = ['purchase_id', 'item_id', 'pieces', 'received', 'unit_cost_minor'];

    protected $attributes = ['received' => 0];

    protected $casts = ['item_id' => 'integer', 'pieces' => 'integer', 'received' => 'integer', 'unit_cost_minor' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    /** Still to come. */
    public function left(): int
    {
        return max(0, $this->pieces - $this->received);
    }
}
