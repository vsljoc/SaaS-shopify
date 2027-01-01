<?php

declare(strict_types=1);

namespace App\Models\Inventory;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the price history. Written by PriceBook, never changed afterwards. */
class PriceChange extends InventoryModel
{
    /** Changed here, by a person or by taking over a channel's price. */
    public const HERE = 'here';
    /** Accepted by a channel. */
    public const SENT = 'sent';
    /** Somebody changed it at the channel. */
    public const THERE = 'there';

    public $timestamps = false;

    protected $table = 'inv_price_changes';

    protected $guarded = [];

    protected $casts = ['item_id' => 'integer', 'channel_id' => 'integer', 'old_minor' => 'integer', 'new_minor' => 'integer', 'happened_at' => 'immutable_datetime'];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function label(): string
    {
        return match ($this->what) {
            self::SENT => 'Sent to '.$this->channel?->name,
            self::THERE => 'Changed at '.$this->channel?->name,
            default => 'Your price here',
        };
    }
}
