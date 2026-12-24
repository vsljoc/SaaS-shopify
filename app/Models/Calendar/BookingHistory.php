<?php

declare(strict_types=1);

namespace App\Models\Calendar;

class BookingHistory extends CalendarModel
{
    public const UPDATED_AT = null;

    protected $table = 'cal_booking_history';

    protected $fillable = ['booking_id', 'action', 'actor', 'details'];

    protected $casts = ['details' => 'array'];
}
