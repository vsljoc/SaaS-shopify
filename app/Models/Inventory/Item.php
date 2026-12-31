<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One product (or one size or colour of it) with the stock the seller really has. */
class Item extends InventoryModel
{
    /** Pieces channels may sell. The same rule as available(), for queries (works on PostgreSQL and SQLite). */
    public const AVAILABLE_SQL = '(case when inv_items.archived_at is null and inv_items.on_hand > inv_items.buffer then inv_items.on_hand - inv_items.buffer else 0 end)';

    protected $table = 'inv_items';

    // on_hand is only changed by StockBook, together with a movement.
    protected $fillable = ['workspace_id', 'sku', 'name', 'buffer', 'low_at', 'lead_days', 'cost_minor', 'price_minor', 'currency', 'archived_at'];

    protected $attributes = ['on_hand' => 0, 'buffer' => 0, 'low_at' => 5, 'currency' => 'INR'];

    protected $casts = ['on_hand' => 'integer', 'buffer' => 'integer', 'low_at' => 'integer', 'lead_days' => 'integer', 'cost_minor' => 'integer', 'price_minor' => 'integer', 'archived_at' => 'immutable_datetime'];

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class, 'item_id');
    }

    public function available(): int
    {
        return $this->archived_at ? 0 : max(0, $this->on_hand - $this->buffer);
    }

    /** @return array{0: string, 1: string} badge colour and words */
    public function level(): array
    {
        return match (true) {
            $this->archived_at !== null => ['', 'Archived'],
            $this->on_hand < 0 => ['bad', 'Oversold by '.abs($this->on_hand)],
            $this->available() === 0 => ['bad', 'Sold out'],
            $this->available() <= $this->low_at => ['warn', 'Running low'],
            default => ['ok', 'In stock'],
        };
    }

    public function scopeSearch(Builder $query, string $text): void
    {
        foreach (array_slice(preg_split('/\s+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $word) {
            $like = '%'.addcslashes($word, '\\%_').'%';
            $query->whereRaw("(lower(inv_items.name) like ? escape '\\' or lower(inv_items.sku) like ? escape '\\')", [$like, $like]);
        }
    }
}
