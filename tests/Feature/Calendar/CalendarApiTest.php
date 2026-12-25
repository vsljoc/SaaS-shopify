<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Mail\CalendarWebhookDisabledMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingPage;
use App\Services\Calendar\ApiKeys;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\Webhooks;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

final class CalendarApiTest extends CalendarTestCase
{
    private const HOOK = 'https://hooks.example.com/bookings';

    /** Every webhook request the fake receiver saw. */
    private array $received = [];

    private int $answer = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableApi($this->workspace);
        Mail::fake();
        Webhooks::$resolver = fn (string $host) => $host === 'internal.example.com' ? ['10.0.0.5'] : ['93.184.216.34'];
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            $this->received[] = $r;

            return $this->answer === 302 ? Http::response('', 302, ['Location' => 'http://169.254.169.254/']) : Http::response(['ok' => true], $this->answer);
        });
    }

    protected function tearDown(): void
    {
        Webhooks::$resolver = null;
        parent::tearDown();
    }

    private function enableApi(object $workspace, bool $on = true): void
    {
        $plan = DB::table('billing_subscriptions')->where('workspace_id', $workspace->id)->value('plan_id');
        DB::table('billing_plan_features')->updateOrInsert(['plan_id' => $plan, 'feature_key' => Webhooks::FEATURE], ['enabled' => $on, 'limit_quantity' => null]);
    }

    private function key(array $scopes = ['event_types:read', 'bookings:read', 'bookings:write', 'analytics:read'], ?object $workspace = null): string
    {
        return app(ApiKeys::class)->create($workspace ?? $this->workspace, $this->owner, 'Test', $scopes);
    }

    private function endpoint(array $events = ['booking.created', 'booking.cancelled', 'booking.rescheduled', 'booking.confirmed']): array
    {
        return app(Webhooks::class)->addEndpoint($this->workspace, $this->owner, self::HOOK, $events);
    }

    private function api(string $key): self
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$key]);
    }

    private function bookBody(int $typeId, array $over = []): array
    {
        return $over + ['event_type_id' => $typeId, 'start' => self::TUESDAY_0900_IST, 'name' => 'Ravi', 'email' => 'ravi@example.test', 'timezone' => 'America/New_York'];
    }

    // ---- API keys -----------------------------------------------------------------------------

    public function test_keys_are_stored_as_a_hash_and_need_the_right_scope(): void
    {
        $key = $this->key(['event_types:read']);
        $row = DB::table('cal_api_keys')->sole();
        $this->assertSame(hash('sha256', $key), $row->key_hash);
        $this->assertStringNotContainsString(substr($key, 16), json_encode($row));

        $this->getJson('/api/v1/event-types')->assertStatus(401);
        $this->api('cal_abcdefghij_'.Str::random(40))->getJson('/api/v1/event-types')->assertStatus(401);
        $ok = $this->api($key)->getJson('/api/v1/event-types')->assertOk();
        $this->assertStringContainsString('no-store', $ok->headers->get('Cache-Control'));
        $this->api($key)->getJson('/api/v1/bookings')->assertStatus(403)->assertJsonPath('message', 'This API key does not have the "bookings:read" right.');

        app(ApiKeys::class)->revoke($this->workspace, $row->id);
        $this->api($key)->getJson('/api/v1/event-types')->assertStatus(401);
    }

    public function test_the_plan_and_the_creators_role_gate_every_key(): void
    {
        $key = $this->key();
        $this->enableApi($this->workspace, false);
        $this->api($key)->getJson('/api/v1/event-types')->assertStatus(403);
        $this->enableApi($this->workspace);

        // An admin's key stops working when they are no longer an admin.
        $admin = $this->user('Dev', 'dev@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $admin->id, 'role' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $adminKey = app(ApiKeys::class)->create($this->workspace, $admin, 'Dev', ['event_types:read']);
        $this->api($adminKey)->getJson('/api/v1/event-types')->assertOk();
        DB::table('workspace_memberships')->where('user_id', $admin->id)->update(['role' => 'member']);
        $this->api($adminKey)->getJson('/api/v1/event-types')->assertStatus(401);
    }

    public function test_each_key_is_limited_to_120_requests_a_minute(): void
    {
        $key = $this->key(['event_types:read']);
        for ($i = 0; $i < ApiKeys::PER_MINUTE; $i++) {
            $this->api($key)->getJson('/api/v1/event-types')->assertOk();
        }
        $this->api($key)->getJson('/api/v1/event-types')->assertStatus(429)->assertHeader('Retry-After');
    }

    // ---- Booking API --------------------------------------------------------------------------

    public function test_a_key_lists_free_times_and_books_safely_once(): void
    {
        Queue::fake();
        $type = $this->eventType(['durations' => [30, 60]]);
        $key = $this->key();

        $this->api($key)->getJson('/api/v1/event-types')->assertOk()->assertJsonPath('data.0.id', $type->id)->assertJsonPath('data.0.durations', [30, 60]);
        $slots = $this->api($key)->getJson("/api/v1/event-types/{$type->id}/slots?from=2027-01-05&days=1&timezone=Asia/Kolkata&duration=60")->assertOk()->json('data');
        $this->assertSame(self::TUESDAY_0900_IST, $slots[0]['start']);
        $this->api($key)->getJson("/api/v1/event-types/{$type->id}/slots?from=2027-01-05&duration=45")->assertStatus(422);

        $this->api($key)->postJson('/api/v1/bookings', $this->bookBody($type->id))->assertStatus(422);
        $idem = (string) Str::uuid();
        $first = $this->api($key)->withHeaders(['Idempotency-Key' => $idem])->postJson('/api/v1/bookings', $this->bookBody($type->id))->assertCreated();
        $uid = $first->json('data.id');
        $this->assertStringContainsString('/booking/', $first->json('data.manage_url'));
        $this->assertArrayNotHasKey('manage_key', $first->json('data.attendees.0'));
        // A retry with the same key gets the same booking back.
        $this->api($key)->withHeaders(['Idempotency-Key' => $idem])->postJson('/api/v1/bookings', $this->bookBody($type->id))->assertOk()->assertJsonPath('data.id', $uid);
        $this->assertSame(1, Booking::count());
        // A new request for the taken time is refused.
        $this->api($key)->withHeaders(['Idempotency-Key' => (string) Str::uuid()])->postJson('/api/v1/bookings', $this->bookBody($type->id, ['email' => 'other@example.test']))->assertStatus(409);
        // A time that was never offered is refused too.
        $this->api($key)->withHeaders(['Idempotency-Key' => (string) Str::uuid()])->postJson('/api/v1/bookings', $this->bookBody($type->id, ['start' => '2027-01-05T03:37:00Z']))->assertStatus(409);

        $this->api($key)->getJson('/api/v1/bookings?status=confirmed')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $uid);
        $this->api($key)->postJson("/api/v1/bookings/{$uid}/reschedule", ['start' => '2027-01-05T05:30:00Z'])->assertOk()->assertJsonPath('data.starts_at', '2027-01-05T05:30:00Z');
        $this->api($key)->postJson("/api/v1/bookings/{$uid}/cancel", ['reason' => 'Moved'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(['booked', 'rescheduled', 'cancelled'], Booking::sole()->history()->orderBy('id')->pluck('action')->all());
    }

    public function test_a_key_never_sees_another_workspaces_data(): void
    {
        Queue::fake();
        $type = $this->eventType();
        $booking = app(BookingService::class)->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid())->booking;

        $other = $this->user('Bea', 'bea@example.test');
        $ws = $this->workspaceFor($other, 'Bea Studio', 5);
        $this->enableApi($ws);
        $key = app(ApiKeys::class)->create($ws, $other, 'Bea', array_keys(ApiKeys::SCOPES));

        $this->api($key)->getJson('/api/v1/bookings')->assertOk()->assertJsonPath('meta.total', 0);
        $this->api($key)->getJson("/api/v1/bookings/{$booking->uid}")->assertNotFound();
        $this->api($key)->postJson("/api/v1/bookings/{$booking->uid}/cancel")->assertNotFound();
        $this->api($key)->getJson("/api/v1/event-types/{$type->id}/slots?from=2027-01-05")->assertNotFound();
        $this->api($key)->withHeaders(['Idempotency-Key' => (string) Str::uuid()])->postJson('/api/v1/bookings', $this->bookBody($type->id))->assertNotFound();
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    // ---- Webhooks -----------------------------------------------------------------------------

    public function test_booking_changes_send_signed_webhooks(): void
    {
        $made = $this->endpoint();
        $type = $this->eventType(['requires_approval' => true]);
        $attendee = app(BookingService::class)->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        app(BookingService::class)->approve($attendee->booking, $this->owner);

        $this->assertCount(2, $this->received);
        $r = $this->received[0];
        $this->assertSame(self::HOOK, $r->url());
        $body = $r->body();
        $payload = json_decode($body, true);
        $this->assertSame('booking.created', $payload['type']);
        $this->assertSame('pending', $payload['data']['booking']['status']);
        $this->assertSame('ravi@example.test', $payload['data']['booking']['attendees'][0]['email']);
        $this->assertStringNotContainsString($attendee->manage_key, $body);
        preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $r->header('X-Signature')[0], $m);
        $this->assertSame(hash_hmac('sha256', $m[1].'.'.$body, $made['secret']), $m[2]);
        $this->assertSame('booking.confirmed', json_decode($this->received[1]->body(), true)['type']);
        $this->assertSame(2, DB::table('cal_outgoing_events')->whereNotNull('delivered_at')->count());
    }

    public function test_a_rolled_back_change_sends_nothing(): void
    {
        $this->endpoint();
        $type = $this->eventType();
        try {
            DB::transaction(function () use ($type) {
                app(BookingService::class)->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, Booking::count());
        $this->assertSame(0, DB::table('cal_outgoing_events')->count());
        $this->assertCount(0, $this->received);
    }

    public function test_failures_retry_on_schedule_then_switch_the_address_off_and_tell_the_owner(): void
    {
        $this->answer = 500;
        $this->endpoint();
        $type = $this->eventType();
        app(BookingService::class)->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        $event = DB::table('cal_outgoing_events')->sole();
        $this->assertSame(1, $event->attempts);
        $this->assertSame('The address answered 500.', $event->last_error);
        $this->assertEquals(now()->addMinute(), \Illuminate\Support\Carbon::parse($event->next_attempt_at));

        foreach ([5, 30, 120, 720] as $i => $wait) {
            $this->travel(Webhooks::RETRIES[$i])->minutes();
            $this->artisan('calendar:webhooks')->assertSuccessful();
            $event = DB::table('cal_outgoing_events')->sole();
            $this->assertSame($i + 2, $event->attempts);
            $this->assertEquals(now()->addMinutes($wait), \Illuminate\Support\Carbon::parse($event->next_attempt_at));
        }
        $this->travel(720)->minutes();
        $this->artisan('calendar:webhooks')->assertSuccessful();
        $event = DB::table('cal_outgoing_events')->sole();
        $this->assertSame(6, $event->attempts);
        $this->assertNotNull($event->gave_up_at);
        $endpoint = DB::table('cal_webhook_endpoints')->sole();
        $this->assertFalse((bool) $endpoint->active);
        $this->assertStringContainsString('repeated failures', $endpoint->disabled_reason);
        Mail::assertQueued(CalendarWebhookDisabledMail::class, fn ($m) => $m->hasTo('asha@example.test'));
        Mail::assertQueued(CalendarWebhookDisabledMail::class, 1);

        // Switched off: new bookings record nothing.
        app(BookingService::class)->book($type, null, self::ts('2027-01-05T05:30:00Z') + 86400, 60, $this->person('n@example.test'), (string) Str::uuid());
        $this->assertSame(1, DB::table('cal_outgoing_events')->count());
    }

    public function test_private_addresses_and_redirects_are_refused(): void
    {
        $hooks = app(Webhooks::class);
        foreach (['http://hooks.example.com/x', 'https://127.0.0.1/x', 'https://localhost/x', 'https://user:pw@hooks.example.com/x', 'ftp://hooks.example.com'] as $bad) {
            try {
                $hooks->addEndpoint($this->workspace, $this->owner, $bad, ['booking.created']);
                $this->fail('Accepted '.$bad);
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }
        foreach (['10.1.2.3', '127.0.0.1', '169.254.169.254', '192.168.1.1', '100.64.0.1', '::1', 'fd00::1', 'fe80::1', '::ffff:10.0.0.1', '0.0.0.0'] as $ip) {
            $this->assertTrue(Webhooks::isPrivate($ip), $ip);
        }
        $this->assertFalse(Webhooks::isPrivate('93.184.216.34'));

        // The name resolves to an internal address when sending: refused, nothing is contacted.
        app(Webhooks::class)->addEndpoint($this->workspace, $this->owner, 'https://internal.example.com/hook', ['booking.created']);
        $type = $this->eventType();
        app(BookingService::class)->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        $this->assertCount(0, $this->received);
        $this->assertStringContainsString('private or internal', DB::table('cal_outgoing_events')->sole()->last_error);

        // A redirect is a failure, not followed.
        DB::table('cal_outgoing_events')->delete();
        DB::table('cal_webhook_endpoints')->delete();
        $this->answer = 302;
        $this->endpoint(['booking.cancelled']);
        app(BookingService::class)->cancelByHost(Booking::sole(), $this->owner, null);
        $this->assertSame('Redirects are not followed. Use the final address.', DB::table('cal_outgoing_events')->sole()->last_error);
    }

    // ---- Analytics ----------------------------------------------------------------------------

    public function test_page_views_count_once_a_day_and_skip_bots(): void
    {
        Queue::fake();
        $type = $this->eventType(['slug' => 'intro']);
        $page = BookingPage::create(['workspace_id' => $this->workspace->id, 'slug' => 'asha', 'title' => 'Book Asha']);
        $page->eventTypes()->sync([$type->id => ['position' => 0]]);
        $browser = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Firefox/130.0'];

        $this->withHeaders($browser)->get('/book/asha')->assertOk();
        $this->withHeaders($browser)->get('/book/asha')->assertOk();
        $this->withHeaders($browser)->get('/book/asha/intro')->assertOk();
        $this->withHeaders(['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)'])->get('/book/asha')->assertOk();
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 Safari/17'])->get('/book/asha')->assertOk();
        $this->assertSame(3, DB::table('cal_page_views')->count());
        $this->assertSame(0, DB::table('cal_page_views')->where('visitor', 'like', '%127.0.0.1%')->count());

        app(BookingService::class)->book($type, $page, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        $report = app(\App\Services\Calendar\Insights::class)->report($this->workspace->id, '7', 'page');
        $this->assertSame(2, $report['totals']['views']);
        $this->assertSame(1, $report['totals']['booked']);
        $this->assertSame(50.0, $report['totals']['rate']);
        $this->assertSame('Book Asha', $report['rows'][0]['label']);
    }

    public function test_insights_show_members_only_their_own_meetings(): void
    {
        Queue::fake();
        $member = $this->user('Kiran', 'kiran@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $member->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $this->scheduleFor($member, $this->workspace);
        $mine = $this->eventType(['title' => 'Asha call']);
        $theirs = $this->eventType(['title' => 'Kiran call'], [$member]);
        $svc = app(BookingService::class);
        $svc->book($mine, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person('a@example.test'), (string) Str::uuid());
        $b = $svc->book($theirs, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person('b@example.test'), (string) Str::uuid())->booking;
        $svc->cancelByHost($b, $member, null);

        $this->actingAs($this->owner)->get(route('calendar.insights', ['workspace' => $this->workspace->id, 'group' => 'host']))
            ->assertOk()->assertSee('Asha')->assertSee('Kiran')->assertSee('Page visitors');
        $this->actingAs($member)->get(route('calendar.insights', ['workspace' => $this->workspace->id]))
            ->assertOk()->assertSee('Kiran call')->assertDontSee('Asha call')->assertDontSee('Page visitors')->assertDontSee('API &amp; webhooks', false);
        $this->actingAs($member)->get(route('calendar.developers', ['workspace' => $this->workspace->id]))->assertForbidden();
    }

    // ---- Settings screen ----------------------------------------------------------------------

    public function test_the_owner_manages_keys_and_webhooks_and_secrets_show_once(): void
    {
        $this->actingAs($this->owner);
        $ws = ['workspace' => $this->workspace->id];
        $to = $this->post(route('calendar.developers.keys.store', $ws), ['name' => 'Site', 'scopes' => ['bookings:read', 'nope']])->assertRedirect()->headers->get('Location');
        $row = DB::table('cal_api_keys')->sole();
        $this->assertSame(['bookings:read'], json_decode($row->scopes, true));
        // Background requests in between (the balance refresh) must not use up the one-time reveal.
        $this->get(route('calendar.insights', $ws))->assertOk();
        $this->get(route('calendar.insights', $ws))->assertOk();
        $shown = $this->get($to)->assertOk()->assertSee('Your new key.')->assertSee($row->prefix.'_', false);
        $this->assertStringContainsString('no-store', $shown->headers->get('Cache-Control'));
        preg_match('/id="new-key" value="([^"]+)"/', $shown->getContent(), $m);
        $this->assertSame($row->key_hash, hash('sha256', $m[1]));
        $this->get($to)->assertOk()->assertDontSee('Your new key.');
        // Another signed-in person cannot use the address.
        $to2 = $this->post(route('calendar.developers.keys.store', $ws), ['name' => 'Two', 'scopes' => ['bookings:read']])->headers->get('Location');
        $admin = $this->user('Dev', 'dev@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $admin->id, 'role' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->get($to2)->assertOk()->assertDontSee('Your new key.');
        $this->actingAs($this->owner);

        $this->post(route('calendar.developers.webhooks.store', $ws), ['url' => 'https://127.0.0.1/x', 'events' => ['booking.created']])->assertSessionHasErrors('url');
        $this->post(route('calendar.developers.webhooks.store', $ws), ['url' => self::HOOK, 'events' => ['booking.created']])->assertRedirect();
        $endpoint = DB::table('cal_webhook_endpoints')->sole();
        $this->assertStringStartsWith('whsec_', \Illuminate\Support\Facades\Crypt::decryptString($endpoint->secret));
        $this->assertStringNotContainsString('whsec_', $endpoint->secret);

        $this->post(route('calendar.developers.webhooks.ping', ['id' => $endpoint->id] + $ws))->assertRedirect();
        $this->assertSame('ping', json_decode($this->received[0]->body(), true)['type']);
        $this->patch(route('calendar.developers.webhooks.toggle', ['id' => $endpoint->id] + $ws), ['active' => 0])->assertRedirect();
        $this->assertFalse((bool) DB::table('cal_webhook_endpoints')->value('active'));
        $this->delete(route('calendar.developers.keys.destroy', ['id' => $row->id] + $ws))->assertRedirect();
        $this->assertNotNull(DB::table('cal_api_keys')->where('id', $row->id)->value('revoked_at'));

        $this->enableApi($this->workspace, false);
        $this->post(route('calendar.developers.keys.store', $ws), ['name' => 'X', 'scopes' => ['bookings:read']])->assertForbidden();
        $this->get(route('calendar.developers', $ws))->assertOk()->assertSee('not part of this workspace');
    }
}
