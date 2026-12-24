<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BookingPage extends CalendarModel
{
    protected $table = 'cal_booking_pages';

    protected $fillable = ['workspace_id', 'slug', 'title', 'description', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    public function eventTypes(): BelongsToMany
    {
        return $this->belongsToMany(EventType::class, 'cal_booking_page_event_types', 'booking_page_id', 'event_type_id')
            ->withPivot('position')->orderBy('cal_booking_page_event_types.position');
    }
}
