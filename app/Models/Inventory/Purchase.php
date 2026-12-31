<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use App\Models\User;
use App\Services\Inventory\Days;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An order at a supplier. Its pieces join the stock when they are booked in (App\Services\Inventory\Purchases). */
class Purchase extends InventoryModel
{
    public const DRAFT = 'draft';
    /** On its way: ordered, and at least one piece is still to come. */
    public const ORDERED = 'ordered';
    public const DONE = 'done';
    public const CANCELLED = 'cancelled';

    protected $table = 'inv_purchases';

    protected $fillable = ['workspace_id', 'seq', 'supplier_id', 'place_id', 'status', 'currency', 'ordered_on', 'expected_on', 'note', 'created_by', 'closed_at'];

    protected $attributes = ['status' => self::DRAFT, 'currency' => 'INR'];

    protected $casts = ['seq' => 'integer', 'supplier_id' => 'integer', 'place_id' => 'integer', 'ordered_on' => 'immutable_date', 'expected_on' => 'immutable_date', 'closed_at' => 'immutable_datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class, 'purchase_id')->orderBy('id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class, 'place_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** What the supplier and the history call it: PO-0007. */
    public function number(): string
    {
        return 'PO-'.str_pad((string) $this->seq, 4, '0', STR_PAD_LEFT);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::DRAFT, self::ORDERED], true);
    }

    public function isLate(): bool
    {
        return $this->status === self::ORDERED && $this->expected_on !== null && $this->expected_on->format('Y-m-d') < Days::today()->format('Y-m-d');
    }

    /** What it costs, as far as prices were written down. */
    public function totalMinor(): int
    {
        return (int) $this->lines->sum(static fn (PurchaseLine $l): int => $l->pieces * (int) $l->unit_cost_minor);
    }

    /** @return array{0: string, 1: string} badge colour and words */
    public function state(): array
    {
        return match (true) {
            $this->status === self::DRAFT => ['', 'Not ordered yet'],
            $this->status === self::CANCELLED => ['', 'Cancelled'],
            $this->status === self::DONE => $this->lines->contains(static fn (PurchaseLine $l): bool => $l->received < $l->pieces) ? ['', 'Closed, some never came'] : ['ok', 'All arrived'],
            $this->isLate() => ['bad', 'Late'],
            $this->lines->contains(static fn (PurchaseLine $l): bool => $l->received > 0) => ['warn', 'Some arrived'],
            default => ['info', 'On its way'],
        };
    }
}
