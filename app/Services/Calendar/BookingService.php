<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Jobs\CloseVideoRoom;
use App\Jobs\SendCalendarBookingNotice;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingHistory;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\Contact;
use App\Models\Calendar\EventType;
use App\Models\User;
use App\Services\Calendar\Video\LiveKit;
use App\Services\Calendar\Video\VideoMeetings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates and changes bookings safely. Every write locks the host, reads fresh data, checks again with the
 * same rules the slot list used, then saves. The database exclusion rule is the last line of defence.
 * Emails are queued after commit, never sent inside a transaction.
 */
final class BookingService
{
    public function __construct(private readonly SlotFinder $finder, private readonly Availability $availability) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** Serialises every booking change for one host until the transaction ends. */
    private function lockHost(int $hostId): void
    {
        if ($this->db()->getDriverName() === 'pgsql') {
            $this->db()->select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['cal-host:'.$hostId]);
        } else {
            $this->db()->table('users')->where('id', $hostId)->lockForUpdate()->first();
        }
    }

    /** For payment confirmations: take the same host lock as every other change to this booking. */
    public function lockHostFor(Booking $booking): void
    {
        if ($booking->host_id) {
            $this->lockHost($booking->host_id);
        }
    }

    private static function at(int $ts): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestampUTC($ts);
    }

    /**
     * Book a time for a visitor. Returns the attendee row (its manage key is the visitor's link).
     * With $byUser the workspace books for someone: no notice time, approval or payment, and it counts as manual.
     *
     * @param  array{name:string, email:string, phone?:?string, timezone:string, answers?:array}  $person
     */
    public function book(EventType $type, ?BookingPage $page, int $start, int $minutes, array $person, string $idempotencyKey, ?User $byUser = null): BookingAttendee
    {
        if (! $type->is_active) {
            throw new CalendarException('This meeting type is not taking bookings right now.');
        }
        if (! in_array($minutes, array_map('intval', $type->durations), true)) {
            throw new CalendarException('Choose one of the offered meeting lengths.');
        }
        // A priced type never books for free: without a working payment account it takes no bookings.
        if ($type->isPaid() && ! $byUser && ! app(Payments\PaidBookings::class)->ready($type->workspace_id)) {
            throw new CalendarException('This meeting type is not taking bookings right now.', 409);
        }
        $email = mb_strtolower(trim($person['email']));
        if ($existing = $this->replay($idempotencyKey, $type, $email)) {
            return $existing;
        }
        $end = $start + $minutes * Clock::MINUTE;
        // Someone already in a (possibly full) session should hear that, not that the time is gone.
        if ($type->isGroup() && BookingAttendee::query()->where(['email' => $email, 'status' => BookingAttendee::CONFIRMED])
            ->whereHas('booking', fn ($q) => $q->where('event_type_id', $type->id)->whereIn('status', Booking::BLOCKING)
                ->where('starts_at', self::at($start))->where('ends_at', self::at($end)))->exists()) {
            throw new CalendarException('You have already booked this session.', 409);
        }
        $hosts = $this->availability->hostsOf($type, null, $page)['hosts'];
        $rules = $type->rules($byUser !== null);
        // A first, unlocked look only decides who to try first; the real check happens under the lock.
        $view = $this->availability->load($type->workspace_id, $hosts, $start, $end);
        $free = $this->offered($rules, $view, $start, $minutes);
        $order = $this->tryOrder($type, $free);

        try {
            return $this->db()->transaction(function () use ($type, $page, $start, $end, $person, $email, $idempotencyKey, $hosts, $rules, $order, $byUser) {
                foreach ($order as $hostId) {
                    $this->lockHost($hostId);
                    // A double click waits on the same lock, then finds the first click's booking.
                    if ($existing = $this->replay($idempotencyKey, $type, $email)) {
                        return $existing;
                    }
                    $host = collect($hosts)->firstWhere('id', $hostId);
                    $fresh = $this->availability->load($type->workspace_id, [$host], $start, $end)[0];
                    if (! $this->finder->isHostFree($fresh, $rules, $start, $end)) {
                        continue;
                    }

                    return $this->place($type, $page, $hostId, $start, $end, $person, $email, $idempotencyKey, $byUser);
                }
                throw CalendarException::slotTaken();
            }, 3);
        } catch (QueryException $e) {
            $state = (string) ($e->errorInfo[0] ?? $e->getCode());
            if ($state === '23505' || $state === '23000') {
                if ($existing = $this->replay($idempotencyKey, $type, $email)) {
                    return $existing;
                }
                if (str_contains($e->getMessage(), 'cal_one_booking_per_person')) {
                    throw new CalendarException('You have already booked this session.', 409);
                }
            }
            if ($state === '23P01' || $state === '23505' || $state === '23000') {
                throw CalendarException::slotTaken();
            }
            throw $e;
        }
    }

    /**
     * The hosts free at a start the page actually offers. A free host alone is not enough: a crafted request
     * must not book 09:47 when meetings start on the hour.
     */
    private function offered(array $rules, array $view, int $start, int $minutes): array
    {
        try {
            $slot = $this->finder->listSlots($rules, $view, $start, $start + 1, null, $minutes)[0] ?? null;
        } catch (\InvalidArgumentException) {
            throw new CalendarException('This meeting length is no longer offered. Please cancel and book a new time.');
        }
        if (! $slot || $slot['start'] !== $start) {
            throw CalendarException::slotTaken();
        }

        return array_values(array_filter($view, fn ($h) => in_array($h['id'], $slot['hostIds'], true)));
    }

    /** The booking a repeated request already made, or null. */
    private function replay(string $key, EventType $type, string $email): ?BookingAttendee
    {
        $attendee = BookingAttendee::query()->with('booking')->where('idempotency_key', $key)->first();
        if (! $attendee) {
            return null;
        }
        if ($attendee->booking->event_type_id !== $type->id || $attendee->email !== $email) {
            throw new CalendarException('This booking request was already used. Reload the page and try again.', 409);
        }

        return $attendee;
    }

    /** Hosts in the order to try: the one host, or a weighted random order for round robin. */
    private function tryOrder(EventType $type, array $free): array
    {
        if ($type->kind !== EventType::KIND_ROUND_ROBIN) {
            return [$free[0]['id']];
        }
        $order = [];
        while ($free) {
            $id = SlotFinder::pickWeighted($free);
            $order[] = $id;
            $free = array_values(array_filter($free, fn ($h) => $h['id'] !== $id));
        }

        return $order;
    }

    private function place(EventType $type, ?BookingPage $page, int $hostId, int $start, int $end, array $person, string $email, string $key, ?User $byUser = null): BookingAttendee
    {
        $booking = null;
        $seat = 1;
        if ($type->isGroup()) {
            $booking = Booking::query()->where(['event_type_id' => $type->id, 'host_id' => $hostId])
                ->where('starts_at', self::at($start))->where('ends_at', self::at($end))
                ->whereIn('status', Booking::BLOCKING)->lockForUpdate()->first();
            if ($booking) {
                $active = $booking->attendees()->where('status', BookingAttendee::CONFIRMED);
                if ((clone $active)->where('email', $email)->exists()) {
                    throw new CalendarException('You have already booked this session.', 409);
                }
                $taken = (clone $active)->pluck('seat')->all();
                $seat = collect(range(1, $type->seats))->first(fn ($n) => ! in_array($n, $taken, true));
                if ($seat === null) {
                    throw CalendarException::slotTaken();
                }
            }
        }
        $booking ??= Booking::create([
            'uid' => (string) Str::uuid(), 'workspace_id' => $type->workspace_id, 'event_type_id' => $type->id,
            'booking_page_id' => $page?->id, 'host_id' => $hostId, 'starts_at' => self::at($start), 'ends_at' => self::at($end), 'times_set_at' => now(),
            'status' => match (true) {
                $byUser !== null => Booking::CONFIRMED,
                $type->isPaid() => Booking::AWAITING_PAYMENT,
                $type->requires_approval => Booking::PENDING,
                default => Booking::CONFIRMED,
            },
            'source' => $byUser ? 'manual' : 'booking_page',
            'title' => $type->title, 'location' => $type->location, 'location_details' => $type->location === EventType::LOCATION_MEET ? null : $type->location_details,
            'buffer_before' => $type->buffer_before, 'buffer_after' => $type->buffer_after,
        ] + ($type->location === EventType::LOCATION_VIDEO ? [
            // Random room and host key: never guessable from booking numbers.
            'room_name' => app(LiveKit::class)->newRoomName(), 'host_join_key' => VideoMeetings::newKey(),
        ] : []));
        $this->db()->table('cal_contacts')->insertOrIgnore([
            'workspace_id' => $type->workspace_id, 'email' => $email, 'name' => $person['name'],
            'phone' => $person['phone'] ?? null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $attendee = $booking->attendees()->create([
            'contact_id' => Contact::query()->where(['workspace_id' => $type->workspace_id, 'email' => $email])->value('id'),
            'seat' => $seat, 'name' => $person['name'], 'email' => $email, 'phone' => $person['phone'] ?? null,
            'timezone' => $person['timezone'], 'answers' => $person['answers'] ?? [], 'status' => BookingAttendee::CONFIRMED,
            'manage_key' => bin2hex(random_bytes(24)), 'idempotency_key' => $key,
            'join_key' => $booking->room_name ? VideoMeetings::newKey() : null,
        ]);
        if ($booking->status === Booking::AWAITING_PAYMENT) {
            // Nobody is told and nothing is sent until the payment is confirmed.
            $this->record($booking, 'held', 'attendee:'.$attendee->id, ['until_minutes' => Payments\PaidBookings::HOLD_MINUTES]);
        } else {
            $this->record($booking, 'booked', $byUser ? 'user:'.$byUser->id : 'attendee:'.$attendee->id, ['seat' => $seat]);
            $this->notify($booking, 'created', $attendee);
        }

        return $attendee->setRelation('booking', $booking);
    }

    /** A visitor cancels from their link. In a group session only their seat is freed. */
    public function cancelByAttendee(BookingAttendee $attendee, ?string $reason): void
    {
        $this->db()->transaction(function () use ($attendee, $reason) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($attendee->booking_id);
            $attendee = BookingAttendee::query()->lockForUpdate()->findOrFail($attendee->id);
            if ($attendee->status === BookingAttendee::CANCELLED) {
                return;
            }
            $this->assertChangeable($booking);
            $held = $booking->status === Booking::AWAITING_PAYMENT;
            $attendee->update(['status' => BookingAttendee::CANCELLED]);
            $others = $booking->attendees()->where('status', BookingAttendee::CONFIRMED)->exists();
            if (! $others) {
                $booking->update(['status' => Booking::CANCELLED, 'cancelled_by' => 'attendee', 'cancel_reason' => $reason, 'sequence' => $booking->sequence + 1]);
            }
            $this->record($booking, 'cancelled', 'attendee:'.$attendee->id, array_filter(['reason' => $reason, 'seat_only' => $others]));
            app(Payments\PaidBookings::class)->onCancel($booking, $attendee->id, (bool) $booking->eventType?->refund_on_cancel);
            $this->closeVideo($booking, $others ? $attendee->id : null);
            if (! $held) {
                $this->notify($booking, 'cancelled', $attendee);
            }
        });
    }

    public function cancelByHost(Booking $booking, User $actor, ?string $reason): void
    {
        $this->db()->transaction(function () use ($booking, $actor, $reason) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->assertChangeable($booking);
            $held = $booking->status === Booking::AWAITING_PAYMENT;
            $booking->update(['status' => Booking::CANCELLED, 'cancelled_by' => 'host', 'cancel_reason' => $reason, 'sequence' => $booking->sequence + 1]);
            $this->record($booking, 'cancelled', 'user:'.$actor->id, array_filter(['reason' => $reason]));
            app(Payments\PaidBookings::class)->onCancel($booking, null, true);
            $this->closeVideo($booking);
            if (! $held) {
                $this->notify($booking, 'cancelled');
            }
        });
    }

    public function approve(Booking $booking, User $actor): void
    {
        $this->decide($booking, $actor, Booking::CONFIRMED, 'approved', null);
    }

    public function decline(Booking $booking, User $actor, ?string $reason): void
    {
        $this->decide($booking, $actor, Booking::CANCELLED, 'declined', $reason);
    }

    private function decide(Booking $booking, User $actor, string $status, string $action, ?string $reason): void
    {
        $this->db()->transaction(function () use ($booking, $actor, $status, $action, $reason) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($booking->status !== Booking::PENDING) {
                throw new CalendarException('Only meetings waiting for approval can be approved or declined.');
            }
            if ($status === Booking::CONFIRMED && $booking->starts_at->isPast()) {
                throw new CalendarException('This time has already passed. Decline the request, or ask the guest to pick a new time.', 409);
            }
            $booking->update(['status' => $status, 'sequence' => $booking->sequence + 1]
                + ($status === Booking::CANCELLED ? ['cancelled_by' => 'host', 'cancel_reason' => $reason] : []));
            $this->record($booking, $action, 'user:'.$actor->id, array_filter(['reason' => $reason]));
            if ($status === Booking::CANCELLED) {
                app(Payments\PaidBookings::class)->onCancel($booking, null, true);
                $this->closeVideo($booking);
            }
            $this->notify($booking, $action);
        });
    }

    /**
     * Nobody answered a request before its time came: it ends, the money goes back, and the guest hears it.
     * Requests from long ago end quietly; an email about them would only confuse.
     */
    public function lapse(Booking $booking): bool
    {
        return $this->db()->transaction(function () use ($booking) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($booking->status !== Booking::PENDING || $booking->starts_at->isFuture()) {
                return false;
            }
            $reason = 'The request was not answered before the meeting time.';
            $booking->update(['status' => Booking::CANCELLED, 'cancelled_by' => 'system', 'cancel_reason' => $reason, 'sequence' => $booking->sequence + 1]);
            $this->record($booking, 'lapsed', 'system', ['reason' => $reason]);
            app(Payments\PaidBookings::class)->onCancel($booking, null, true);
            $this->closeVideo($booking);
            if ($booking->starts_at->isAfter(now()->subDay())) {
                $this->notify($booking, 'declined');
            }

            return true;
        });
    }

    /** A day after a meeting nobody marked: it took place. Video meetings are settled from attendance instead. */
    public function completeUnmarked(Booking $booking): bool
    {
        return $this->db()->transaction(function () use ($booking) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($booking->status !== Booking::CONFIRMED || $booking->room_name || $booking->ends_at->isFuture()) {
                return false;
            }
            $booking->update(['status' => Booking::COMPLETED]);
            $this->record($booking, Booking::COMPLETED, 'system');

            return true;
        });
    }

    /**
     * Give a meeting to someone else in the team at the same time. The new host may have other working hours,
     * but not another meeting, a busy calendar or a day off. The old host's meeting link stops working.
     */
    public function reassign(Booking $booking, User $to, User $actor): void
    {
        $type = $booking->eventType;
        if ($type->isGroup()) {
            throw new CalendarException('A group session keeps its host. Change the host in the meeting type for new sessions.');
        }
        try {
            $this->db()->transaction(function () use ($booking, $type, $to, $actor) {
                foreach (collect([(int) $booking->host_id, (int) $to->id])->filter()->unique()->sort() as $id) {
                    $this->lockHost($id);
                }
                $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                if (! in_array($booking->status, [Booking::PENDING, Booking::CONFIRMED], true) || $booking->starts_at->isPast()) {
                    throw new CalendarException('Only a meeting that has not started can be given to someone else.', 409);
                }
                if ((int) $booking->host_id === (int) $to->id) {
                    throw new CalendarException($to->name.' already hosts this meeting.');
                }
                $start = $booking->starts_at->getTimestamp();
                $end = $booking->ends_at->getTimestamp();
                $always = new \App\Models\Calendar\Schedule(['timezone' => 'UTC', 'overrides' => [],
                    'weekly' => array_fill_keys(\App\Models\Calendar\Schedule::DAYS, [['start' => '00:00', 'end' => '24:00']])]);
                $view = $this->availability->load($type->workspace_id, [['id' => (int) $to->id, 'weight' => 1, 'schedule' => $always]], $start, $end, $booking->id)[0];
                if (! $this->finder->isHostFree($view, ['maxAdvanceDays' => 3650] + $type->rules(true), $start, $end)) {
                    throw new CalendarException($to->name.' has another meeting or a day off at this time.', 409);
                }
                $meet = $booking->location === EventType::LOCATION_MEET;
                if ($meet && ! app(Video\GoogleMeet::class)->connected($booking->workspace_id, (int) $to->id)) {
                    throw new CalendarException($to->name.' has to connect a Google account first, because this meeting is on Google Meet.', 409);
                }
                $from = (int) $booking->host_id;
                // The Meet link belongs to the old host's Google account; the new host gets a new one.
                $booking->update(($meet ? ['location_details' => null] : []) + ['host_id' => $to->id, 'sequence' => $booking->sequence + 1] + ($booking->room_name ? ['host_join_key' => VideoMeetings::newKey(), 'host_joined_at' => null] : []));
                $this->record($booking, 'reassigned', 'user:'.$actor->id, ['from_host' => $from, 'to_host' => (int) $to->id]);
                $this->notify($booking, 'reassigned');
                if ($from) {
                    SendCalendarBookingNotice::dispatch($booking->id, 'unassigned', 'host', null, $booking->sequence, $from)->afterCommit();
                }
            }, 3);
        } catch (QueryException $e) {
            if ((string) ($e->errorInfo[0] ?? '') === '23P01') {
                throw new CalendarException($to->name.' has another meeting at this time.', 409);
            }
            throw $e;
        }
    }

    /**
     * Move a one-on-one or round robin meeting, keeping its host and links. Visitors are limited by the event
     * type's move allowance; hosts are not, but their moves count toward it.
     */
    public function reschedule(Booking $booking, int $start, ?BookingAttendee $byAttendee = null, ?User $byUser = null): Booking
    {
        $type = $booking->eventType;
        if ($type->isGroup()) {
            throw new CalendarException('Group sessions cannot be moved. Cancel your seat and book another session.');
        }
        if ($booking->status === Booking::AWAITING_PAYMENT) {
            throw new CalendarException('Pay for this meeting first, or cancel it and pick another time.', 409);
        }
        if ($byAttendee && $booking->reschedule_count >= $type->max_reschedules) {
            throw new CalendarException('This meeting has been moved as many times as allowed. Please contact the host.');
        }
        $end = $start + $booking->minutes() * Clock::MINUTE;
        $host = $this->availability->hostsOf($type, $booking->host_id, $booking->page)['hosts'][0] ?? null;
        if (! $host) {
            throw new CalendarException('This meeting can no longer be moved. Please cancel it and book a new time.');
        }

        try {
            return $this->db()->transaction(function () use ($booking, $type, $start, $end, $host, $byAttendee, $byUser) {
                $this->lockHost($host['id']);
                $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
                $this->assertChangeable($booking);
                $fresh = $this->availability->load($type->workspace_id, [$host], $start, $end, $booking->id);
                // It keeps its own length, even when the type no longer offers it.
                $this->offered(['durations' => [$booking->minutes()]] + $type->rules($byUser !== null), $fresh, $start, $booking->minutes());
                $from = $booking->starts_at->toIso8601ZuluString();
                $booking->update(['starts_at' => self::at($start), 'ends_at' => self::at($end), 'times_set_at' => now(), 'sequence' => $booking->sequence + 1, 'reschedule_count' => $booking->reschedule_count + 1]);
                $this->record($booking, 'rescheduled', $byAttendee ? 'attendee:'.$byAttendee->id : 'user:'.$byUser?->id, ['from' => $from, 'to' => Clock::iso($start)]);
                $this->notify($booking, 'rescheduled');

                return $booking;
            }, 3);
        } catch (QueryException $e) {
            if ((string) ($e->errorInfo[0] ?? '') === '23P01') {
                throw CalendarException::slotTaken();
            }
            throw $e;
        }
    }

    /**
     * The provider confirmed the money (called by PaidBookings inside its transaction, host and booking locked).
     * Now the meeting is booked: emails, calendar sync and the booking.created and booking.paid webhooks.
     */
    public function markPaid(Booking $booking, BookingAttendee $attendee, array $details): void
    {
        $type = $booking->eventType;
        $booking->update(['status' => $type?->requires_approval ? Booking::PENDING : Booking::CONFIRMED, 'sequence' => $booking->sequence + 1]);
        $this->record($booking, 'paid', 'attendee:'.$attendee->id, $details);
        app(Webhooks::class)->record($booking, 'booked');
        $this->notify($booking, 'created', $attendee);
    }

    /** Not paid in time: the time is free again. */
    public function expireHold(Booking $booking): void
    {
        $booking->update(['status' => Booking::EXPIRED]);
        $this->record($booking, 'expired', 'payments');
        $this->closeVideo($booking);
    }

    /** After the meeting: completed or no-show. Either can be put right later, also when it was set automatically. */
    public function markOutcome(Booking $booking, User $actor, string $status): void
    {
        $this->db()->transaction(function () use ($booking, $actor, $status) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if (! in_array($booking->status, [Booking::CONFIRMED, Booking::COMPLETED, Booking::NO_SHOW], true) || $booking->starts_at->isFuture()) {
                throw new CalendarException('Only confirmed meetings that have started can be marked as completed or no-show.');
            }
            if ($booking->status === $status) {
                return;
            }
            $booking->update(['status' => $status]);
            $this->record($booking, $status, 'user:'.$actor->id);
        });
    }

    private function assertChangeable(Booking $booking): void
    {
        if (! $booking->isLive()) {
            throw new CalendarException('This meeting is no longer active.', 409);
        }
        if ($booking->ends_at->isPast()) {
            throw new CalendarException('This meeting has already ended.', 409);
        }
    }

    /** After commit: close the room, or with an attendee, take just that person out (one seat cancelled). */
    private function closeVideo(Booking $booking, ?int $onlyAttendeeId = null): void
    {
        if ($booking->room_name) {
            CloseVideoRoom::dispatch($booking->id, $onlyAttendeeId)->afterCommit();
        }
    }

    private function record(Booking $booking, string $action, string $actor, array $details = []): void
    {
        BookingHistory::create(['booking_id' => $booking->id, 'action' => $action, 'actor' => $actor, 'details' => $details ?: null]);
        // Same transaction: a webhook goes out only for a change that was really saved.
        app(Webhooks::class)->record($booking, $action, $details);
    }

    /** The host's own notification, in the time zone of their calendar. */
    private function push(Booking $booking, string $kind, ?BookingAttendee $who): void
    {
        $title = match ($kind) {
            'created' => $booking->status === Booking::CONFIRMED ? 'New booking' : 'Booking request: say yes or no',
            'cancelled' => $who !== null && $booking->status !== 'cancelled' ? 'A guest cancelled' : 'Booking cancelled',
            'rescheduled' => 'Booking moved',
            'reassigned' => 'A booking is yours now',
            default => null,
        };
        // What the host did is no news to them; a booking always is.
        if ($title === null || ($kind !== 'created' && (int) auth('web')->id() === (int) $booking->host_id)) {
            return;
        }
        $zone = rescue(fn () => \App\Models\Calendar\Schedule::query()->where(['workspace_id' => $booking->workspace_id, 'user_id' => $booking->host_id, 'is_default' => true])->value('timezone'), null, false) ?? 'UTC';
        \App\Services\Push\Alerts::people([(int) $booking->host_id], 'bookings', $title, $booking->title.', '.$booking->starts_at->copy()->setTimezone($zone)->format('D j M, H:i').($who !== null ? ', '.$who->name : ''),
            \App\Services\Push\Alerts::path('calendar.bookings.show', $booking->id), 'booking-'.$booking->id);
    }

    /**
     * Queue emails for after commit. A visitor's own change only emails that visitor; a meeting-wide
     * change emails every attendee separately, so nobody sees another attendee's address.
     */
    private function notify(Booking $booking, string $kind, ?BookingAttendee $only = null): void
    {
        // Keep the host's own Google or Outlook calendar in step (after commit, so it never shows a time that was rolled back).
        if (app(\App\Services\Calendar\Sync\CalendarSync::class)->hasLinks($booking)) {
            \App\Jobs\SyncBookingToCalendars::dispatch($booking->id)->afterCommit();
        }
        $attendees = $only ? [$only] : $booking->attendees()->where('status', BookingAttendee::CONFIRMED)->get()->all();
        foreach ($attendees as $a) {
            SendCalendarBookingNotice::dispatch($booking->id, $kind, 'attendee', $a->id, $booking->sequence)->afterCommit();
        }
        $this->push($booking, $kind, $only);
        if (in_array($kind, ['created', 'cancelled', 'rescheduled', 'reassigned'], true)) {
            SendCalendarBookingNotice::dispatch($booking->id, $kind, 'host', $only?->id, $booking->sequence)->afterCommit();
        }
    }
}
