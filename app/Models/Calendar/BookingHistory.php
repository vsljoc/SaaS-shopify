<?php

declare(strict_types=1);

namespace App\Models\Calendar;

class BookingHistory extends CalendarModel
{
    public const UPDATED_AT = null;

    protected $table = 'cal_booking_history';

    protected $fillable = ['booking_id', 'action', 'actor', 'details'];

    protected $casts = ['details' => 'array'];

    private const LABELS = [
        'lapsed' => 'Not answered in time', 'reassigned' => 'Given to another host', 'held' => 'Held for payment', 'expired' => 'Not paid in time',
        'no_show' => 'Marked as no-show', 'completed' => 'Marked as completed', 'video_ended' => 'Video meeting ended', 'video_removed' => 'Guest removed from the video meeting',
    ];

    public function label(): string
    {
        return self::LABELS[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }
}
