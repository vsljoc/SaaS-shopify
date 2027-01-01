<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Jobs\CloseVideoRoom;
use App\Jobs\ProcessVideoEvent;
use App\Mail\CalendarBookingMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\EventType;
use App\Services\Attention;
use App\Services\Billing\UsageMeter;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarSetup;
use App\Services\Calendar\Video\VideoMeetings;
use App\Services\Calendar\Video\VideoMinutes;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VideoMeetingTest extends CalendarTestCase
{
    private const SECRET = 'test-livekit-secret-that-is-long-enough-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config(['livekit.url' => 'wss://live.example.test', 'livekit.api_url' => 'https://live.example.test', 'livekit.key' => 'cal_test',
            'livekit.secret' => self::SECRET, 'livekit.room_prefix' => 'caltest', 'livekit.webhooks' => true]);
        Http::fake(['live.example.test/*' => fn (HttpRequest $r) => match (true) {
            ! str_ends_with($r->url(), '/ListRooms') => Http::response([], 200),
            $this->inRooms === null => Http::response([], 500),
            default => Http::response(['rooms' => array_map(fn (string $name): array => ['name' => $name, 'num_participants' => $this->inRooms[$name]], array_keys($this->inRooms))]),
        }]);
        $this->enableVideo($this->workspace);
    }

    private function enableVideo(object $workspace): void
    {
        $plan = DB::table('billing_subscriptions')->where('workspace_id', $workspace->id)->value('plan_id');
        DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => VideoMeetings::FEATURE, 'enabled' => true, 'limit_quantity' => null]);
    }

    /** A confirmed video booking for Tuesday 09:00 India time (03:30 UTC), 60 minutes. */
    private function videoBooking(array $over = []): BookingAttendee
    {
        Queue::fake();
        $type = $this->eventType($over + ['location' => EventType::LOCATION_VIDEO, 'location_details' => null]);

        return app(BookingService::class)->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
    }

    private function at(string $iso): void
    {
        Carbon::setTestNow(Carbon::parse($iso));
    }

    private function claims(string $jwt): array
    {
        // Check the pass at the test's "now", not the machine's.
        JWT::$timestamp = Carbon::now()->getTimestamp();
        try {
            return json_decode(json_encode(JWT::decode($jwt, new Key(self::SECRET, 'HS256'))), true);
        } finally {
            JWT::$timestamp = null;
        }
    }

    private function signedWebhook(array $event, ?string $body = null): array
    {
        $raw = json_encode($event);
        $jwt = JWT::encode(['iss' => 'cal_test', 'nbf' => time() - 10, 'exp' => time() + 300, 'sha256' => base64_encode(hash('sha256', $raw, true))], self::SECRET, 'HS256');

        return [$body ?? $raw, $jwt];
    }

    private function postWebhook(string $raw, string $jwt)
    {
        return $this->call('POST', '/webhooks/livekit', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt, 'CONTENT_TYPE' => 'application/webhook+json'], $raw);
    }

    public function test_a_video_booking_gets_a_random_room_and_a_key_for_each_person(): void
    {
        $attendee = $this->videoBooking();
        $booking = $attendee->booking->fresh();

        $this->assertMatchesRegularExpression('/^caltest-[a-f0-9]{24}$/', $booking->room_name);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $booking->host_join_key);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $attendee->fresh()->join_key);
        $this->assertNotSame($booking->host_join_key, $attendee->fresh()->join_key);
        $this->assertArrayNotHasKey('host_join_key', $booking->toArray());
        $this->assertArrayNotHasKey('join_key', $attendee->fresh()->toArray());
    }

    public function test_the_join_window_opens_ten_minutes_early_and_closes_thirty_minutes_after(): void
    {
        $key = $this->videoBooking()->fresh()->join_key;

        $this->at('2027-01-05T03:19:00Z');
        $this->postJson(route('meet.token', $key))->assertStatus(425)->assertJsonPath('opensAt', self::ts('2027-01-05T03:20:00Z'));
        $this->at('2027-01-05T03:20:00Z');
        $this->postJson(route('meet.token', $key))->assertOk();
        $this->at('2027-01-05T05:00:00Z');
        $this->postJson(route('meet.token', $key))->assertOk();
        $this->at('2027-01-05T05:01:00Z');
        $this->postJson(route('meet.token', $key))->assertStatus(410)->assertJsonPath('message', 'This meeting has ended.');
    }

    public function test_a_guest_pass_cannot_manage_the_room_but_the_host_pass_can(): void
    {
        $attendee = $this->videoBooking()->fresh();
        $booking = $attendee->booking;
        $this->at('2027-01-05T03:30:00Z');

        $guest = $this->postJson(route('meet.token', $attendee->join_key))->assertOk()->json();
        $claims = $this->claims($guest['token']);
        $this->assertSame('guest-'.$attendee->id, $claims['sub']);
        $this->assertSame($booking->room_name, $claims['video']['room']);
        $this->assertArrayNotHasKey('roomAdmin', $claims['video']);
        // Valid until 30 minutes after the end, so a dropped connection can rejoin.
        $this->assertSame(self::ts('2027-01-05T05:00:00Z'), $claims['exp']);

        $host = $this->postJson(route('meet.token', $booking->host_join_key))->assertOk()->json();
        $this->assertSame('host-'.$this->owner->id, $this->claims($host['token'])['sub']);
        $this->assertTrue($this->claims($host['token'])['video']['roomAdmin']);
        $this->assertTrue($host['isHost']);
    }

    public function test_the_secret_never_reaches_the_page_and_the_key_stays_out_of_referrers(): void
    {
        $attendee = $this->videoBooking()->fresh();
        $this->at('2027-01-05T03:30:00Z');

        $page = $this->get(route('meet.show', $attendee->join_key))->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('Join meeting');
        $this->assertStringContainsString('camera=(self)', (string) $page->headers->get('Permissions-Policy'));
        $this->assertStringNotContainsString(self::SECRET, $page->getContent());
        $this->assertStringNotContainsString(self::SECRET, $this->postJson(route('meet.token', $attendee->join_key))->getContent());
    }

    public function test_unknown_keys_cancelled_meetings_and_pending_requests_get_no_pass(): void
    {
        $this->post('/meet/'.str_repeat('a', 48).'/token')->assertNotFound();

        $attendee = $this->videoBooking(['requires_approval' => true])->fresh();
        $this->at('2027-01-05T03:30:00Z');
        $this->postJson(route('meet.token', $attendee->join_key))->assertStatus(410)->assertJsonPath('message', 'This meeting is not active.');
    }

    public function test_when_video_is_switched_off_the_page_says_so_and_gives_no_pass(): void
    {
        $attendee = $this->videoBooking()->fresh();
        config(['livekit.secret' => null]);
        $this->at('2027-01-05T03:30:00Z');

        $this->get(route('meet.show', $attendee->join_key))->assertOk()->assertSee('not available right now');
        $this->postJson(route('meet.token', $attendee->join_key))->assertStatus(503);
    }

    public function test_only_the_host_can_end_or_remove_and_a_removed_guest_cannot_come_back(): void
    {
        $attendee = $this->videoBooking()->fresh();
        $booking = $attendee->booking;
        $this->at('2027-01-05T03:35:00Z');

        $this->postJson(route('meet.end', $attendee->join_key))->assertForbidden();
        $this->postJson(route('meet.remove', $attendee->join_key), ['identity' => 'guest-'.$attendee->id])->assertForbidden();

        $this->postJson(route('meet.remove', $booking->host_join_key), ['identity' => 'guest-'.$attendee->id])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/twirp/livekit.RoomService/RemoveParticipant') && $r['identity'] === 'guest-'.$attendee->id);
        $this->postJson(route('meet.token', $attendee->join_key))->assertStatus(410);
    }

    public function test_ending_for_everyone_closes_the_room_and_completes_the_meeting(): void
    {
        $attendee = $this->videoBooking()->fresh();
        $booking = $attendee->booking;
        $this->at('2027-01-05T03:45:00Z');

        $this->postJson(route('meet.end', $booking->host_join_key))->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/DeleteRoom') && $r['room'] === $booking->room_name);
        $fresh = $booking->fresh();
        $this->assertSame(Booking::COMPLETED, $fresh->status);
        $this->assertNotNull($fresh->room_closed_at);
        $this->postJson(route('meet.token', $attendee->join_key))->assertStatus(410)->assertJsonPath('message', 'This meeting has ended.');
    }

    public function test_cancelling_closes_the_room_after_commit(): void
    {
        $attendee = $this->videoBooking()->fresh();
        app(BookingService::class)->cancelByHost($attendee->booking, $this->owner, null);
        Queue::assertPushed(CloseVideoRoom::class, fn ($job) => $job->bookingId === $attendee->booking_id && $job->onlyAttendeeId === null);

        (new CloseVideoRoom($attendee->booking_id))->handle(app(\App\Services\Calendar\Video\LiveKit::class));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/DeleteRoom'));
        $this->assertNotNull($attendee->booking->fresh()->room_closed_at);
    }

    public function test_one_webinar_attendee_cancelling_only_removes_that_person(): void
    {
        Queue::fake();
        $type = $this->eventType(['location' => EventType::LOCATION_VIDEO, 'location_details' => null, 'kind' => 'group', 'seats' => 5]);
        $service = app(BookingService::class);
        $a = $service->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person('a@example.test', 'A'), (string) Str::uuid());
        $service->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person('b@example.test', 'B'), (string) Str::uuid());

        $service->cancelByAttendee($a->fresh(), null);
        Queue::assertPushed(CloseVideoRoom::class, fn ($job) => $job->onlyAttendeeId === $a->id);
        $this->assertSame(Booking::CONFIRMED, $a->booking->fresh()->status);
    }

    public function test_webhooks_need_our_key_and_the_hash_of_the_exact_body(): void
    {
        Queue::fake();
        $event = ['id' => 'EV_1', 'event' => 'participant_joined', 'room' => ['name' => 'caltest-x'], 'participant' => ['identity' => 'guest-1']];
        [$raw, $jwt] = $this->signedWebhook($event);

        $this->postWebhook($raw, $jwt)->assertOk();
        Queue::assertPushed(ProcessVideoEvent::class, 1);

        // Changed body, same signature: refused.
        $this->postWebhook(str_replace('guest-1', 'guest-2', $raw), $jwt)->assertStatus(401);
        // A participant's join pass is signed with the same secret but has no body hash: refused.
        $pass = JWT::encode(['iss' => 'cal_test', 'sub' => 'guest-1', 'exp' => time() + 60, 'video' => ['roomJoin' => true]], self::SECRET, 'HS256');
        $this->postWebhook($raw, $pass)->assertStatus(401);
        Queue::assertPushed(ProcessVideoEvent::class, 1);

        config(['livekit.webhooks' => false]);
        $this->postWebhook($raw, $jwt)->assertNotFound();
    }

    /** Tests skip CSRF checks, so check the routes themselves: servers calling in have no CSRF token. */
    public function test_server_to_server_webhooks_skip_both_csrf_checks(): void
    {
        foreach (['livekit.webhook', 'platform.webhooks.receive'] as $name) {
            $excluded = \Illuminate\Support\Facades\Route::getRoutes()->getByName($name)->excludedMiddleware();
            $this->assertContains(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, $excluded, $name);
            $this->assertContains(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, $excluded, $name);
        }
    }

    public function test_attendance_from_events_decides_the_outcome_after_the_end(): void
    {
        $attendee = $this->videoBooking()->fresh();
        $booking = $attendee->booking;
        $video = app(VideoMeetings::class);
        $room = ['name' => $booking->room_name];

        $video->handle(['id' => 'E1', 'event' => 'participant_joined', 'room' => $room, 'participant' => ['identity' => 'host-'.$this->owner->id], 'createdAt' => self::ts('2027-01-05T03:29:00Z')]);
        $video->handle(['id' => 'E2', 'event' => 'participant_joined', 'room' => $room, 'participant' => ['identity' => 'guest-'.$attendee->id], 'createdAt' => self::ts('2027-01-05T03:31:00Z')]);
        $video->handle(['id' => 'E3', 'event' => 'participant_left', 'room' => $room, 'participant' => ['identity' => 'guest-'.$attendee->id], 'createdAt' => self::ts('2027-01-05T04:01:00Z')]);
        // A repeated event is ignored.
        $video->handle(['id' => 'E3', 'event' => 'participant_left', 'room' => $room, 'participant' => ['identity' => 'guest-'.$attendee->id], 'createdAt' => self::ts('2027-01-05T04:20:00Z')]);
        $this->assertSame(1800, $attendee->fresh()->seconds_in_meeting);

        // Before the end, a finished room changes nothing: people may come back.
        $this->at('2027-01-05T04:10:00Z');
        $video->handle(['id' => 'E4', 'event' => 'room_finished', 'room' => $room]);
        $this->assertSame(Booking::CONFIRMED, $booking->fresh()->status);

        $this->at('2027-01-05T04:40:00Z');
        $video->handle(['id' => 'E5', 'event' => 'room_finished', 'room' => $room]);
        $this->assertSame(Booking::COMPLETED, $booking->fresh()->status);
    }

    public function test_only_the_host_showing_up_is_a_no_show_and_nobody_is_left_to_the_host(): void
    {
        $video = app(VideoMeetings::class);
        $first = $this->videoBooking()->fresh()->booking;
        $video->handle(['id' => 'H1', 'event' => 'participant_joined', 'room' => ['name' => $first->room_name], 'participant' => ['identity' => 'host-'.$this->owner->id]]);

        $second = app(BookingService::class)->book($this->eventType(['location' => EventType::LOCATION_VIDEO, 'location_details' => null]), null,
            self::ts('2027-01-05T05:30:00Z'), 60, $this->person('z@example.test'), (string) Str::uuid())->booking;

        $this->at('2027-01-05T07:00:00Z');
        $this->assertSame(Booking::NO_SHOW, $video->settle($first));
        $this->assertNull($video->settle($second));
        $this->assertSame(Booking::CONFIRMED, $second->fresh()->status);
    }

    public function test_choosing_video_needs_the_plan(): void
    {
        $setup = app(CalendarSetup::class);
        $form = ['title' => 'Video call', 'kind' => 'one_on_one', 'durations' => '30', 'location' => EventType::LOCATION_VIDEO, 'min_notice_minutes' => 0,
            'max_advance_days' => 30, 'buffer_before' => 0, 'buffer_after' => 0, 'max_reschedules' => 1, 'hosts' => [$this->owner->id], 'is_active' => true];

        $type = $setup->saveEventType($this->owner, $this->workspace, $form);
        $this->assertSame(EventType::LOCATION_VIDEO, $type->location);
        $this->assertNull($type->location_details);

        $sol = $this->user('Sol', 'sol@example.test');
        $plain = $this->workspaceFor($sol, 'No video', 5);
        $this->expectException(ValidationException::class);
        $setup->saveEventType($sol, $plain, ['hosts' => [$sol->id]] + $form);
    }

    public function test_emails_carry_each_persons_own_link(): void
    {
        $attendee = $this->videoBooking()->fresh();
        $booking = $attendee->booking;

        $guest = (new CalendarBookingMail($booking, 'created', 'attendee', $attendee, 'Asia/Kolkata'))->render();
        $this->assertStringContainsString(route('meet.show', $attendee->join_key), $guest);
        $this->assertStringNotContainsString($booking->host_join_key, $guest);

        $host = (new CalendarBookingMail($booking, 'created', 'host', $attendee, 'Asia/Kolkata'))->render();
        $this->assertStringContainsString(route('meet.show', $booking->host_join_key), $host);
        $this->assertStringNotContainsString($attendee->join_key, $host);
    }

    public function test_the_guest_page_offers_the_join_button_and_the_host_sees_start(): void
    {
        $attendee = $this->videoBooking()->fresh();

        $this->get(route('booking.manage', $attendee->manage_key))->assertOk()->assertSee(route('meet.show', $attendee->join_key));
        $this->actingAs($this->owner)->get(route('calendar.bookings.show', $attendee->booking_id))->assertOk()
            ->assertSee('Start the meeting')->assertSee('Has not joined the video meeting');
    }

    /** What the video server answers when it is asked who is in the meetings; null is no answer. @var array<string, int>|null */
    private ?array $inRooms = [];

    /** One look at the meetings, at this time. @param array<string, int>|null $people by room */
    private function look(string $iso, ?array $people): void
    {
        $this->at($iso);
        $this->inRooms = $people;
        $this->artisan('calendar:video-minutes')->assertSuccessful();
    }

    private function limitMinutes(?int $minutes): void
    {
        DB::table('billing_plan_features')->where('feature_key', VideoMeetings::FEATURE)->update(['limit_quantity' => $minutes]);
    }

    public function test_the_minutes_of_everybody_in_a_meeting_are_counted_once_a_minute(): void
    {
        $room = $this->videoBooking()->fresh()->booking->room_name;
        $minutes = app(VideoMinutes::class);
        $used = fn (): int => $minutes->used($this->workspace->id);

        $this->look('2027-01-05T03:25:00Z', []);
        $this->assertSame(0, $used());
        $this->look('2027-01-05T03:30:00Z', [$room => 2, 'another-app' => 50]);
        $this->assertSame(2, $used());
        $this->look('2027-01-05T03:31:01Z', [$room => 2]);
        $this->assertSame(4, $used());
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/twirp/livekit.RoomService/ListRooms') && $r['names'] === [$room]);
        // Asked again in the same minute: counted once.
        $this->look('2027-01-05T03:31:10Z', [$room => 2]);
        $this->assertSame(4, $used());
        // No answer is not "nobody": the next look adds the time that was missed.
        $this->look('2027-01-05T03:32:01Z', null);
        $this->assertSame(4, $used());
        $this->look('2027-01-05T03:33:01Z', [$room => 1]);
        $this->assertSame(6, $used());
        // After a long break at most five minutes are added.
        $this->look('2027-01-05T03:50:01Z', [$room => 2]);
        $this->assertSame(16, $used());
        // An empty room costs nothing, and its time is not added when somebody comes back.
        $this->look('2027-01-05T03:51:01Z', []);
        $this->look('2027-01-05T03:55:01Z', []);
        $this->look('2027-01-05T03:56:01Z', [$room => 3]);
        $this->assertSame(19, $used());
        // A new month starts at 0.
        $this->at('2027-02-01T00:00:00Z');
        $this->assertSame(0, $used());
    }

    public function test_without_a_video_server_nobody_is_asked_and_nothing_is_counted(): void
    {
        $this->videoBooking();
        config(['livekit.secret' => null]);
        $this->look('2027-01-05T03:30:00Z', []);
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('cal_video_usage')->count());
    }

    public function test_at_the_limit_a_running_meeting_goes_on_and_only_the_next_one_cannot_start(): void
    {
        $this->limitMinutes(60);
        $first = $this->videoBooking()->fresh();
        $second = app(BookingService::class)->book($this->eventType(['location' => EventType::LOCATION_VIDEO, 'location_details' => null]), null,
            self::ts('2027-01-05T05:30:00Z'), 60, $this->person('z@example.test'), (string) Str::uuid())->fresh();
        $alerts = fn (): array => array_column(app(Attention::class)->for($this->owner, collect(), true)['items'], 'text');

        $this->look('2027-01-05T03:30:00Z', [$first->booking->room_name => 2]);
        $this->assertNotContains('Most video minutes of this month are used', $alerts());
        DB::table('cal_video_usage')->update(['minutes' => 59]);
        $this->assertContains('Most video minutes of this month are used', $alerts());
        $this->postJson(route('meet.token', $second->join_key))->assertStatus(425);

        $this->look('2027-01-05T03:31:00Z', [$first->booking->room_name => 2]);
        $this->assertSame(61, app(VideoMinutes::class)->used($this->workspace->id));
        $this->assertContains('Video minutes are used up, so your next video meetings cannot start', $alerts());
        // The first meeting has started: its people can come back, and its page offers to join.
        $this->postJson(route('meet.token', $first->join_key))->assertOk();
        $this->postJson(route('meet.token', $first->booking->host_join_key))->assertOk();
        $this->get(route('meet.show', $first->join_key))->assertOk()->assertSee('Join meeting');

        // The second one cannot start. Only the host reads why, and how to go on.
        $this->at('2027-01-05T05:30:00Z');
        $plans = route('billing.checkout', ['workspace' => $this->workspace->id]);
        $this->postJson(route('meet.token', $second->join_key))->assertStatus(409)->assertJsonMissingPath('token')->assertJsonPath('message', fn (string $m): bool => str_contains($m, 'Ask the host') && ! str_contains($m, 'plan'));
        $this->postJson(route('meet.token', $second->booking->host_join_key))->assertStatus(409)->assertJsonPath('message', fn (string $m): bool => str_contains($m, 'used up for this month'));
        $this->get(route('meet.show', $second->join_key))->assertOk()->assertSee('cannot start right now')->assertDontSee('Join meeting')->assertDontSee($plans);
        $this->get(route('meet.show', $second->booking->host_join_key))->assertOk()->assertSee('used up for this month')->assertSee('Add minutes')->assertSee($plans);

        // The add-on counts at once.
        DB::table('billing_workspace_addons')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $this->workspace->id, 'name' => 'More minutes', 'feature_key' => VideoMeetings::FEATURE, 'amount' => 100,
            'repeats' => true, 'quantity' => 2, 'period_ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(260, app(VideoMinutes::class)->limit($this->workspace->id));
        $this->postJson(route('meet.token', $second->join_key))->assertOk();
        $this->assertNotContains('Video minutes are used up, so your next video meetings cannot start', $alerts());
    }

    public function test_the_used_minutes_start_again_every_month_and_stay_when_a_booking_is_deleted(): void
    {
        (require database_path('migrations/2026_11_30_000003_create_workspace_invitations.php'))->up();
        (require database_path('migrations/2027_01_24_000002_invite_people_to_one_site.php'))->up();
        $this->limitMinutes(10);
        $booking = $this->videoBooking()->fresh()->booking;
        $this->look('2027-01-05T03:30:00Z', [$booking->room_name => 10]);
        $usage = fn (): array => collect(app(UsageMeter::class)->rows($this->workspace->id, DB::table('billing_subscriptions')->where('workspace_id', $this->workspace->id)->value('plan_id')))->flatten(1)->firstWhere('key', VideoMeetings::FEATURE);
        $this->assertSame([10, 10, 100], [$usage()['used'], $usage()['limit'], $usage()['percent']]);
        $this->assertStringContainsString('no new one can start until next month', $usage()['full']);

        $later = app(BookingService::class)->book($this->eventType(['location' => EventType::LOCATION_VIDEO, 'location_details' => null]), null,
            self::ts('2027-02-02T05:30:00Z'), 60, $this->person('z@example.test'), (string) Str::uuid())->fresh();
        $booking->delete();
        $this->assertSame(10, $usage()['used']);

        $this->at('2027-02-02T05:30:00Z');
        $this->postJson(route('meet.token', $later->join_key))->assertOk();
        $this->assertSame([0, null], [$usage()['used'], $usage()['full']]);
    }

    public function test_an_add_on_alone_switches_video_on(): void
    {
        $plain = $this->workspaceFor($this->user('Sol', 'sol@example.test'), 'No video', 5);
        $video = app(VideoMeetings::class);
        $this->assertFalse($video->availableFor($plain->id));
        DB::table('billing_workspace_addons')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $plain->id, 'name' => 'More minutes', 'feature_key' => VideoMeetings::FEATURE, 'amount' => 1000,
            'repeats' => true, 'quantity' => 1, 'period_ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue($video->availableFor($plain->id));
        $this->assertSame(1000, app(VideoMinutes::class)->limit($plain->id));
    }
}
