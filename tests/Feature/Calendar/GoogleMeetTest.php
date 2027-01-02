<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Mail\CalendarBookingMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\Connection;
use App\Models\Calendar\EventType;
use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Sync\CalendarSync;
use App\Services\GoogleApp;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** A Meet link for every booking, from the Google account of its host. */
final class GoogleMeetTest extends CalendarTestCase
{
    /** @var list<array{0: string, 1: string, 2: array}> */
    private array $calls = [];

    private bool $slow = false;

    private string $scope = 'https://www.googleapis.com/auth/calendar.events openid email';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertNull(app(GoogleApp::class)->save('123-abc.apps.googleusercontent.com', 'test-secret', false, $this->owner->id));
        Mail::fake();
        Http::fake(function (HttpRequest $r) {
            $path = (string) parse_url($r->url(), PHP_URL_PATH);
            if (str_contains($r->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'access', 'refresh_token' => 'refresh', 'expires_in' => 3600, 'scope' => $this->scope]);
            }
            if (str_contains($r->url(), 'userinfo')) {
                return Http::response(['email' => 'asha@gmail.example']);
            }
            $this->calls[] = [$r->method(), $r->url(), $r->data()];
            if ($r->method() === 'POST') {
                return Http::response(['id' => $r['id']]);
            }
            $meet = $r->method() === 'PATCH' && str_contains($r->url(), 'conferenceDataVersion=1');

            return Http::response(['id' => basename($path)] + ($meet && ! $this->slow ? ['hangoutLink' => 'https://meet.google.com/'.substr($r['conferenceData']['createRequest']['requestId'], 0, 10)] : []));
        });
    }

    private function connect(?User $who = null): Connection
    {
        $go = $this->actingAs($who ?? $this->owner)->get(route('calendar.connect', ['provider' => 'google', 'workspace' => $this->workspace->id]));
        parse_str((string) parse_url((string) $go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('123-abc.apps.googleusercontent.com', $q['client_id'] ?? null);
        $this->get(route('calendar.connect.callback', ['provider' => 'google', 'code' => 'abc', 'state' => $q['state']]))->assertRedirect();

        return Connection::query()->where('user_id', ($who ?? $this->owner)->id)->sole();
    }

    private function book(EventType $type, string $iso = self::TUESDAY_0900_IST): BookingAttendee
    {
        return app(BookingService::class)->book($type, null, self::ts($iso), 60, $this->person(), (string) Str::uuid());
    }

    private function meetType(array $over = [], ?array $hosts = null): EventType
    {
        return $this->eventType($over + ['location' => EventType::LOCATION_MEET, 'location_details' => null], $hosts);
    }

    private function form(array $over = []): array
    {
        return $over + ['workspace' => $this->workspace->id, 'title' => 'Meet call', 'kind' => 'one_on_one', 'durations' => '60', 'location' => 'google_meet', 'min_notice_minutes' => 0,
            'max_advance_days' => 60, 'buffer_before' => 0, 'buffer_after' => 0, 'max_reschedules' => 3, 'hosts' => [$this->owner->id], 'is_active' => 1];
    }

    public function test_a_host_connects_google_without_the_sync_plan_and_then_chooses_meet(): void
    {
        $this->assertFalse(app(CalendarSync::class)->availableFor($this->workspace->id));
        $this->actingAs($this->owner)->get(route('calendar.event-types.index'))->assertOk()->assertSee('value="google_meet"', false)->assertSee('connect your Google account');
        $this->post('/calendar/types', $this->form())->assertSessionHasErrors('location');
        $this->get(route('calendar.availability'))->assertOk()->assertSee('Connect your Google account')->assertDontSee('Connect your Google or Outlook calendar');

        $c = $this->connect();
        // Busy times and copies of bookings belong to the plan.
        $this->assertFalse($c->check_busy || $c->add_bookings);
        $this->assertSame([], $this->calls);
        $this->patch(route('calendar.connections.update', $c->id), ['check_busy' => 1, 'add_bookings' => 1]);
        $this->assertFalse($c->refresh()->check_busy || $c->add_bookings);
        $this->get(route('calendar.availability'))->assertOk()->assertSee('Used for Google Meet links.');

        $this->post('/calendar/types', $this->form(['location_details' => 'https://old.example']))->assertSessionHasNoErrors();
        $this->assertSame(['google_meet', null], [EventType::sole()->location, EventType::sole()->location_details]);
    }

    public function test_every_booking_gets_its_own_link_and_it_is_in_the_mails(): void
    {
        $this->connect();
        $type = $this->meetType();
        $first = $this->book($type);
        $second = $this->book($type, '2027-01-05T05:30:00Z');
        $links = Booking::query()->orderBy('id')->pluck('location_details')->all();
        $this->assertStringStartsWith('https://meet.google.com/', $links[0]);
        $this->assertNotSame($links[0], $links[1]);
        Mail::assertSent(CalendarBookingMail::class, fn (CalendarBookingMail $m): bool => str_contains($m->render(), $links[0]));
        Mail::assertNotSent(CalendarBookingMail::class, fn (CalendarBookingMail $m): bool => str_contains($m->render(), 'link follows'));
        $this->get(route('booking.manage', $first->manage_key))->assertOk()->assertSee($links[0]);
        $this->actingAs($this->owner)->get(route('calendar.bookings.show', $second->booking_id))->assertOk()->assertSee($links[1]);

        // A move keeps the link and asks for no second one.
        $asked = fn (): int => count(array_filter($this->calls, fn (array $c): bool => str_contains($c[1], 'conferenceDataVersion')));
        $before = $asked();
        app(BookingService::class)->reschedule($first->booking, self::ts('2027-01-06T03:30:00Z'), null, $this->owner);
        $this->assertSame([$links[0], $before], [$first->booking->refresh()->location_details, $asked()]);
    }

    public function test_a_late_link_never_stops_a_booking_and_arrives_later(): void
    {
        $this->connect();
        $this->slow = true;
        try {
            $this->book($this->meetType());
        } catch (\App\Services\Calendar\Sync\ProviderFailed) {
            // The sync queue of the tests throws what a worker would try again.
        }
        $booking = Booking::sole();
        $this->assertSame([Booking::CONFIRMED, null], [$booking->status, $booking->location_details]);
        $this->get(route('booking.manage', $booking->attendees()->sole()->manage_key))->assertOk()->assertSee('The link is being made');
        (new \App\Jobs\SendCalendarBookingNotice($booking->id, 'created', 'attendee', $booking->attendees()->sole()->id, $booking->sequence))->handle();
        Mail::assertSent(CalendarBookingMail::class, fn (CalendarBookingMail $m): bool => str_contains($m->render(), 'The Google Meet link follows'));
        $this->slow = false;
        app(CalendarSync::class)->pushBooking($booking->refresh());
        $this->assertStringStartsWith('https://meet.google.com/', (string) $booking->refresh()->location_details);
    }

    public function test_a_request_has_no_link_until_it_is_approved_and_another_host_gets_a_new_one(): void
    {
        $ben = $this->user('Ben', 'ben@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $ben->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $this->scheduleFor($ben, $this->workspace);
        $this->connect();
        $booking = $this->book($this->meetType(['requires_approval' => true]))->booking;
        $this->assertNull($booking->refresh()->location_details);
        app(BookingService::class)->approve($booking, $this->owner);
        $old = $booking->refresh()->location_details;
        $this->assertNotNull($old);

        try {
            app(BookingService::class)->reassign($booking, $ben, $this->owner);
            $this->fail('Ben has no Google account here.');
        } catch (CalendarException $no) {
            $this->assertStringContainsString('Ben has to connect a Google account', $no->getMessage());
        }
        $this->connect($ben);
        app(BookingService::class)->reassign($booking->refresh(), $ben, $this->owner);
        $this->assertNotNull($booking->refresh()->location_details);
        $this->assertNotSame($old, $booking->location_details);
        $this->assertContains('DELETE', array_column($this->calls, 0));
    }

    public function test_nothing_is_connected_when_the_calendar_was_unticked_at_google(): void
    {
        $this->scope = 'openid email';
        $go = $this->actingAs($this->owner)->get(route('calendar.connect', ['provider' => 'google']));
        parse_str((string) parse_url((string) $go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get(route('calendar.connect.callback', ['provider' => 'google', 'code' => 'abc', 'state' => $q['state']]))->assertSessionHasErrors('calendar');
        $this->assertSame(0, Connection::query()->count());
    }

    public function test_the_platform_owner_can_switch_meet_off(): void
    {
        $this->connect();
        $type = $this->meetType();
        app(PlatformSettingsRepository::class)->write('tools', ['off' => ['calendar.meet']], null);
        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner)->get(route('calendar.event-types.index'))->assertOk()->assertDontSee('value="google_meet"', false);
        $this->post('/calendar/types', $this->form())->assertSessionHasErrors('location');
        // What is offered already goes on.
        $this->book($type);
        $this->assertNotNull(Booking::sole()->location_details);
    }
}
