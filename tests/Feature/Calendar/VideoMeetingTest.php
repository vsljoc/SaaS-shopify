<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Jobs\CloseVideoRoom;
use App\Jobs\ProcessVideoEvent;
use App\Mail\CalendarBookingMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\EventType;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarSetup;
use App\Services\Calendar\Video\VideoMeetings;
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
        Http::fake(['live.example.test/*' => Http::response([], 200)]);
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

        $plain = $this->workspaceFor($this->owner, 'No video', 5);
        $this->expectException(ValidationException::class);
        $setup->saveEventType($this->owner, $plain, $form);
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
}
