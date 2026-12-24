<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingAttendee extends CalendarModel
{
    public const CONFIRMED = 'confirmed';
    public const CANCELLED = 'cancelled';

    protected $table = 'cal_booking_attendees';

    protected $fillable = [
        'booking_id', 'contact_id', 'seat', 'name', 'email', 'phone', 'timezone', 'answers', 'status',
        'manage_key', 'idempotency_key', 'join_key',
    ];

    protected $casts = [
        'answers' => 'array', 'seat' => 'integer', 'booking_id' => 'integer', 'seconds_in_meeting' => 'integer',
        'joined_at' => 'immutable_datetime', 'last_joined_at' => 'immutable_datetime', 'left_at' => 'immutable_datetime', 'removed_at' => 'immutable_datetime',
    ];

    /** The manage key is the attendee's only credential; it never appears in lists or JSON. */
    protected $hidden = ['manage_key', 'idempotency_key', 'join_key'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
