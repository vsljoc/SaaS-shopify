<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Jobs\SendCalendarBookingNotice;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\Holiday;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

class BookingServiceTest extends CalendarTestCase
{
    private BookingService $bookings;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->bookings = app(BookingService::class);
    }

    private function book($type, string $start = self::TUESDAY_0900_IST, ?array $person = null, ?string $key = null, int $minutes = 60): BookingAttendee
    {
        return $this->bookings->book($type, null, self::ts($start), $minutes, $person ?? $this->person(), $key ?? (string) Str::uuid());
    }

    public function test_a_booking_is_saved_with_a_snapshot_of_the_event_type_and_emails_queued(): void
    {
        $attendee = $this->book($this->eventType());
        $booking = $attendee->booking;
        $this->assertSame(Booking::CONFIRMED, $booking->status);
        $this->assertSame($this->owner->id, $booking->host_id);
        $this->assertSame('2027-01-05T03:30:00Z', $booking->starts_at->toIso8601ZuluString());
        $this->assertSame('2027-01-05T04:30:00Z', $booking->ends_at->toIso8601ZuluString());
        $this->assertSame('Intro call', $booking->title);
        $this->assertSame('ravi@example.test', $attendee->email);
        $this->assertSame(48, strlen($attendee->manage_key));
        $this->assertDatabaseHas('cal_contacts', ['workspace_id' => $this->workspace->id, 'email' => 'ravi@example.test']);
        Queue::assertPushed(SendCalendarBookingNotice::class, fn ($job) => $job->recipient === 'attendee' && $job->kind === 'created');
        Queue::assertPushed(SendCalendarBookingNotice::class, fn ($job) => $job->recipient === 'host');
    }

    public function test_the_same_time_cannot_be_booked_twice(): void
    {
        $type = $this->eventType();
        $this->book($type);
        try {
            $this->book($type, person: $this->person('john@example.test', 'John'));
            $this->fail('The second booking should be refused.');
        } catch (CalendarException $e) {
            $this->assertSame(409, $e->status);
            $this->assertStringContainsString('Someone just took this time', $e->getMessage());
        }
        $this->assertSame(1, Booking::count());
    }

    public function test_a_double_click_returns_the_first_booking_instead_of_a_second(): void
    {
        $type = $this->eventType();
        $key = (string) Str::uuid();
        $first = $this->book($type, key: $key);
        $again = $this->book($type, key: $key);
        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, Booking::count());
        $this->expectException(CalendarException::class);
        $this->book($type, person: $this->person('other@example.test'), key: $key);
    }

    public function test_a_host_is_never_double_booked_across_workspaces(): void
    {
        $this->book($this->eventType());
        $other = $this->workspaceFor($this->owner, 'Second business', 5);
        $this->scheduleFor($this->owner, $other);
        $this->expectException(CalendarException::class);
        $this->book($this->eventType([], null, $other));
    }

    public function test_times_outside_working_hours_or_on_a_holiday_are_refused(): void
    {
        $type = $this->eventType();
        Holiday::create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'day' => '2027-01-05', 'name' => 'Festival']);
        $this->expectException(CalendarException::class);
        $this->book($type);
    }

    public function test_a_start_time_the_page_never_offered_is_refused_even_when_the_host_is_free(): void
    {
        $this->expectException(CalendarException::class);
        $this->book($this->eventType(), '2027-01-05T03:47:00Z');
    }

    public function test_a_length_that_is_not_offered_is_refused(): void
    {
        $this->expectException(CalendarException::class);
        $this->book($this->eventType(), minutes: 45);
    }

    public function test_approval_flow_holds_the_time_then_confirms(): void
    {
        $type = $this->eventType(['requires_approval' => true]);
        $booking = $this->book($type)->booking;
        $this->assertSame(Booking::PENDING, $booking->status);
        // A pending request already holds the time.
        try {
            $this->book($type, person: $this->person('john@example.test'));
            $this->fail('A pending request must hold the time.');
        } catch (CalendarException) {
        }
        $this->bookings->approve($booking, $this->owner);
        $this->assertSame(Booking::CONFIRMED, $booking->fresh()->status);
        $this->assertSame(1, $booking->fresh()->sequence);
        $this->expectException(CalendarException::class);
        $this->bookings->approve($booking->fresh(), $this->owner);
    }

    public function test_declining_frees_the_time(): void
    {
        $type = $this->eventType(['requires_approval' => true]);
        $booking = $this->book($type)->booking;
        $this->bookings->decline($booking, $this->owner, 'Fully booked that day.');
        $this->assertSame(Booking::CANCELLED, $booking->fresh()->status);
        $this->assertSame('Fully booked that day.', $booking->fresh()->cancel_reason);
        $this->assertSame(Booking::PENDING, $this->book($type, person: $this->person('john@example.test'))->booking->status);
    }

    public function test_group_sessions_fill_seats_exactly_and_refuse_the_same_person_twice(): void
    {
        $webinar = $this->eventType(['kind' => 'group', 'seats' => 3, 'title' => 'Product webinar']);
        $seats = [];
        foreach (['a', 'b', 'c'] as $who) {
            $seats[] = $this->book($webinar, person: $this->person($who.'@example.test', strtoupper($who)))->seat;
        }
        $this->assertSame([1, 2, 3], $seats);
        $this->assertSame(1, Booking::count());
        $this->assertSame(3, BookingAttendee::where('status', 'confirmed')->count());
        try {
            $this->book($webinar, person: $this->person('d@example.test'));
            $this->fail('A full session must refuse a fourth person.');
        } catch (CalendarException $e) {
            $this->assertSame(409, $e->status);
        }
        // One leaves: the seat opens, the session stays.
        $b = BookingAttendee::where('email', 'b@example.test')->first();
        $this->bookings->cancelByAttendee($b, null);
        $this->assertSame(Booking::CONFIRMED, Booking::first()->status);
        $this->assertSame(2, $this->book($webinar, person: $this->person('d@example.test'))->seat);
        try {
            $this->book($webinar, person: $this->person('a@example.test'));
            $this->fail('The same person cannot hold two seats.');
        } catch (CalendarException $e) {
            $this->assertStringContainsString('already booked', $e->getMessage());
        }
    }

    public function test_the_last_person_leaving_cancels_the_session(): void
    {
        $webinar = $this->eventType(['kind' => 'group', 'seats' => 5]);
        $only = $this->book($webinar);
        $this->bookings->cancelByAttendee($only, 'Cannot make it');
        $this->assertSame(Booking::CANCELLED, Booking::first()->status);
        $this->assertSame('attendee', Booking::first()->cancelled_by);
    }

    public function test_reschedule_keeps_the_booking_and_link_and_respects_the_move_limit(): void
    {
        $type = $this->eventType(['max_reschedules' => 1]);
        $attendee = $this->book($type);
        $moved = $this->bookings->reschedule($attendee->booking, self::ts('2027-01-05T05:30:00Z'), $attendee);
        $this->assertSame($attendee->booking_id, $moved->id);
        $this->assertSame('2027-01-05T05:30:00Z', $moved->starts_at->toIso8601ZuluString());
        $this->assertSame(1, $moved->reschedule_count);
        $this->assertSame(1, $moved->sequence);
        $this->assertSame($attendee->manage_key, BookingAttendee::find($attendee->id)->manage_key);
        // The old time is free again.
        $this->assertSame(Booking::CONFIRMED, $this->book($type, person: $this->person('john@example.test'))->booking->status);
        $this->expectExceptionMessage('moved as many times as allowed');
        $this->bookings->reschedule($moved->fresh(), self::ts('2027-01-05T07:30:00Z'), $attendee);
    }

    public function test_a_meeting_can_move_onto_a_time_that_overlaps_its_own_old_slot(): void
    {
        $type = $this->eventType(['durations' => [60], 'slot_interval' => 30]);
        $attendee = $this->book($type);
        $moved = $this->bookings->reschedule($attendee->booking, self::ts('2027-01-05T04:00:00Z'), $attendee);
        $this->assertSame('2027-01-05T04:00:00Z', $moved->starts_at->toIso8601ZuluString());
    }

    public function test_reschedule_onto_a_taken_time_is_refused(): void
    {
        $type = $this->eventType();
        $first = $this->book($type);
        $this->book($type, '2027-01-05T05:30:00Z', $this->person('john@example.test'));
        $this->expectException(CalendarException::class);
        $this->bookings->reschedule($first->booking, self::ts('2027-01-05T05:30:00Z'), $first);
    }

    public function test_round_robin_spreads_across_free_hosts_and_skips_busy_ones(): void
    {
        $ravi = $this->user('Ravi Host', 'ravi.host@example.test');
        $this->scheduleFor($ravi, $this->workspace);
        $team = $this->eventType(['kind' => 'round_robin'], [$this->owner, $ravi]);
        $hosts = [];
        foreach (['a', 'b'] as $who) {
            $hosts[] = $this->book($team, person: $this->person($who.'@example.test'))->booking->host_id;
        }
        sort($hosts);
        $this->assertSame([$this->owner->id, $ravi->id], $hosts, 'Two bookings at one time must go to two different hosts.');
        $this->expectException(CalendarException::class);
        $this->book($team, person: $this->person('c@example.test'));
    }

    public function test_cancelled_meetings_cannot_be_changed_and_past_ones_cannot_be_cancelled(): void
    {
        $attendee = $this->book($this->eventType());
        $this->bookings->cancelByHost($attendee->booking, $this->owner, null);
        try {
            $this->bookings->cancelByHost($attendee->booking->fresh(), $this->owner, null);
            $this->fail('A cancelled meeting is final.');
        } catch (CalendarException $e) {
            $this->assertSame(409, $e->status);
        }
        $later = $this->book($this->eventType(), person: $this->person('john@example.test'));
        $this->travelTo(now()->addDays(3));
        $this->expectExceptionMessage('already ended');
        $this->bookings->cancelByAttendee($later, null);
    }

    public function test_outcomes_can_be_recorded_only_once_the_meeting_has_started(): void
    {
        $booking = $this->book($this->eventType())->booking;
        try {
            $this->bookings->markOutcome($booking, $this->owner, Booking::COMPLETED);
            $this->fail('A future meeting cannot be completed.');
        } catch (CalendarException) {
        }
        $this->travelTo(now()->addDays(2));
        $this->bookings->markOutcome($booking, $this->owner, Booking::NO_SHOW);
        $this->assertSame(Booking::NO_SHOW, $booking->fresh()->status);
        $this->assertSame(['booked', 'no_show'], $booking->history()->pluck('action')->all());
    }
}
