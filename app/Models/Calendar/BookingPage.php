<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BookingPage extends CalendarModel
{
    protected $table = 'cal_booking_pages';

    protected $fillable = ['workspace_id', 'slug', 'title', 'description', 'is_active', 'schedule_id', 'accent', 'logo_path', 'chat_deployment_id'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean', 'schedule_id' => 'integer'];

    /** The page's own colour in shades that stay readable, or null for the standard look. */
    public function look(): ?array
    {
        return $this->accent ? \App\Services\Ai\WidgetLook::colours((object) ['theme' => 'teal', 'accent' => $this->accent]) : null;
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? global_asset('storage/'.ltrim($this->logo_path, '/')) : null;
    }

    /** The page's own hours; none = the hours of each meeting type or host. */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /** The meeting type behind the last part of an address of this page, also when that part was changed since. */
    public function typeAt(string $slug): ?EventType
    {
        $moved = $this->getConnection()->table('cal_old_links')->where(['booking_page_id' => $this->getKey(), 'slug' => $slug])->value('event_type_id');

        return EventType::query()->where(['workspace_id' => $this->workspace_id, 'is_active' => true] + ($moved ? ['id' => $moved] : ['slug' => $slug]))->first();
    }

    public function eventTypes(): BelongsToMany
    {
        return $this->belongsToMany(EventType::class, 'cal_booking_page_event_types', 'booking_page_id', 'event_type_id')
            ->withPivot('position')->orderBy('cal_booking_page_event_types.position');
    }
}
