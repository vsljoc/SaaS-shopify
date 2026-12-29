<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends CalendarModel
{
    public const AWAITING_PAYMENT = 'awaiting_payment';
    public const PENDING = 'pending';
    public const CONFIRMED = 'confirmed';
    public const CANCELLED = 'cancelled';
    public const COMPLETED = 'completed';
    public const NO_SHOW = 'no_show';
    public const EXPIRED = 'expired';

    /** Statuses that hold the host's time. A time held for payment counts until the hold runs out. */
    public const BLOCKING = [self::AWAITING_PAYMENT, self::PENDING, self::CONFIRMED];

    public const LABELS = [
        self::AWAITING_PAYMENT => 'Awaiting payment',
        self::EXPIRED => 'Not paid in time',
        self::PENDING => 'Awaiting approval',
        self::CONFIRMED => 'Confirmed',
        self::CANCELLED => 'Cancelled',
        self::COMPLETED => 'Completed',
        self::NO_SHOW => 'No-show',
    ];

    protected $table = 'cal_bookings';

    protected $fillable = [
        'uid', 'workspace_id', 'event_type_id', 'booking_page_id', 'host_id', 'starts_at', 'ends_at', 'status',
        'times_set_at', 'sequence', 'reschedule_count', 'title', 'location', 'location_details', 'buffer_before', 'buffer_after',
        'source', 'cancelled_by', 'cancel_reason', 'room_name', 'host_join_key', 'host_joined_at', 'room_closed_at',
    ];

    /** The host key opens the meeting as host; it never appears in lists or JSON. */
    protected $hidden = ['host_join_key'];

    /** In memory as well as in the database: the notice job compares sequence numbers exactly. */
    protected $attributes = ['sequence' => 0, 'reschedule_count' => 0, 'source' => 'booking_page'];

    protected $casts = [
        'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'times_set_at' => 'immutable_datetime', 'sequence' => 'integer',
        'reschedule_count' => 'integer', 'buffer_before' => 'integer', 'buffer_after' => 'integer',
        'host_id' => 'integer', 'event_type_id' => 'integer',
        'host_joined_at' => 'immutable_datetime', 'room_closed_at' => 'immutable_datetime',
    ];

    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class);
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(BookingPage::class, 'booking_page_id');
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(BookingAttendee::class)->orderBy('seat');
    }

    public function activeAttendees(): HasMany
    {
        return $this->attendees()->where('status', BookingAttendee::CONFIRMED);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->orderBy('id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(BookingHistory::class)->orderBy('id');
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::BLOCKING, true);
    }

    public function isUpcoming(): bool
    {
        return $this->isLive() && $this->ends_at->isFuture();
    }

    public function minutes(): int
    {
        return (int) (($this->ends_at->getTimestamp() - $this->starts_at->getTimestamp()) / 60);
    }
}
