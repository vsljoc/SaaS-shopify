<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Builder;

/** A warehouse, a shop, a shelf at home. The main one has every piece that is not said to be somewhere else. */
class Place extends InventoryModel
{
    protected $table = 'inv_places';

    protected $fillable = ['workspace_id', 'name', 'note', 'is_main', 'removed_at'];

    protected $attributes = ['is_main' => false];

    protected $casts = ['is_main' => 'boolean', 'removed_at' => 'immutable_datetime'];

    public function scopeLive(Builder $query): void
    {
        $query->whereNull('inv_places.removed_at');
    }

    /** The main one first. */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderByRaw('case when is_main then 0 else 1 end')->orderBy('name')->orderBy('id');
    }
}
