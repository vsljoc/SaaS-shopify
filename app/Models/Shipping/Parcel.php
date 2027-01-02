<?php

declare(strict_types=1);

namespace App\Models\Shipping;

use App\Models\Tenant;
use App\Platform\CourierCatalog;
use App\Shipping\ParcelStates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One parcel of one order, booked (or being booked) with a seller's own courier account. */
class Parcel extends ShippingModel
{
    public const FEE_NONE = 'none';
    public const FEE_PAID = 'paid';
    public const FEE_BACK = 'back';

    public const HELD = 'held';

    public const CASH_DUE = 'due';

    protected $table = 'ship_parcels';

    protected $fillable = ['uid', 'tenant_id', 'account_id', 'courier', 'order_id', 'order_number', 'order_placed_at', 'live', 'reference', 'state', 'courier_status', 'awb', 'refs', 'carrier', 'option',
        'tracking_url', 'label_url', 'value_minor', 'cod_minor', 'grams', 'length_cm', 'width_cm', 'height_cm', 'city', 'pincode', 'payer_id', 'fee_minor', 'fee_state', 'last_error', 'tries',
        'busy_until', 'next_at', 'asked_at', 'failures', 'expected_on', 'booked_at', 'closed_at', 'created_by',
        'cost_minor', 'agreed_minor', 'hold_minor', 'hold_state', 'fixed_minor', 'cash_state', 'cash_paid_at'];

    protected $attributes = ['state' => ParcelStates::QUEUED, 'live' => true, 'fee_state' => self::FEE_NONE, 'fee_minor' => 0, 'cod_minor' => 0, 'tries' => 0, 'failures' => 0, 'hold_minor' => 0, 'hold_state' => 'none', 'fixed_minor' => 0, 'cash_state' => 'none'];

    /** What the courier charges the platform is not for sellers. */
    protected $hidden = ['cost_minor'];

    protected $casts = ['refs' => 'array', 'live' => 'boolean', 'order_id' => 'integer', 'account_id' => 'integer', 'payer_id' => 'integer', 'value_minor' => 'integer', 'cod_minor' => 'integer', 'grams' => 'integer',
        'length_cm' => 'integer', 'width_cm' => 'integer', 'height_cm' => 'integer', 'fee_minor' => 'integer', 'tries' => 'integer', 'failures' => 'integer', 'order_placed_at' => 'datetime', 'busy_until' => 'datetime',
        'next_at' => 'datetime', 'asked_at' => 'datetime', 'expected_on' => 'date', 'booked_at' => 'datetime', 'closed_at' => 'datetime',
        'cost_minor' => 'integer', 'agreed_minor' => 'integer', 'hold_minor' => 'integer', 'fixed_minor' => 'integer', 'cash_paid_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'uid';
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CourierAccount::class, 'account_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ParcelEvent::class, 'parcel_id');
    }

    public function scopeLive(Builder $q): void
    {
        $q->where('live', true);
    }

    public function ref(string $name): string
    {
        return (string) ($this->refs[$name] ?? '');
    }

    /** Written down at once: it is what we search with when the next answer never arrives. */
    public function remember(array $refs): void
    {
        $this->fill(['refs' => $refs + ($this->refs ?? [])]);
        $this->exists && $this->save();
    }

    public function courierLabel(): string
    {
        $courier = CourierCatalog::find($this->courier)['label'] ?? $this->courier;

        return $this->carrier && ! str_contains(mb_strtolower($this->carrier), mb_strtolower($courier)) ? $this->carrier.' through '.$courier : ($this->carrier ?: $courier);
    }

    /** Sent with the platform's own courier account. */
    public function isOurs(): bool
    {
        return $this->courier === CourierCatalog::OURS;
    }

    public function isClosed(): bool
    {
        return in_array($this->state, ParcelStates::CLOSED, true);
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->state, ParcelStates::BEFORE_PICKUP, true);
    }

    /** With the courier, so there is something to ask. */
    public function canBeRefreshed(): bool
    {
        return $this->awb !== null && $this->booked_at !== null && ! $this->isClosed();
    }

    /** @return array{0: string, 1: string} badge colour and words */
    public function badge(): array
    {
        return [ParcelStates::colour($this->state), ParcelStates::label($this->state)];
    }
}
