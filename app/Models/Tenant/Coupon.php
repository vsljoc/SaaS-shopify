<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Support\Clock;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/** A code shoppers enter at the checkout. value: a percentage, or paise; dates count in the store's time zone. */
class Coupon extends Model
{
    public const KINDS = ['percent' => 'Percent off', 'amount' => 'Amount off', 'shipping' => 'Free delivery'];

    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['code', 'kind', 'value', 'max_minor', 'min_order_minor', 'starts_on', 'ends_on', 'max_uses', 'once_each', 'active'];

    protected $casts = ['value' => 'integer', 'max_minor' => 'integer', 'min_order_minor' => 'integer', 'max_uses' => 'integer', 'once_each' => 'boolean', 'active' => 'boolean'];

    public static function plain(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    /** What it gives, in words. */
    public function gives(): string
    {
        return match ($this->kind) {
            'percent' => $this->value.'% off'.($this->max_minor ? ', at most '.Money::format($this->max_minor) : ''),
            'amount' => Money::format($this->value).' off',
            default => 'Free delivery',
        };
    }

    /** Orders that used it and were not cancelled. */
    public function used(?int $customerId = null): int
    {
        return Order::query()->where('coupon_id', $this->id)->where('status', '!=', Order::STATUS_CANCELLED)
            ->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))->count();
    }

    /** Why it can't be used now, or null. */
    public function problem(int $subtotal, ?int $customerId): ?string
    {
        $today = app(Clock::class)->today();

        return match (true) {
            ! $this->active, $this->ends_on !== null && substr((string) $this->ends_on, 0, 10) < $today => 'This code is no longer valid.',
            $this->starts_on !== null && substr((string) $this->starts_on, 0, 10) > $today => 'This code is not valid yet.',
            $subtotal < $this->min_order_minor => 'This code needs an order of '.Money::format($this->min_order_minor).' or more.',
            $this->max_uses !== null && $this->used() >= $this->max_uses => 'This code has been used up.',
            $this->once_each && $customerId !== null && $this->used($customerId) > 0 => 'You have already used this code.',
            default => null,
        };
    }

    /** What comes off the products. */
    public function discount(int $subtotal): int
    {
        $off = match ($this->kind) {
            'percent' => intdiv($subtotal * $this->value, 100),
            'amount' => $this->value,
            default => 0,
        };

        return max(0, min($subtotal, $this->max_minor && $this->kind === 'percent' ? min($off, $this->max_minor) : $off));
    }
}
