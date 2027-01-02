<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One product (or one size or colour of it) with the stock the seller really has. A bundle has none of its own
 * (on_hand stays 0): it can be sold as often as its parts allow.
 */
class Item extends InventoryModel
{
    /** Pieces channels may sell. The same rule as available(), for queries (works on PostgreSQL and SQLite). */
    public const AVAILABLE_SQL = '(case when inv_items.archived_at is not null then 0 when inv_items.is_bundle then coalesce((select min(case when part.archived_at is null and part.on_hand > part.buffer '
        .'then (part.on_hand - part.buffer) / needs.pieces else 0 end) from inv_item_parts needs join inv_items part on part.id = needs.item_id where needs.bundle_id = inv_items.id), 0) '
        .'when inv_items.on_hand > inv_items.buffer then inv_items.on_hand - inv_items.buffer else 0 end)';

    /** The same as costMinor(), for queries. */
    public const COST_SQL = '(case when inv_items.is_bundle then (select case when count(*) > 0 and count(*) = count(case when part.currency = inv_items.currency then part.cost_minor end) then sum(part.cost_minor * needs.pieces) end '
        .'from inv_item_parts needs join inv_items part on part.id = needs.item_id where needs.bundle_id = inv_items.id) else inv_items.cost_minor end)';

    protected $table = 'inv_items';

    // on_hand is only changed by StockBook, together with a movement.
    protected $fillable = ['workspace_id', 'sku', 'name', 'buffer', 'low_at', 'lead_days', 'cost_minor', 'price_minor', 'currency', 'archived_at', 'is_bundle'];

    protected $attributes = ['on_hand' => 0, 'buffer' => 0, 'low_at' => 5, 'currency' => 'INR', 'is_bundle' => false];

    protected $casts = ['on_hand' => 'integer', 'buffer' => 'integer', 'low_at' => 'integer', 'lead_days' => 'integer', 'cost_minor' => 'integer', 'price_minor' => 'integer', 'archived_at' => 'immutable_datetime', 'is_bundle' => 'boolean'];

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class, 'item_id');
    }

    /** What a bundle is made of; pivot->pieces says how many of each. */
    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'inv_item_parts', 'bundle_id', 'item_id')->withPivot('pieces')->orderBy('inv_items.name')->orderBy('inv_items.id');
    }

    /** The bundles this product is part of. */
    public function bundles(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'inv_item_parts', 'item_id', 'bundle_id')->withPivot('pieces')->orderBy('inv_items.name')->orderBy('inv_items.id');
    }

    public function available(): int
    {
        if ($this->archived_at) {
            return 0;
        }

        return $this->is_bundle ? (int) $this->parts->map(static fn (self $part): int => intdiv($part->available(), max(1, (int) $part->pivot->pieces)))->min() : max(0, $this->on_hand - $this->buffer);
    }

    /** What the parts of a bundle cost together, or the cost of the product; null while one of them is not known. */
    public function costMinor(): ?int
    {
        if (! $this->is_bundle) {
            return $this->cost_minor;
        }
        $known = $this->parts->every(fn (self $part): bool => $part->cost_minor !== null && $part->currency === $this->currency);

        return $known && $this->parts->isNotEmpty() ? (int) $this->parts->sum(static fn (self $part): int => $part->cost_minor * (int) $part->pivot->pieces) : null;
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
            $like = Like::has($word);
            $query->whereRaw("(lower(inv_items.name) like ? escape '!' or lower(inv_items.sku) like ? escape '!')", [$like, $like]);
        }
    }
}
