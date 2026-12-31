<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An order from any channel: what was sold, for how much and when. Nothing about the buyer. */
class Order extends InventoryModel
{
    /** Not a sale yet (for example unpaid): takes no stock. */
    public const WAITING = 'waiting';
    public const OPEN = 'open';
    public const SHIPPED = 'shipped';
    public const CANCELLED = 'cancelled';
    /** The seller decides whether the pieces go back. */
    public const RETURNED = 'returned';

    public const LABELS = [self::WAITING => 'Not paid yet', self::OPEN => 'New', self::SHIPPED => 'Shipped', self::CANCELLED => 'Cancelled', self::RETURNED => 'Returned'];

    protected $table = 'inv_orders';

    protected $fillable = ['workspace_id', 'channel_id', 'external_id', 'number', 'status', 'currency', 'total_minor', 'counted', 'ordered_at'];

    protected $casts = ['total_minor' => 'integer', 'counted' => 'boolean', 'ordered_at' => 'immutable_datetime'];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class, 'order_id')->orderBy('id');
    }

    /** @return array{0: string, 1: string} */
    public function state(): array
    {
        return [match ($this->status) {
            self::OPEN => 'info', self::SHIPPED => 'ok', self::RETURNED => 'warn', self::CANCELLED => 'bad', default => '',
        }, self::LABELS[$this->status] ?? $this->status];
    }
}
