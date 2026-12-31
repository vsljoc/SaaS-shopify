<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something for sale on a channel. Linked to a product, it follows the product's stock. */
class Listing extends InventoryModel
{
    protected $table = 'inv_listings';

    protected $fillable = ['workspace_id', 'channel_id', 'item_id', 'external_id', 'sku', 'title', 'quantity', 'shown', 'fulfilled_by_channel', 'meta', 'last_sync_id',
        'sent_at', 'error', 'failures', 'retry_at', 'gone_at'];

    protected $attributes = ['sku' => '', 'title' => '', 'fulfilled_by_channel' => false, 'last_sync_id' => 0, 'failures' => 0];

    protected $casts = ['item_id' => 'integer', 'channel_id' => 'integer', 'quantity' => 'integer', 'shown' => 'integer', 'fulfilled_by_channel' => 'boolean', 'meta' => 'array',
        'last_sync_id' => 'integer', 'failures' => 'integer', 'sent_at' => 'immutable_datetime', 'retry_at' => 'immutable_datetime', 'gone_at' => 'immutable_datetime'];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    /** What it shows there as far as we know, also while a number is waiting to be sent. */
    public function lastShown(): int
    {
        return max(0, (int) ($this->quantity ?? $this->shown));
    }

    /** Still for sale there. */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('inv_listings.gone_at');
    }

    /** Linked, ours to set, and showing another number than the product has to offer. */
    public function scopeOutOfStep(Builder $query): void
    {
        $query->whereNull('inv_listings.gone_at')->where('inv_listings.fulfilled_by_channel', false)
            ->join('inv_items', 'inv_items.id', '=', 'inv_listings.item_id')
            ->where(fn ($q) => $q->whereNull('inv_listings.quantity')->orWhereRaw('inv_listings.quantity <> '.Item::AVAILABLE_SQL))
            ->select('inv_listings.*')->selectRaw(Item::AVAILABLE_SQL.' as target');
    }
}
