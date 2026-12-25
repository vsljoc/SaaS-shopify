<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Mail\CalendarBookingMail;
use App\Mail\CalendarReminderMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\EventType;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\Ics;
use App\Services\Calendar\Reminders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class CalendarRemindersTest extends CalendarTestCase
{
    private function book(EventType $type, string $iso = self::TUESDAY_0900_IST, ?array $person = null): BookingAttendee
    {
        return app(BookingService::class)->book($type, null, self::ts($iso), 60, $person ?? $this->person(), (string) Str::uuid());
    }

    private function remindAt(string $iso): int
    {
        Carbon::setTestNow(Carbon::parse($iso));

        return app(Reminders::class)->sendDue(CarbonImmutable::parse($iso));
    }

    /** The calendar file attached to the last email of a kind to an address. */
    private function attachment(string $email, string $kind): ?string
    {
        $mail = Mail::sent(CalendarBookingMail::class, fn ($m) => $m->hasTo($email) && $m->kind === $kind)->last();
        if (! $mail) {
            return null;
        }
        $mail->build();
        foreach ($mail->rawAttachments as $a) {
            return $a['data'];
        }

        return null;
    }

    private static function unfold(string $ics): string
    {
        return str_replace("\r\n ", '', $ics);
    }

    public function test_the_invitation_keeps_one_uid_and_a_move_or_cancel_updates_it(): void
    {
        Mail::fake();
        $attendee = $this->book($this->eventType());
        $booking = $attendee->booking;

        $first = $this->attachment('ravi@example.test', 'created');
        $this->assertNotNull($first);
        $this->assertStringContainsString('METHOD:REQUEST', $first);
        $this->assertStringContainsString('UID:'.$booking->uid, $first);
        $this->assertStringContainsString('SEQUENCE:0', $first);
        $this->assertStringContainsString('DTSTART:20270105T033000Z', $first);

        app(BookingService::class)->reschedule($booking->fresh(), self::ts('2027-01-05T05:30:00Z'), $attendee->fresh());
        $moved = $this->attachment('ravi@example.test', 'rescheduled');
        $this->assertStringContainsString('UID:'.$booking->uid, $moved);
        $this->assertStringContainsString('SEQUENCE:1', $moved);
        $this->assertStringContainsString('DTSTART:20270105T053000Z', $moved);

        app(BookingService::class)->cancelByAttendee($attendee->fresh(), null);
        $gone = $this->attachment('ravi@example.test', 'cancelled');
        $this->assertStringContainsString('METHOD:CANCEL', $gone);
        $this->assertStringContainsString('STATUS:CANCELLED', $gone);
        $this->assertStringContainsString('SEQUENCE:2', $gone);
        $this->assertStringContainsString('UID:'.$booking->uid, $gone);
    }

    public function test_a_request_waiting_for_approval_gets_no_calendar_entry(): void
    {
        Mail::fake();
        $this->book($this->eventType(['requires_approval' => true]));
        $this->assertNull($this->attachment('ravi@example.test', 'created'));
    }

    public function test_a_guest_sees_only_themselves_and_never_the_hosts_own_address(): void
    {
        Mail::fake();
        $type = $this->eventType(['kind' => 'group', 'seats' => 5]);
        $this->book($type, person: $this->person('a@example.test', 'A'));
        $b = $this->book($type, person: $this->person('b@example.test', 'B'));

        $ics = self::unfold($this->attachment('b@example.test', 'created'));
        $this->assertStringContainsString('mailto:b@example.test', $ics);
        $this->assertStringNotContainsString('a@example.test', $ics);
        $this->assertStringNotContainsString($this->owner->email, $ics);
        $this->assertStringContainsString('ORGANIZER;CN="Asha":mailto:'.config('mail.from.address'), $ics);
        $this->assertStringContainsString(route('booking.manage', $b->manage_key), $ics);
    }

    public function test_text_from_people_cannot_break_out_of_its_line_and_long_lines_fold(): void
    {
        $attendee = $this->book($this->eventType(['title' => 'Plan; review, then go']), person: $this->person('x@example.test', "Evil\r\nATTENDEE:mailto:spy@example.test \"Quote\""));
        $ics = Ics::forBooking($attendee->booking->fresh(), 'attendee', $attendee->fresh());

        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertStringStartsNotWith('ATTENDEE:mailto:spy', $line);
        }
        $flat = self::unfold($ics);
        $this->assertStringContainsString('SUMMARY:Plan\; review\, then go', $flat);
        $this->assertSame(1, substr_count($flat, 'ATTENDEE;'));
        $this->assertStringContainsString('CN="EvilATTENDEE:mailto:spy@example.test Quote"', $flat);
    }

    public function test_reminders_go_once_at_24_hours_and_1_hour_before(): void
    {
        Mail::fake();
        $this->book($this->eventType());

        $this->assertSame(0, $this->remindAt('2027-01-04T03:29:00Z'));
        $this->assertSame(1, $this->remindAt('2027-01-04T03:30:00Z'));
        $this->assertSame(0, $this->remindAt('2027-01-04T03:31:00Z'));
        $this->assertSame(1, $this->remindAt('2027-01-05T02:30:30Z'));
        $this->assertSame(0, $this->remindAt('2027-01-05T02:45:00Z'));

        Mail::assertSent(CalendarReminderMail::class, 2);
        Mail::assertSent(CalendarReminderMail::class, fn ($m) => $m->hasTo('ravi@example.test') && $m->build()->subject === 'Reminder: Intro call today at 22:30');
    }

    public function test_a_reminder_already_due_at_booking_time_is_skipped_but_a_move_gets_new_ones(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2027-01-05T00:00:00Z'));
        $attendee = $this->book($this->eventType());

        // Booked 3.5 hours ahead: no "24 hours before".
        $this->assertSame(0, $this->remindAt('2027-01-05T00:01:00Z'));
        $this->assertSame(1, $this->remindAt('2027-01-05T02:30:00Z'));

        Carbon::setTestNow(Carbon::parse('2027-01-05T02:40:00Z'));
        app(BookingService::class)->reschedule($attendee->booking->fresh(), self::ts('2027-01-05T05:30:00Z'), $attendee->fresh());
        $this->assertSame(1, $this->remindAt('2027-01-05T04:30:00Z'));
        $this->assertSame(2, DB::table('cal_reminder_log')->where('kind', 'before:60')->count());
    }

    public function test_cancelled_meetings_late_runs_and_types_without_reminders_send_nothing(): void
    {
        Mail::fake();
        $cancelled = $this->book($this->eventType());
        app(BookingService::class)->cancelByAttendee($cancelled->fresh(), null);
        $this->book($this->eventType(['reminders' => []]), '2027-01-05T05:30:00Z', $this->person('q@example.test'));

        $this->assertSame(0, $this->remindAt('2027-01-04T03:30:00Z'));
        // More than 30 minutes late (the scheduler was down): dropped, not sent late.
        $this->book($this->eventType(), '2027-01-06T03:30:00Z', $this->person('late@example.test'));
        $this->assertSame(0, $this->remindAt('2027-01-05T04:01:00Z'));
        Mail::assertNotSent(CalendarReminderMail::class);
    }

    public function test_the_thank_you_goes_only_when_the_meeting_took_place(): void
    {
        Mail::fake();
        $met = $this->book($this->eventType());
        $video = $this->book($this->eventType(['location' => EventType::LOCATION_VIDEO, 'location_details' => null]), '2027-01-05T05:30:00Z', $this->person('v@example.test'));
        $video->booking->forceFill(['room_name' => 'caltest-room'])->save();

        // An hour after the end of the first meeting.
        $this->assertSame(1, $this->remindAt('2027-01-05T05:30:00Z'));
        Mail::assertSent(CalendarReminderMail::class, fn ($m) => $m->hasTo('ravi@example.test') && $m->kind === 'thanks');

        // Video with nobody joining: no thank-you. Once it is completed and the guest joined: one.
        $this->assertSame(0, $this->remindAt('2027-01-05T07:30:00Z'));
        DB::table('cal_reminder_log')->where('kind', 'after:60')->where('attendee_id', $video->id)->delete();
        $video->booking->forceFill(['status' => Booking::COMPLETED])->save();
        $video->forceFill(['joined_at' => now()])->save();
        $this->assertSame(1, $this->remindAt('2027-01-05T07:31:00Z'));
        $this->assertSame($met->booking_id, DB::table('cal_reminder_log')->where('kind', 'after:60')->min('booking_id'));
    }

    public function test_reminder_choices_are_saved_from_the_form(): void
    {
        $this->actingAs($this->owner)->post(route('calendar.event-types.store'), [
            'workspace' => $this->workspace->id, 'title' => 'Demo', 'kind' => 'one_on_one', 'durations' => '30', 'location' => 'phone',
            'min_notice_minutes' => 0, 'max_advance_days' => 30, 'buffer_before' => 0, 'buffer_after' => 0, 'max_reschedules' => 1,
            'hosts' => [$this->owner->id], 'is_active' => 1, 'reminders' => [60, 1440, 60], 'follow_up' => 0,
        ])->assertRedirect();
        $type = EventType::query()->where('title', 'Demo')->firstOrFail();
        $this->assertSame([1440, 60], $type->reminders);
        $this->assertFalse($type->follow_up);

        $this->actingAs($this->owner)->post(route('calendar.event-types.store'), [
            'workspace' => $this->workspace->id, 'title' => 'Bad', 'kind' => 'one_on_one', 'durations' => '30', 'location' => 'phone',
            'min_notice_minutes' => 0, 'max_advance_days' => 30, 'buffer_before' => 0, 'buffer_after' => 0, 'max_reschedules' => 1,
            'hosts' => [$this->owner->id], 'reminders' => [5],
        ])->assertSessionHasErrors('reminders.0');
    }

    public function test_the_guest_can_add_the_meeting_to_their_calendar(): void
    {
        $attendee = $this->book($this->eventType())->fresh();
        $res = $this->get(route('booking.calendar', $attendee->manage_key))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringStartsWith('text/calendar', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('UID:'.$attendee->booking->uid, $res->getContent());
        $this->get(route('booking.manage', $attendee->manage_key))->assertSee('Add to my calendar');
    }

    public function test_the_private_feed_shows_the_hosts_meetings_and_a_new_link_ends_the_old_one(): void
    {
        $attendee = $this->book($this->eventType());
        $this->book($this->eventType(), '2027-01-05T05:30:00Z', $this->person('c@example.test', 'Chen'));
        app(BookingService::class)->cancelByAttendee(BookingAttendee::query()->where('email', 'c@example.test')->first(), null);

        $this->actingAs($this->owner)->get(route('calendar.availability'))->assertOk()->assertSee('Get my calendar link');
        $this->actingAs($this->owner)->post(route('calendar.feed.store'), ['workspace' => $this->workspace->id])->assertRedirect();
        $key = DB::table('cal_calendar_feeds')->value('feed_key');
        $this->actingAs($this->owner)->get(route('calendar.availability'))->assertSee(route('calendar.feed', $key));

        auth()->logout();
        $feed = $this->get(route('calendar.feed', $key))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $body = self::unfold($feed->getContent());
        $this->assertStringContainsString('METHOD:PUBLISH', $body);
        $this->assertStringContainsString('UID:'.$attendee->booking->uid, $body);
        $this->assertStringContainsString('SUMMARY:Intro call with Ravi', $body);
        $this->assertStringNotContainsString('Chen', $body);
        $this->assertStringNotContainsString('ravi@example.test', $body);

        $this->actingAs($this->owner)->post(route('calendar.feed.store'), ['workspace' => $this->workspace->id]);
        auth()->logout();
        $this->get(route('calendar.feed', $key))->assertNotFound();
        $this->get(route('calendar.feed', DB::table('cal_calendar_feeds')->value('feed_key')))->assertOk();

        // Someone who leaves the workspace loses the feed.
        $member = $this->user('Ravi Host', 'host2@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $member->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($member)->post(route('calendar.feed.store'), ['workspace' => $this->workspace->id]);
        $memberKey = DB::table('cal_calendar_feeds')->where('user_id', $member->id)->value('feed_key');
        DB::table('workspace_memberships')->where('user_id', $member->id)->delete();
        auth()->logout();
        $this->get(route('calendar.feed', $memberKey))->assertNotFound();
    }
}
