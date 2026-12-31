<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One line of the stock history. Written by StockBook, never changed afterwards. */
class Movement extends InventoryModel
{
    public const OPENING = 'opening';
    public const SALE = 'sale';
    public const CANCELLED = 'cancelled';
    public const RETURNED = 'returned';
    public const RECEIVED = 'received';
    public const DAMAGED = 'damaged';
    public const COUNT = 'count';
    public const STORE_EDIT = 'store_edit';

    public const LABELS = [
        self::OPENING => 'Starting stock', self::SALE => 'Sold', self::CANCELLED => 'Order cancelled', self::RETURNED => 'Returned and put back',
        self::RECEIVED => 'New stock', self::DAMAGED => 'Damaged or lost', self::COUNT => 'Counted', self::STORE_EDIT => 'Changed in the store',
    ];

    /** What a person can enter: reason => does it add (+1) or take away (-1). COUNT sets the number itself. */
    public const BY_HAND = [self::RECEIVED => 1, self::RETURNED => 1, self::DAMAGED => -1];

    public $timestamps = false;

    protected $table = 'inv_movements';

    protected $guarded = [];

    protected $casts = ['quantity' => 'integer', 'balance' => 'integer', 'unit_price_minor' => 'integer', 'unit_cost_minor' => 'integer',
        'happened_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('The stock history is only added to.'));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function label(): string
    {
        return self::LABELS[$this->kind] ?? $this->kind;
    }
}
