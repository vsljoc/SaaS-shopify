<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Holiday;
use App\Models\Calendar\Schedule;
use App\Models\User;
use App\Services\Calendar\Video\VideoMeetings;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Owner-side changes: meeting types, working hours, holidays and booking pages. */
final class CalendarSetup
{
    public function __construct(private readonly CalendarAccess $access, private readonly VideoMeetings $video) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** "30, 60" → [30, 60]: whole minutes between 5 and 720, at most six, first is the default. */
    public static function durations(string $value): array
    {
        $list = array_values(array_unique(array_map('intval', array_filter(array_map('trim', explode(',', $value)), 'strlen'))));
        if (! $list || count($list) > 6 || array_filter($list, fn ($m) => $m < 5 || $m > 720)) {
            throw ValidationException::withMessages(['durations' => 'List one to six lengths in minutes, each between 5 and 720, such as "30, 60".']);
        }

        return $list;
    }

    /** @return list<int> */
    private static function reminders(array $minutes): array
    {
        $valid = array_intersect(array_map('intval', $minutes), array_keys(EventType::REMINDER_CHOICES));
        rsort($valid);

        return array_values(array_unique($valid));
    }

    public function saveEventType(User $user, object $workspace, array $data, ?EventType $type = null): EventType
    {
        return $this->db()->transaction(function () use ($user, $workspace, $data, $type) {
            // Serialises plan-limit checks for this workspace.
            $this->db()->table('workspaces')->where('id', $workspace->id)->lockForUpdate()->first();
            $hosts = array_values(array_unique(array_map('intval', $data['hosts'] ?? [])));
            foreach ($hosts as $id) {
                if (! $this->access->isMember($workspace, $id)) {
                    throw ValidationException::withMessages(['hosts' => 'Hosts must be people of your account.']);
                }
            }
            if ($data['kind'] !== EventType::KIND_ROUND_ROBIN && count($hosts) !== 1) {
                throw ValidationException::withMessages(['hosts' => 'Choose exactly one host. Use round robin to share meetings across a team.']);
            }
            if ($data['kind'] === EventType::KIND_ROUND_ROBIN && count($hosts) < 1) {
                throw ValidationException::withMessages(['hosts' => 'Choose at least one host.']);
            }
            $scheduleId = isset($data['schedule_id']) ? (int) $data['schedule_id'] : null;
            if ($scheduleId && ! Schedule::query()->where(['id' => $scheduleId, 'workspace_id' => $workspace->id])->exists()) {
                throw ValidationException::withMessages(['schedule_id' => 'Choose your own working hours.']);
            }
            // Keeping an existing video type is fine; choosing video needs the server and the plan.
            if ($data['location'] === EventType::LOCATION_VIDEO && $type?->location !== EventType::LOCATION_VIDEO && ! $this->video->availableFor($workspace->id)) {
                throw ValidationException::withMessages(['location' => 'Built-in video is not part of your plan. Ask the platform administrator to enable "Built-in video meetings".']);
            }
            if ($data['location'] === EventType::LOCATION_MEET && ($type?->location !== EventType::LOCATION_MEET || (bool) ($data['is_active'] ?? false))) {
                $meet = app(Video\GoogleMeet::class);
                if ($type?->location !== EventType::LOCATION_MEET && ! $meet->on()) {
                    throw ValidationException::withMessages(['location' => 'Google Meet is not available right now.']);
                }
                if ($names = $meet->missing($workspace->id, $hosts)) {
                    throw ValidationException::withMessages(['location' => in_array((int) $user->id, $hosts, true) && count($names) === 1 && $names[0] === $user->name
                        ? 'Connect your Google account first, under Business hours. Then every booking gets its own Meet link.'
                        : 'Still to connect a Google account, under Business hours: '.implode(', ', $names).'.']);
                }
            }
            [$priceMinor, $currency] = $this->price($workspace, $data, $type);
            $active = (bool) ($data['is_active'] ?? false);
            if ($active && (! $type || ! $type->is_active)) {
                $count = EventType::query()->whereIn('workspace_id', app(\App\Services\Billing\PlanLimits::class)->group($workspace->id))->where('is_active', true)->count();
                $limit = $this->access->eventTypeLimit($workspace);
                if ($limit === 0) {
                    throw ValidationException::withMessages(['title' => 'Bookable meeting types are not included in your current plan. Ask the platform administrator to enable them.']);
                }
                if ($count >= $limit) {
                    throw ValidationException::withMessages(['title' => 'Your plan allows '.$limit.' active meeting '.Str::plural('type', $limit).'. Archive one or upgrade the plan.']);
                }
            }
            $values = [
                'title' => $data['title'], 'description' => $data['description'] ?? null, 'kind' => $data['kind'],
                'durations' => self::durations((string) $data['durations']), 'slot_interval' => $data['slot_interval'] ?? null,
                'schedule_id' => $scheduleId, 'location' => $data['location'], 'location_details' => in_array($data['location'], EventType::OWN_LINKS, true) ? null : ($data['location_details'] ?? null),
                'min_notice_minutes' => (int) $data['min_notice_minutes'], 'max_advance_days' => (int) $data['max_advance_days'],
                'buffer_before' => (int) $data['buffer_before'], 'buffer_after' => (int) $data['buffer_after'],
                'max_per_day' => $data['max_per_day'] ?? null, 'max_per_week' => $data['max_per_week'] ?? null,
                'seats' => $data['kind'] === EventType::KIND_GROUP ? (int) $data['seats'] : 1,
                'max_reschedules' => (int) $data['max_reschedules'], 'requires_approval' => (bool) ($data['requires_approval'] ?? false),
                'is_hidden' => (bool) ($data['is_hidden'] ?? false), 'is_active' => $active,
                // Longest first, no repeats. Not sent = keep what the type had (a new type starts with the defaults).
                'reminders' => array_key_exists('reminders', $data) || array_key_exists('follow_up', $data)
                    ? self::reminders((array) ($data['reminders'] ?? [])) : ($type?->reminders ?? [1440, 60]),
                'follow_up' => (bool) ($data['follow_up'] ?? ($type?->follow_up ?? true)),
                'slug' => $this->slug($workspace, $data['slug'] ?? null, $data['title'], $type, (bool) ($data['is_hidden'] ?? false)),
                'price_minor' => $priceMinor, 'currency' => $currency,
                'refund_on_cancel' => (bool) ($data['refund_on_cancel'] ?? ($type?->refund_on_cancel ?? true)),
                // Not sent = keep the questions the type had.
                'questions' => array_key_exists('questions', $data) ? Questions::fromForm((array) $data['questions']) : ($type?->questions ?? []),
            ];
            if ($type) {
                $type->update($values);
            } else {
                $type = EventType::create($values + ['workspace_id' => $workspace->id, 'created_by' => $user->id]);
            }
            $weights = $data['weights'] ?? [];
            $type->hosts()->sync(collect($hosts)->mapWithKeys(fn ($id) => [$id => [
                'weight' => max(1, min(10, (int) ($weights[$id] ?? 1))), 'is_active' => true,
            ]])->all());

            return $type;
        });
    }

    /**
     * Removes a meeting type for good when nobody ever booked it. Otherwise it is put away: gone from every list
     * and page, its link name free again, and its past meetings stay complete.
     */
    public function deleteEventType(EventType $type): void
    {
        $this->db()->transaction(function () use ($type) {
            $type = EventType::query()->lockForUpdate()->findOrFail($type->id);
            $live = $type->bookings()->whereIn('status', Booking::BLOCKING)->where('ends_at', '>=', now())->count();
            if ($live) {
                throw ValidationException::withMessages(['type' => 'People still have '.$live.' upcoming '.Str::plural('meeting', $live).' of this type. Cancel '.($live === 1 ? 'it' : 'them').' first, or switch "Taking bookings" off and delete the type later.']);
            }
            $this->db()->table('ai_deployments')->where('booking_event_type_id', $type->id)->update(['booking_event_type_id' => null]);
            if (! $type->bookings()->exists()) {
                $type->delete();

                return;
            }
            $this->db()->table('cal_booking_page_event_types')->where('event_type_id', $type->id)->delete();
            $type->update(['is_active' => false, 'archived_at' => now(), 'slug' => Str::limit($type->slug, 40, '').'-old-'.$type->id]);
        });
    }

    /** A typed link name must be free; one made from the title gets a number when needed. A private one gets an ending nobody can guess. */
    private function slug(object $workspace, ?string $wanted, string $title, ?EventType $type, bool $private = false): string
    {
        $taken = fn (string $slug) => EventType::query()->where(['workspace_id' => $workspace->id, 'slug' => $slug])
            ->when($type, fn ($q) => $q->whereKeyNot($type->id))->exists();
        if ($wanted) {
            if ($taken($wanted)) {
                throw ValidationException::withMessages(['slug' => 'Another meeting type already uses this link name.']);
            }

            return $wanted;
        }
        // Made private with the link name cleared: the old, guessable link must stop working.
        if ($type && (! $private || $type->is_hidden)) {
            return $type->slug;
        }
        $base = trim(Str::limit(Str::slug($title) ?: 'meeting', $private ? 40 : 50, ''), '-').($private ? '-'.Str::lower(Str::random(12)) : '');
        $slug = $base;
        for ($n = 2; $taken($slug); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    /** The person's own working hours in this workspace. */
    public function scheduleFor(User $user, object $workspace): Schedule
    {
        return Schedule::query()->firstOrNew(
            ['workspace_id' => $workspace->id, 'user_id' => $user->id, 'is_default' => true],
            ['name' => 'Working hours', 'timezone' => 'Asia/Kolkata', 'weekly' => Schedule::defaultWeekly(), 'overrides' => []],
        );
    }

    /** The price in minor units, or null for free. Not sent = keep the current price. */
    private function price(object $workspace, array $data, ?EventType $type): array
    {
        if (! array_key_exists('price', $data)) {
            return [$type?->price_minor, $type?->currency];
        }
        try {
            $minor = \App\Services\Calendar\Payments\Money::toMinor($data['price']);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['price' => $e->getMessage()]);
        }
        if ($minor === null) {
            return [null, null];
        }
        if ($minor < \App\Services\Calendar\Payments\Money::MIN_MINOR || $minor > \App\Services\Calendar\Payments\Money::MAX_MINOR) {
            throw ValidationException::withMessages(['price' => 'Set a price of at least 1.00, or leave it empty for a free meeting.']);
        }
        if ($data['kind'] === EventType::KIND_GROUP) {
            throw ValidationException::withMessages(['price' => 'Group sessions cannot take payments yet. Leave the price empty.']);
        }
        $currency = $data['currency'] ?? 'INR';
        // A new price needs a payment account; an unchanged one may stay while payments are off.
        if (($type?->price_minor !== $minor || $type?->currency !== $currency) && ! app(\App\Services\Calendar\Payments\PaidBookings::class)->ready($workspace->id)) {
            throw ValidationException::withMessages(['price' => 'Connect a payment account and switch payments on before setting a price.']);
        }

        return [$minor, $currency];
    }

    /**
     * Saves one set of hours: the given one, or the person's default.
     *
     * @param array<string, array{open?:mixed, ranges?:array}> $days
     */
    public function saveSchedule(User $user, object $workspace, string $timezone, array $days, ?Schedule $schedule = null): Schedule
    {
        if (! Clock::isValidZone($timezone)) {
            throw ValidationException::withMessages(['timezone' => 'Choose a time zone from the list.']);
        }
        $weekly = [];
        foreach (Schedule::DAYS as $day) {
            if (empty($days[$day]['open'])) {
                continue;
            }
            $weekly[$day] = Schedules::ranges((array) ($days[$day]['ranges'] ?? []), $day);
        }
        $schedule ??= $this->scheduleFor($user, $workspace);
        $schedule->fill(['timezone' => $timezone, 'weekly' => $weekly])->save();

        return $schedule;
    }

    /** Adds a day off; returns how many live meetings already fall on it, so the owner can act on them. */
    public function addHoliday(User $user, object $workspace, string $day, string $name): int
    {
        Holiday::query()->updateOrCreate(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'day' => $day], ['name' => $name, 'is_enabled' => true]);
        $tz = $this->scheduleFor($user, $workspace)->timezone;
        $from = Clock::zonedToUtc($day, '00:00', $tz);
        $to = Clock::zonedToUtc($day, '24:00', $tz);

        return Booking::query()->where('host_id', $user->id)->whereIn('status', Booking::BLOCKING)
            ->where('starts_at', '<', gmdate('Y-m-d H:i:s', $to))->where('ends_at', '>', gmdate('Y-m-d H:i:s', $from))->count();
    }

    public function removeHoliday(User $user, object $workspace, int $id): void
    {
        Holiday::query()->where(['id' => $id, 'workspace_id' => $workspace->id, 'user_id' => $user->id])->delete();
    }

    public function savePage(object $workspace, array $data, ?BookingPage $page = null): BookingPage
    {
        $slug = $data['slug'];
        if (BookingPage::query()->where('slug', $slug)->when($page, fn ($q) => $q->whereKeyNot($page->id))->exists()) {
            throw ValidationException::withMessages(['slug' => 'This page address is taken. Try another.']);
        }
        $ids = array_values(array_unique(array_map('intval', $data['event_types'] ?? [])));
        if (EventType::query()->where('workspace_id', $workspace->id)->whereNull('archived_at')->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['event_types' => 'Choose your own meeting types.']);
        }
        // Not sent = keep the page's hours.
        $hours = array_key_exists('schedule_id', $data) ? ['schedule_id' => $data['schedule_id'] ? (int) $data['schedule_id'] : null] : [];
        if (! empty($hours['schedule_id']) && ! Schedule::query()->where(['id' => $hours['schedule_id'], 'workspace_id' => $workspace->id])->exists()) {
            throw ValidationException::withMessages(['schedule_id' => 'Choose your own hours.']);
        }

        $chat = array_key_exists('chat_deployment_id', $data) ? ['chat_deployment_id' => $data['chat_deployment_id'] ?: null] : [];
        if (! empty($chat['chat_deployment_id']) && ! $this->db()->table('ai_deployments')->where(['id' => $chat['chat_deployment_id'], 'workspace_id' => $workspace->id])->exists()) {
            throw ValidationException::withMessages(['chat_deployment_id' => 'Choose one of your chatbots.']);
        }

        return $this->db()->transaction(function () use ($workspace, $data, $page, $slug, $ids, $hours, $chat) {
            $values = $hours + $chat + ['slug' => $slug, 'title' => $data['title'], 'description' => $data['description'] ?? null, 'is_active' => (bool) ($data['is_active'] ?? false)]
                + array_intersect_key($data, ['accent' => 1, 'logo_path' => 1]);
            if ($page) {
                $page->update($values);
            } else {
                $page = BookingPage::create($values + ['workspace_id' => $workspace->id]);
            }
            $page->eventTypes()->sync(collect($ids)->values()->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());

            return $page;
        });
    }

    /**
     * Removes a booking page. Meetings booked through it stay, with their links; sites stop showing it, and a
     * chatbot that opened it loses its booking button.
     */
    public function deletePage(BookingPage $page): void
    {
        $this->db()->transaction(function () use ($page) {
            $this->db()->table('ai_deployments')->where('booking_page_id', $page->id)->update(['booking_page_id' => null, 'booking_event_type_id' => null]);
            $page->delete();
        });
    }
}
