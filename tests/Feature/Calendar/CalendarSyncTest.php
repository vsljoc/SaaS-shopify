<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Mail\CalendarSyncProblemMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\Connection;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Sync\CalendarSync;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class CalendarSyncTest extends CalendarTestCase
{
    private const EVENTS = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    /** What the fake Google calendar holds, and every request it saw. */
    private array $google = [];

    private array $created = [];

    private bool $revoked = false;

    private bool $expired = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'calendar_sync.google.client_id' => 'test-google-id', 'calendar_sync.google.client_secret' => 'test-google-secret',
            'calendar_sync.microsoft.client_id' => 'test-ms-id', 'calendar_sync.microsoft.client_secret' => 'test-ms-secret',
        ]);
        $this->app->forgetInstance(CalendarSync::class);
        $plan = DB::table('billing_subscriptions')->where('workspace_id', $this->workspace->id)->value('plan_id');
        DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => CalendarSync::FEATURE, 'enabled' => true, 'limit_quantity' => null]);
        Mail::fake();
        $this->fakeProviders();
    }

    private function fakeProviders(): void
    {
        Http::fake(function (HttpRequest $r) {
            $url = $r->url();
            if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) {
                return $this->revoked ? Http::response(['error' => 'invalid_grant'], 400)
                    : Http::response(['access_token' => 'g-access-'.Str::random(6), 'refresh_token' => 'g-refresh', 'expires_in' => 3600]);
            }
            if (str_starts_with($url, 'https://oauth2.googleapis.com/revoke')) {
                return Http::response([], 200);
            }
            if (str_starts_with($url, 'https://openidconnect.googleapis.com/')) {
                return Http::response(['email' => 'asha@gmail.example']);
            }
            if (str_starts_with($url, self::EVENTS)) {
                return $this->googleEvents($r);
            }
            if (str_contains($url, 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'm-access', 'refresh_token' => 'm-refresh-'.Str::random(4), 'expires_in' => 3600]);
            }
            if (str_starts_with($url, 'https://graph.microsoft.com/v1.0/me/events')) {
                return Http::response(['id' => 'AAMk-'.substr(md5($r['transactionId'] ?? $url), 0, 8)], 201);
            }
            if (str_starts_with($url, 'https://graph.microsoft.com/v1.0/me/calendarView/delta')) {
                return Http::response(['value' => [
                    ['id' => 'm1', 'showAs' => 'busy', 'start' => ['dateTime' => '2027-01-05T03:00:00.0000000', 'timeZone' => 'UTC'], 'end' => ['dateTime' => '2027-01-05T04:00:00.0000000', 'timeZone' => 'UTC']],
                    ['id' => 'm2', 'showAs' => 'free', 'start' => ['dateTime' => '2027-01-05T06:00:00.0000000', 'timeZone' => 'UTC'], 'end' => ['dateTime' => '2027-01-05T07:00:00.0000000', 'timeZone' => 'UTC']],
                    ['id' => 'm3', '@removed' => ['reason' => 'deleted']],
                ], '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/calendarView/delta?$deltatoken=abc']);
            }
            if (str_starts_with($url, 'https://graph.microsoft.com/v1.0/me')) {
                return Http::response(['mail' => 'asha@outlook.example']);
            }

            return Http::response([], 404);
        });
    }

    private function googleEvents(HttpRequest $r)
    {
        $method = $r->method();
        if ($method === 'GET') {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            if (isset($q['syncToken']) && $this->expired) {
                return Http::response(['error' => ['code' => 410]], 410);
            }

            return Http::response(['items' => isset($q['syncToken']) ? ($this->google['changes'] ?? []) : ($this->google['all'] ?? []), 'nextSyncToken' => 'sync-'.Str::random(4)]);
        }
        if ($method === 'POST') {
            $id = $r['id'];
            if (isset($this->created[$id])) {
                return Http::response(['error' => ['code' => 409]], 409);
            }
            $this->created[$id] = $r->data();

            return Http::response(['id' => $id]);
        }
        if ($method === 'PATCH') {
            $id = rawurldecode(basename((string) parse_url($r->url(), PHP_URL_PATH)));

            return isset($this->created[$id]) ? Http::response(['id' => $id] + ($this->created[$id] = $r->data())) : Http::response([], 404);
        }
        if ($method === 'DELETE') {
            unset($this->created[rawurldecode(basename((string) parse_url($r->url(), PHP_URL_PATH)))]);

            return Http::response([], 204);
        }

        return Http::response([], 405);
    }

    private function connectGoogle(): Connection
    {
        $this->actingAs($this->owner);
        $go = $this->get(route('calendar.connect', ['provider' => 'google', 'workspace' => $this->workspace->id]));
        parse_str((string) parse_url((string) $go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get(route('calendar.connect.callback', ['provider' => 'google', 'code' => 'abc', 'state' => $q['state']]))->assertRedirect();

        return Connection::query()->where('provider', 'google')->firstOrFail();
    }

    private function book(string $iso = self::TUESDAY_0900_IST, ?array $person = null): BookingAttendee
    {
        return app(BookingService::class)->book($this->type ??= $this->eventType(), null, self::ts($iso), 60, $person ?? $this->person(), (string) Str::uuid());
    }

    private ?\App\Models\Calendar\EventType $type = null;

    public function test_connecting_asks_google_for_calendar_access_only_and_checks_the_state(): void
    {
        $this->actingAs($this->owner);
        $go = $this->get(route('calendar.connect', ['provider' => 'google', 'workspace' => $this->workspace->id]));
        $location = (string) $go->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('https://www.googleapis.com/auth/calendar.events openid email', $q['scope']);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame(route('calendar.connect.callback', 'google'), $q['redirect_uri']);

        // A forged or replayed answer is refused.
        $this->get(route('calendar.connect.callback', ['provider' => 'google', 'code' => 'abc', 'state' => 'forged']))->assertSessionHasErrors('calendar');
        $this->assertSame(0, Connection::query()->count());
    }

    public function test_a_connection_stores_tokens_encrypted_and_never_shows_them(): void
    {
        $c = $this->connectGoogle();
        $this->assertSame('asha@gmail.example', $c->account_email);
        $this->assertSame('g-refresh', $c->refresh_token);
        $raw = DB::table('cal_connections')->first();
        $this->assertStringNotContainsString('g-refresh', (string) $raw->refresh_token);
        $this->assertStringNotContainsString('g-access', (string) $raw->access_token);
        $this->assertArrayNotHasKey('refresh_token', $c->toArray());
        $this->assertArrayNotHasKey('access_token', $c->toArray());

        $page = $this->actingAs($this->owner)->get(route('calendar.availability'))->assertOk()->assertSee('Google Calendar')->assertSee('asha@gmail.example');
        $this->assertStringNotContainsString('g-refresh', $page->getContent());
    }

    public function test_busy_times_block_booking_but_free_declined_and_cancelled_events_do_not(): void
    {
        $this->google['all'] = [
            ['id' => 'dentist', 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T03:00:00Z'], 'end' => ['dateTime' => '2027-01-05T04:00:00Z'], 'summary' => 'Dentist'],
            ['id' => 'free', 'status' => 'confirmed', 'transparency' => 'transparent', 'start' => ['dateTime' => '2027-01-05T05:30:00Z'], 'end' => ['dateTime' => '2027-01-05T06:30:00Z']],
            ['id' => 'declined', 'status' => 'confirmed', 'attendees' => [['self' => true, 'responseStatus' => 'declined']], 'start' => ['dateTime' => '2027-01-05T06:30:00Z'], 'end' => ['dateTime' => '2027-01-05T07:30:00Z']],
            ['id' => 'gone', 'status' => 'cancelled'],
            // All day on Wednesday in the host's zone (India).
            ['id' => 'holiday', 'status' => 'confirmed', 'start' => ['date' => '2027-01-06'], 'end' => ['date' => '2027-01-07']],
        ];
        $c = $this->connectGoogle();

        $this->assertEqualsCanonicalizing(['dentist', 'holiday'], DB::table('cal_busy_times')->pluck('external_id')->all());
        // Only times are kept, never titles.
        $this->assertSame(['id', 'connection_id', 'user_id', 'external_id', 'starts_at', 'ends_at'], array_keys((array) DB::table('cal_busy_times')->first()));
        $this->assertSame('2027-01-05 18:30:00', DB::table('cal_busy_times')->where('external_id', 'holiday')->value('starts_at'));

        $this->assertSame(Booking::CONFIRMED, $this->book('2027-01-05T05:30:00Z')->booking->status);
        $this->expectException(CalendarException::class);
        $this->book(self::TUESDAY_0900_IST, $this->person('second@example.test'));
    }

    public function test_changes_since_last_time_update_busy_times_and_an_expired_token_reloads_everything(): void
    {
        $this->google['all'] = [['id' => 'e1', 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T03:00:00Z'], 'end' => ['dateTime' => '2027-01-05T04:00:00Z']]];
        $c = $this->connectGoogle();
        $sync = app(CalendarSync::class);

        $this->google['changes'] = [
            ['id' => 'e1', 'status' => 'cancelled'],
            ['id' => 'e2', 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T08:00:00Z'], 'end' => ['dateTime' => '2027-01-05T09:00:00Z']],
        ];
        $this->assertSame(1, $sync->syncBusy($c->fresh()));
        $this->assertSame(['e2'], DB::table('cal_busy_times')->pluck('external_id')->all());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'syncToken='));

        $this->expired = true;
        $this->google['all'] = [['id' => 'e3', 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T10:00:00Z'], 'end' => ['dateTime' => '2027-01-05T11:00:00Z']]];
        $sync->syncBusy($c->fresh());
        $this->assertSame(['e3'], DB::table('cal_busy_times')->pluck('external_id')->all());
    }

    public function test_a_booking_becomes_one_event_that_moves_and_disappears_and_is_not_read_back_as_busy(): void
    {
        $c = $this->connectGoogle();
        $attendee = $this->book();
        $this->assertCount(1, $this->created);
        $id = array_key_first($this->created);
        $this->assertSame('Intro call with Ravi', $this->created[$id]['summary']);
        $this->assertSame('2027-01-05T03:30:00Z', $this->created[$id]['start']['dateTime']);
        $this->assertStringNotContainsString('ravi@example.test', json_encode($this->created[$id]));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), 'sendUpdates=none'));

        // Our own event shows up in the next read; it must not block as outside busy time.
        $this->google['changes'] = [['id' => $id, 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T03:30:00Z'], 'end' => ['dateTime' => '2027-01-05T04:30:00Z']]];
        app(CalendarSync::class)->syncBusy($c->fresh());
        $this->assertSame(0, DB::table('cal_busy_times')->count());

        app(BookingService::class)->reschedule($attendee->booking->fresh(), self::ts('2027-01-05T05:30:00Z'), $attendee->fresh());
        $this->assertCount(1, $this->created);
        $this->assertSame('2027-01-05T05:30:00Z', $this->created[$id]['start']['dateTime']);

        app(BookingService::class)->cancelByAttendee($attendee->fresh(), null);
        $this->assertSame([], $this->created);
        $this->assertSame(0, DB::table('cal_booking_external_events')->count());
    }

    public function test_a_retry_after_a_lost_answer_updates_instead_of_adding_a_copy(): void
    {
        $this->connectGoogle();
        $attendee = $this->book();
        // Pretend the first answer was lost: we never saved Google's id.
        DB::table('cal_booking_external_events')->delete();
        $attendee->booking->forceFill(['sequence' => 5])->save();
        app(CalendarSync::class)->pushBooking($attendee->booking->fresh());

        $this->assertCount(1, $this->created);
        $this->assertSame(1, DB::table('cal_booking_external_events')->count());
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH');
    }

    public function test_withdrawn_access_marks_the_link_tells_the_host_once_and_keeps_known_busy_times(): void
    {
        $this->google['all'] = [['id' => 'busy', 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T03:00:00Z'], 'end' => ['dateTime' => '2027-01-05T04:00:00Z']]];
        $c = $this->connectGoogle();
        $c->forceFill(['token_expires_at' => now()->subMinute()])->save();
        $this->revoked = true;

        $this->artisan('calendar:sync')->assertSuccessful();
        $this->artisan('calendar:sync')->assertSuccessful();
        $c->forceFill(['last_synced_at' => null])->save();
        $this->artisan('calendar:sync')->assertSuccessful();

        $this->assertSame(Connection::NEEDS_RECONNECT, $c->fresh()->status);
        Mail::assertQueued(CalendarSyncProblemMail::class, 1);
        $this->assertSame(1, DB::table('cal_busy_times')->count());
        $this->actingAs($this->owner)->get(route('calendar.availability'))->assertSee('Needs reconnecting')->assertSee('Connect it again');
        $this->expectException(CalendarException::class);
        $this->book();
    }

    public function test_outlook_reads_changes_and_adds_bookings_with_a_stable_transaction_id(): void
    {
        $this->actingAs($this->owner);
        $go = $this->get(route('calendar.connect', ['provider' => 'microsoft', 'workspace' => $this->workspace->id]));
        $this->assertStringStartsWith('https://login.microsoftonline.com/common/oauth2/v2.0/authorize?', (string) $go->headers->get('Location'));
        parse_str((string) parse_url((string) $go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('offline_access Calendars.ReadWrite User.Read', $q['scope']);
        $this->get(route('calendar.connect.callback', ['provider' => 'microsoft', 'code' => 'x', 'state' => $q['state']]));

        $c = Connection::query()->where('provider', 'microsoft')->firstOrFail();
        $this->assertSame('asha@outlook.example', $c->account_email);
        $this->assertSame(['m1'], DB::table('cal_busy_times')->pluck('external_id')->all());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'calendarView/delta') && str_contains($r->header('Prefer')[0] ?? '', 'outlook.timezone="UTC"'));

        $this->book('2027-01-05T05:30:00Z');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/me/events') && strlen((string) $r['transactionId']) === 40 && ! str_contains(json_encode($r->data()), 'ravi@example.test'));
        $this->assertSame(1, DB::table('cal_booking_external_events')->count());
    }

    public function test_sync_needs_the_plan_and_people_only_change_their_own_links(): void
    {
        $c = $this->connectGoogle();
        $other = $this->user('Ravi Host', 'host2@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $other->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($other)->delete(route('calendar.connections.destroy', $c->id))->assertNotFound();
        $this->actingAs($other)->patch(route('calendar.connections.update', $c->id), ['check_busy' => 0])->assertNotFound();

        $this->actingAs($this->owner)->patch(route('calendar.connections.update', $c->id), ['check_busy' => 0, 'add_bookings' => 1]);
        $this->assertFalse($c->fresh()->check_busy);
        $this->actingAs($this->owner)->delete(route('calendar.connections.destroy', $c->id))->assertRedirect();
        $this->assertSame(0, Connection::query()->count());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'oauth2.googleapis.com/revoke'));

        // Google Meet lets everybody connect Google (GoogleMeetTest); without it the plan decides.
        app(\App\Repositories\PlatformSettingsRepository::class)->write('tools', ['off' => ['calendar.meet']], null);
        $this->app->forgetScopedInstances();
        DB::table('billing_plan_features')->where('feature_key', CalendarSync::FEATURE)->update(['enabled' => false]);
        $this->actingAs($this->owner)->get(route('calendar.connect', ['provider' => 'google', 'workspace' => $this->workspace->id]))->assertSessionHasErrors('calendar');
        $this->actingAs($this->owner)->get(route('calendar.availability'))->assertSee('Calendar sync appears here once your plan includes it.')->assertDontSee('Connect Google Calendar');

        // Without an OAuth app the provider is not offered at all.
        DB::table('billing_plan_features')->where('feature_key', CalendarSync::FEATURE)->update(['enabled' => true]);
        config(['calendar_sync.google.client_id' => null, 'calendar_sync.microsoft.client_id' => null]);
        $this->assertSame([], app(CalendarSync::class)->configured());
        $this->actingAs($this->owner)->get(route('calendar.availability'))->assertSee('Calendar sync is not set up on this platform yet')->assertDontSee('Connect Google Calendar');
    }
}
