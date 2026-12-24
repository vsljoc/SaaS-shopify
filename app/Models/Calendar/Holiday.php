<?php

declare(strict_types=1);

namespace App\Models\Calendar;

class Holiday extends CalendarModel
{
    protected $table = 'cal_holidays';

    protected $fillable = ['workspace_id', 'user_id', 'day', 'name', 'is_enabled'];

    protected $attributes = ['is_enabled' => true];

    /** `day` stays a plain Y-m-d string: a date cast would store a time part that exact-day lookups miss. */
    protected $casts = ['is_enabled' => 'boolean', 'user_id' => 'integer'];
}
