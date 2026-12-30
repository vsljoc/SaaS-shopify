<?php

declare(strict_types=1);

namespace App\Models\Calendar;

class Contact extends CalendarModel
{
    protected $table = 'cal_contacts';

    protected $fillable = ['workspace_id', 'email', 'name', 'phone', 'notes'];

    public function attendances(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookingAttendee::class);
    }
}
