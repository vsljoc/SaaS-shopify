<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use App\Services\Calendar\Payments\Money;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One checkout for one attendee. Paid only when the provider says so (signed webhook or our own API call). */
class BookingPayment extends CalendarModel
{
    public const OPEN = 'open';
    public const PAID = 'paid';
    public const EXPIRED = 'expired';
    public const REFUNDING = 'refunding';
    public const REFUNDED = 'refunded';
    public const REFUND_FAILED = 'refund_failed';

    /** Money that reached the workspace's account (whether or not it went back). */
    public const COLLECTED = [self::PAID, self::REFUNDING, self::REFUNDED, self::REFUND_FAILED];

    public const LABELS = [
        self::OPEN => 'Waiting for payment', self::PAID => 'Paid', self::EXPIRED => 'Not paid',
        self::REFUNDING => 'Refund in progress', self::REFUNDED => 'Refunded', self::REFUND_FAILED => 'Refund failed',
    ];

    protected $table = 'cal_booking_payments';

    protected $fillable = [
        'workspace_id', 'booking_id', 'attendee_id', 'account_id', 'provider', 'checkout_ref', 'checkout_url', 'payment_ref',
        'amount_minor', 'currency', 'status', 'expires_at', 'paid_at', 'refund_ref', 'refunded_at', 'refund_error',
    ];

    protected $hidden = ['checkout_url'];

    protected $casts = [
        'amount_minor' => 'integer', 'booking_id' => 'integer', 'attendee_id' => 'integer',
        'expires_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime', 'refunded_at' => 'immutable_datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function amount(): string
    {
        return Money::format($this->amount_minor, $this->currency);
    }
}
