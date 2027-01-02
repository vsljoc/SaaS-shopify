<?php

declare(strict_types=1);

namespace App\Models\Calendar;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventType extends CalendarModel
{
    public const KIND_ONE_ON_ONE = 'one_on_one';
    public const KIND_ROUND_ROBIN = 'round_robin';
    public const KIND_GROUP = 'group';

    public const KINDS = [
        self::KIND_ONE_ON_ONE => 'One-on-one meeting',
        self::KIND_ROUND_ROBIN => 'Round robin (shared by a team)',
        self::KIND_GROUP => 'Group session or webinar',
    ];

    public const LOCATION_VIDEO = 'built_in_video';

    public const LOCATION_MEET = 'google_meet';

    /** Their link is made for every booking, so nobody types one. */
    public const OWN_LINKS = [self::LOCATION_VIDEO, self::LOCATION_MEET];

    public const LOCATIONS = [
        self::LOCATION_VIDEO => 'Video meeting here (no app needed)',
        self::LOCATION_MEET => 'Google Meet',
        'custom_url' => 'Online meeting link',
        'phone' => 'Phone call',
        'in_person' => 'In person',
    ];

    protected $table = 'cal_event_types';

    protected $fillable = [
        'workspace_id', 'slug', 'title', 'description', 'color', 'kind', 'durations', 'slot_interval', 'schedule_id',
        'location', 'location_details', 'min_notice_minutes', 'max_advance_days', 'buffer_before', 'buffer_after',
        'max_per_day', 'max_per_week', 'seats', 'max_reschedules', 'requires_approval', 'questions',
        'is_active', 'is_hidden', 'created_by', 'reminders', 'follow_up', 'price_minor', 'currency', 'refund_on_cancel', 'archived_at',
    ];

    /** Reminder emails a host can choose, in minutes before the start. */
    public const REMINDER_CHOICES = [10080 => '1 week before', 2880 => '2 days before', 1440 => '24 hours before', 180 => '3 hours before', 60 => '1 hour before', 30 => '30 minutes before', 15 => '15 minutes before'];

    /** The thank-you email goes this long after the end. */
    public const FOLLOW_UP_MINUTES = 60;

    protected $attributes = [
        'questions' => '[]', 'min_notice_minutes' => 240, 'max_advance_days' => 60, 'buffer_before' => 0, 'buffer_after' => 0,
        'seats' => 1, 'max_reschedules' => 3, 'requires_approval' => false, 'is_active' => true, 'is_hidden' => false,
        'reminders' => '[1440,60]', 'follow_up' => true,
    ];

    protected $casts = [
        'durations' => 'array', 'questions' => 'array', 'reminders' => 'array', 'follow_up' => 'boolean', 'requires_approval' => 'boolean',
        'is_active' => 'boolean', 'is_hidden' => 'boolean', 'slot_interval' => 'integer',
        'min_notice_minutes' => 'integer', 'max_advance_days' => 'integer', 'buffer_before' => 'integer',
        'buffer_after' => 'integer', 'max_per_day' => 'integer', 'max_per_week' => 'integer',
        'seats' => 'integer', 'max_reschedules' => 'integer', 'schedule_id' => 'integer',
        'price_minor' => 'integer', 'refund_on_cancel' => 'boolean', 'archived_at' => 'immutable_datetime',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function hosts(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'cal_event_type_hosts', 'event_type_id', 'user_id')
            ->withPivot(['weight', 'is_active']);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function isGroup(): bool
    {
        return $this->kind === self::KIND_GROUP;
    }

    /** Group sessions are free: paid seats are not supported yet. */
    public function isPaid(): bool
    {
        return $this->price_minor !== null && $this->price_minor > 0 && $this->currency !== null && ! $this->isGroup();
    }

    public function priceLabel(): ?string
    {
        return $this->isPaid() ? \App\Services\Calendar\Payments\Money::format($this->price_minor, $this->currency) : null;
    }

    public function defaultDuration(): int
    {
        return (int) $this->durations[0];
    }

    /**
     * The plain shape the slot finder works with. The host's own bookings skip the notice time and the daily and
     * weekly limits: those protect the host from visitors, not from themselves.
     */
    public function rules(bool $byHost = false): array
    {
        return ($byHost ? ['minNoticeMinutes' => 0, 'maxPerDay' => null, 'maxPerWeek' => null] : []) + [
            'id' => $this->id,
            'kind' => $this->kind,
            'durations' => array_map('intval', $this->durations),
            'slotInterval' => $this->slot_interval,
            'minNoticeMinutes' => $this->min_notice_minutes,
            'maxAdvanceDays' => $this->max_advance_days,
            'bufferBefore' => $this->buffer_before,
            'bufferAfter' => $this->buffer_after,
            'maxPerDay' => $this->max_per_day,
            'maxPerWeek' => $this->max_per_week,
            'seats' => $this->seats,
        ];
    }
}
