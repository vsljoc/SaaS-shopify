<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Schedule extends CalendarModel
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected $table = 'cal_schedules';

    protected $fillable = ['workspace_id', 'user_id', 'name', 'timezone', 'weekly', 'overrides', 'is_default'];

    protected $attributes = ['weekly' => '{}', 'overrides' => '{}', 'is_default' => false];

    protected $casts = ['weekly' => 'array', 'overrides' => 'array', 'is_default' => 'boolean', 'user_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Mon–Fri 09:00–17:00, the usual starting point. */
    public static function defaultWeekly(): array
    {
        $hours = [['start' => '09:00', 'end' => '17:00']];

        return ['mon' => $hours, 'tue' => $hours, 'wed' => $hours, 'thu' => $hours, 'fri' => $hours];
    }
}
