<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Jobs\SendCalendarReminder;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\EventType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Finds reminders that are due and queues each one exactly once. Runs every minute.
 *
 * - A row goes into cal_reminder_log BEFORE the email is queued; its unique rule stops doubles,
 *   even when two runs overlap.
 * - The booking's sequence is part of that rule, so a moved meeting gets its reminders again.
 * - A reminder that was already due when the time was booked (or a guest joined) is skipped:
 *   booking two hours ahead gets the 1-hour reminder, not a "24 hours" one.
 * - After an outage, a reminder more than GRACE minutes late is dropped rather than sent late.
 * - The thank-you goes only when the meeting took place.
 */
final class Reminders
{
    public const GRACE = 30;

    public function sendDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $queued = 0;

        // Before the start: one small window per choice, so meetings a week away never crowd out the ones in an hour.
        foreach (array_keys(EventType::REMINDER_CHOICES) as $minutes) {
            Booking::query()->with(['eventType:id,reminders,follow_up', 'attendees'])
                ->where('status', Booking::CONFIRMED)
                ->where('starts_at', '>', $now->addMinutes(max(0, $minutes - self::GRACE - 1)))
                ->where('starts_at', '>', $now)
                ->where('starts_at', '<=', $now->addMinutes($minutes))
                ->orderBy('starts_at')->limit(1000)->get()
                ->each(function (Booking $b) use ($now, $minutes, &$queued) {
                    if (in_array($minutes, $this->minutesBefore($b), true)) {
                        $queued += $this->queue($b, 'before:'.$minutes, $b->starts_at->subMinutes($minutes), $now);
                    }
                });
        }

        // The thank-you after the end.
        $after = EventType::FOLLOW_UP_MINUTES;
        Booking::query()->with(['eventType:id,reminders,follow_up', 'attendees'])
            ->whereIn('status', [Booking::CONFIRMED, Booking::COMPLETED])
            ->where('ends_at', '<=', $now->subMinutes($after))
            ->where('ends_at', '>', $now->subMinutes($after + self::GRACE))
            ->orderBy('ends_at')->limit(1000)->get()
            ->each(function (Booking $b) use ($now, $after, &$queued) {
                if (! $b->eventType?->follow_up || ! $this->tookPlace($b)) {
                    return;
                }
                $queued += $this->queue($b, 'after:'.$after, $b->ends_at->addMinutes($after), $now, onlyWhoJoined: (bool) $b->room_name);
            });

        return $queued;
    }

    /** @return list<int> */
    private function minutesBefore(Booking $b): array
    {
        $chosen = array_map('intval', (array) ($b->eventType?->reminders ?? []));

        return array_values(array_intersect($chosen, array_keys(EventType::REMINDER_CHOICES)));
    }

    /** A video meeting proves it from attendance; for others, the host has not marked it otherwise. */
    private function tookPlace(Booking $b): bool
    {
        return $b->room_name ? $b->status === Booking::COMPLETED : true;
    }

    private function queue(Booking $b, string $kind, CarbonImmutable $dueAt, CarbonImmutable $now, bool $onlyWhoJoined = false): int
    {
        if ($dueAt->greaterThan($now) || $dueAt->lessThan($now->subMinutes(self::GRACE))) {
            return 0;
        }
        $queued = 0;
        foreach ($b->attendees as $a) {
            /** @var BookingAttendee $a */
            if ($a->status !== BookingAttendee::CONFIRMED || $a->removed_at || ($onlyWhoJoined && ! $a->joined_at)) {
                continue;
            }
            // Already due when this time was set, or when this guest joined: skip it.
            $setAt = $b->times_set_at ?? $b->created_at;
            $since = $a->created_at && $a->created_at->greaterThan($setAt) ? $a->created_at : $setAt;
            if ($since && $dueAt->lessThanOrEqualTo($since)) {
                continue;
            }
            $fresh = DB::connection(config('tenancy.database.central_connection'))->table('cal_reminder_log')->insertOrIgnore([
                'booking_id' => $b->id, 'attendee_id' => $a->id, 'kind' => $kind, 'sequence' => (int) $b->sequence, 'created_at' => $now,
            ]);
            if ($fresh === 1) {
                SendCalendarReminder::dispatch($b->id, $a->id, $kind, (int) $b->sequence);
                $queued++;
            }
        }

        return $queued;
    }
}
