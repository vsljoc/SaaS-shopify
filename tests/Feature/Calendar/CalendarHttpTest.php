<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Jobs\SendCalendarBookingNotice;
use App\Mail\CalendarBookingMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

final class CalendarHttpTest extends CalendarTestCase
{
    private function page(array $types, array $over = []): BookingPage
    {
        $page = BookingPage::create($over + ['workspace_id' => $this->workspace->id, 'slug' => 'asha', 'title' => 'Book Asha']);
        $page->eventTypes()->sync(collect($types)->values()->mapWithKeys(fn ($t, $i) => [$t->id => ['position' => $i]])->all());

        return $page;
    }

    private function bookingForm(array $over = []): array
    {
        return $over + [
            'start' => self::TUESDAY_0900_IST, 'duration' => 60, 'tz' => 'Asia/Kolkata',
            'name' => 'Ravi', 'email' => 'ravi@example.test', 'request_id' => (string) Str::uuid(),
        ];
    }

    private function typeForm(array $over = []): array
    {
        return $over + [
            'workspace' => $this->workspace->id, 'title' => 'Strategy call', 'kind' => 'one_on_one', 'durations' => '30, 60',
            'location' => 'custom_url', 'location_details' => 'https://meet.example.test/x', 'min_notice_minutes' => 240,
            'max_advance_days' => 60, 'buffer_before' => 0, 'buffer_after' => 10, 'max_reschedules' => 3,
            'hosts' => [$this->owner->id], 'is_active' => 1,
        ];
    }

    public function test_a_visitor_books_from_the_public_page_and_lands_on_their_booking(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);

        $this->get('/book/asha')->assertOk()->assertSee('Intro call');
        $this->get('/book/asha/intro?tz=Asia/Kolkata')->assertOk()->assertSee('09:00')->assertDontSee('data-bk-detect-tz', false);
        $this->get('/book/asha/intro?tz=Asia/Kolkata&start='.self::TUESDAY_0900_IST)->assertOk()->assertSee('Confirm booking');

        $res = $this->post('/book/asha/intro', $this->bookingForm());
        $attendee = BookingAttendee::sole();
        $res->assertRedirect(route('booking.manage', $attendee->manage_key));
        $this->get(route('booking.manage', $attendee->manage_key))->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('Tuesday 5 January 2027')->assertSee('Move to another time');
        Queue::assertPushed(SendCalendarBookingNotice::class, 2);
    }

    public function test_old_zone_names_browsers_report_are_accepted_and_shown_under_todays_name(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);

        // Without this the page kept asking the browser for its zone and reloading.
        $this->get('/book/asha/intro?tz=Asia/Calcutta')->assertOk()
            ->assertDontSee('data-bk-detect-tz', false)->assertSee('<option selected>Asia/Kolkata</option>', false);
        $this->post('/book/asha/intro', $this->bookingForm(['tz' => 'Asia/Calcutta']))->assertSessionHasNoErrors();
        $this->assertSame('Asia/Kolkata', BookingAttendee::sole()->timezone);
    }

    public function test_the_same_form_sent_twice_books_once(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $form = $this->bookingForm();

        $first = $this->post('/book/asha/intro', $form);
        $second = $this->post('/book/asha/intro', $form);

        $this->assertSame(1, Booking::count());
        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
    }

    public function test_a_lost_time_sends_the_visitor_back_with_their_details_and_fresh_times(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $this->post('/book/asha/intro', $this->bookingForm(['email' => 'first@example.test']));

        $this->post('/book/asha/intro', $this->bookingForm(['name' => 'Second']))
            ->assertRedirect()->assertSessionHasErrors('start')->assertSessionHasInput('name', 'Second');
        $this->assertSame(1, Booking::count());
    }

    public function test_bots_filling_the_hidden_field_are_turned_away(): void
    {
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);

        $this->post('/book/asha/intro', $this->bookingForm(['website' => 'http://spam.test']))->assertSessionHasErrors('website');
        $this->assertSame(0, Booking::count());
    }

    public function test_private_types_open_by_link_but_are_not_listed_and_switched_off_ones_never_open(): void
    {
        $hidden = $this->eventType(['slug' => 'vip', 'title' => 'VIP session', 'is_hidden' => true]);
        $off = $this->eventType(['slug' => 'old', 'title' => 'Old offer', 'is_active' => false]);
        $this->page([$hidden, $off]);

        $this->get('/book/asha')->assertOk()->assertDontSee('VIP session')->assertDontSee('Old offer');
        $this->get('/book/asha/vip?tz=UTC')->assertOk()->assertSee('VIP session')->assertSee('noindex', false);
        $this->get('/book/asha/old?tz=UTC')->assertNotFound();
    }

    public function test_an_inactive_page_is_not_found(): void
    {
        $this->page([$this->eventType(['slug' => 'intro'])], ['is_active' => false]);

        $this->get('/book/asha')->assertNotFound();
        $this->get('/book/asha/intro')->assertNotFound();
    }

    public function test_a_guest_cancels_with_a_button_and_opening_the_link_changes_nothing(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $this->post('/book/asha/intro', $this->bookingForm());
        $key = BookingAttendee::sole()->manage_key;

        $this->get(route('booking.manage', $key))->assertOk();
        $this->assertSame('confirmed', Booking::sole()->status);

        $this->post(route('booking.cancel', $key), ['reason' => 'Clash'])->assertRedirect(route('booking.manage', $key));
        $this->assertSame('cancelled', Booking::sole()->status);
        $this->get(route('booking.manage', $key))->assertSee('Cancelled')->assertSee('Book a new time')->assertDontSee('Move to another time');
    }

    public function test_a_guest_moves_their_booking(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $this->post('/book/asha/intro', $this->bookingForm());
        $key = BookingAttendee::sole()->manage_key;

        $this->get(route('booking.reschedule', $key))->assertOk()->assertSee('10:00');
        $this->post(route('booking.reschedule.store', $key), ['start' => '2027-01-05T04:30:00Z'])->assertRedirect(route('booking.manage', $key));
        $this->assertSame('2027-01-05 04:30:00', Booking::sole()->starts_at->format('Y-m-d H:i:s'));
    }

    public function test_a_wrong_manage_key_is_not_found(): void
    {
        $this->get('/booking/'.str_repeat('a', 48))->assertNotFound();
        $this->post('/booking/'.str_repeat('a', 48).'/cancel')->assertNotFound();
    }

    public function test_the_owner_creates_a_meeting_type_within_the_plan_limit(): void
    {
        $this->actingAs($this->owner)->post(route('calendar.event-types.store'), $this->typeForm())
            ->assertRedirect()->assertSessionHasNoErrors();

        $type = EventType::sole();
        $this->assertSame('strategy-call', $type->slug);
        $this->assertSame([30, 60], $type->durations);
        $this->assertSame([$this->owner->id], $type->hosts()->pluck('users.id')->all());
    }

    public function test_the_plan_limit_and_a_plan_without_calendar_are_enforced(): void
    {
        // The plans of one person count together, so this is somebody else.
        $this->owner = $this->user('Sol', 'sol@example.test');
        $small = $this->workspaceFor($this->owner, 'Small', 1);
        $this->scheduleFor($this->owner, $small);
        $this->actingAs($this->owner)->post(route('calendar.event-types.store'), $this->typeForm(['workspace' => $small->id]))->assertSessionHasNoErrors();
        $this->post(route('calendar.event-types.store'), $this->typeForm(['workspace' => $small->id, 'title' => 'Second']))->assertSessionHasErrors('title');
        // Switched-off types do not count, so they can still be prepared.
        $this->post(route('calendar.event-types.store'), $this->typeForm(['workspace' => $small->id, 'title' => 'Draft', 'is_active' => 0]))->assertSessionHasNoErrors();

        $none = $this->workspaceFor($this->owner, 'No calendar', 0);
        $this->post(route('calendar.event-types.store'), $this->typeForm(['workspace' => $none->id]))->assertSessionHasErrors('title');
        $this->assertSame(2, EventType::query()->where('workspace_id', $small->id)->count());
        $this->assertSame(0, EventType::query()->where('workspace_id', $none->id)->count());
    }

    public function test_hosts_must_belong_to_the_workspace(): void
    {
        $stranger = $this->user('Stranger', 'stranger@example.test');

        $this->actingAs($this->owner)->post(route('calendar.event-types.store'), $this->typeForm(['hosts' => [$stranger->id]]))->assertSessionHasErrors('hosts');
        $this->assertSame(0, EventType::count());
    }

    public function test_people_from_another_workspace_cannot_see_or_act_on_bookings(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $this->post('/book/asha/intro', $this->bookingForm());
        $booking = Booking::sole();
        $other = $this->user('Other', 'other@example.test');
        $this->workspaceFor($other, 'Other Co', 5);

        $this->actingAs($other)->get(route('calendar.bookings.show', $booking->id))->assertNotFound();
        $this->post(route('calendar.bookings.cancel', $booking->id))->assertNotFound();
        $this->get(route('calendar.event-types.edit', $type->id))->assertNotFound();
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_the_owner_approves_a_request_from_the_booking_screen(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro', 'requires_approval' => true]);
        $this->page([$type]);
        $this->post('/book/asha/intro', $this->bookingForm());
        $booking = Booking::sole();
        $this->assertSame('pending', $booking->status);

        $this->actingAs($this->owner)->get(route('calendar.bookings.index', ['workspace' => $this->workspace->id, 'view' => 'pending']))->assertOk()->assertSee('Intro call');
        $this->get(route('calendar.bookings.show', $booking->id))->assertOk()->assertSee('Approve');
        $this->post(route('calendar.bookings.approve', $booking->id))->assertRedirect()->assertSessionHas('status');
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_owner_screens_render(): void
    {
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $q = ['workspace' => $this->workspace->id];

        $this->actingAs($this->owner);
        $this->get(route('calendar.bookings.index', $q))->assertOk()->assertSee('No upcoming meetings');
        $this->get(route('calendar.event-types.index', $q))->assertOk()->assertSee('1 of 5 active')->assertSee('/book/asha/intro');
        $this->get(route('calendar.event-types.edit', $type->id))->assertOk()->assertSee('Intro call');
        $this->get(route('calendar.availability', $q))->assertOk()->assertSee('Asia/Kolkata');
        $this->get(route('calendar.pages.index', $q))->assertOk()->assertSee('/book/asha');
    }

    public function test_working_hours_are_saved_and_bad_ranges_refused(): void
    {
        $this->actingAs($this->owner)->put(route('calendar.availability.update'), [
            'workspace' => $this->workspace->id, 'timezone' => 'Europe/London',
            'days' => ['mon' => ['open' => 1, 'ranges' => [['start' => '09:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '24:00']]]],
        ])->assertSessionHasNoErrors();
        $fresh = $this->schedule->fresh();
        $this->assertSame('Europe/London', $fresh->timezone);
        $this->assertSame(['mon' => [['start' => '09:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '24:00']]], $fresh->weekly);

        $this->put(route('calendar.availability.update'), [
            'workspace' => $this->workspace->id, 'timezone' => 'Europe/London',
            'days' => ['tue' => ['open' => 1, 'ranges' => [['start' => '09:00', 'end' => '12:00'], ['start' => '11:00', 'end' => '14:00']]]],
        ])->assertSessionHasErrors('days');
    }

    public function test_a_day_off_blocks_booking_and_warns_about_existing_meetings(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $this->post('/book/asha/intro', $this->bookingForm());

        $this->actingAs($this->owner)->post(route('calendar.holidays.store'), ['workspace' => $this->workspace->id, 'day' => '2027-01-05', 'name' => 'Off'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'already have 1 meeting'));
        $this->get('/book/asha/intro?tz=Asia/Kolkata')->assertOk()->assertDontSee('Tue <span>5 Jan</span>', false);
    }

    public function test_a_booking_page_address_must_be_free(): void
    {
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $this->actingAs($this->owner)->post(route('calendar.pages.store', ['workspace' => $this->workspace->id]), [
            'title' => 'Again', 'slug' => 'asha', 'event_types' => [$type->id], 'is_active' => 1,
        ])->assertSessionHasErrors('slug');

        // The same is said while the form is still open, and a free address saves nothing yet.
        $ask = fn (string $slug) => $this->postJson(route('calendar.pages.store'), ['workspace' => $this->workspace->id, 'title' => 'Again', 'slug' => $slug, 'event_types' => [$type->id]],
            ['Precognition' => 'true', 'Precognition-Validate-Only' => 'title,slug']);
        $ask('asha')->assertUnprocessable()->assertJsonPath('errors.slug.0', 'This page address is taken. Try another.');
        $ask('asha-again')->assertNoContent();
        $this->assertSame(1, \App\Models\Calendar\BookingPage::query()->count());
    }

    public function test_the_emails_render_for_guest_and_host(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $this->post('/book/asha/intro', $this->bookingForm());
        $booking = Booking::sole();
        $attendee = BookingAttendee::sole();

        $guest = (new CalendarBookingMail($booking, 'created', 'attendee', $attendee, 'Asia/Kolkata'))->render();
        $this->assertStringContainsString('meet.example.test/asha', $guest);
        $this->assertStringContainsString(route('booking.manage', $attendee->manage_key), $guest);
        $host = (new CalendarBookingMail($booking, 'created', 'host', $attendee, 'Asia/Kolkata'))->render();
        $this->assertStringContainsString(route('calendar.bookings.show', ['booking' => $booking->id, 'workspace' => $this->workspace->id]), $host);
        $this->assertStringNotContainsString($attendee->manage_key, $host);
    }

    public function test_the_notice_job_sends_mail_and_skips_stale_ones(): void
    {
        Mail::fake();
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $this->page([$type]);
        $this->post('/book/asha/intro', $this->bookingForm());
        $booking = Booking::sole();
        $attendee = BookingAttendee::sole();

        (new SendCalendarBookingNotice($booking->id, 'created', 'attendee', $attendee->id, $booking->sequence))->handle();
        Mail::assertSent(CalendarBookingMail::class, fn ($m) => $m->hasTo('ravi@example.test'));

        $booking->update(['sequence' => $booking->sequence + 1]);
        (new SendCalendarBookingNotice($booking->id, 'created', 'attendee', $attendee->id, $booking->sequence - 1))->handle();
        Mail::assertSent(CalendarBookingMail::class, 1);
    }
}
