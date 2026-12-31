<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Who the seller buys from. */
class Supplier extends InventoryModel
{
    protected $table = 'inv_suppliers';

    protected $fillable = ['workspace_id', 'name', 'email', 'phone', 'note', 'archived_at'];

    protected $casts = ['archived_at' => 'immutable_datetime'];

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'supplier_id');
    }
}
