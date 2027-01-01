<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Calendar\Video\JoinRules;
use App\Services\Calendar\Video\LiveKit;
use App\Services\Calendar\Video\VideoMeetings;
use App\Services\Calendar\Video\VideoMinutes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The meeting page at /meet/{key}. The key in the link is the only credential: the host has one, each
 * attendee has their own. Passes come from here after the join rules; host actions are checked here too,
 * never in the browser.
 */
final class MeetingController extends Controller
{
    public function __construct(private readonly LiveKit $livekit, private readonly VideoMeetings $video, private readonly VideoMinutes $minutes) {}

    private function entry(string $key): array
    {
        $found = JoinRules::find($key);
        abort_if($found === null || $found['booking']->room_name === null, 404);

        return $found;
    }

    private function decide(array $found): array
    {
        $decision = JoinRules::decide($found['booking'], $found['attendee'], now()->getTimestamp(), (int) config('livekit.early_minutes'), (int) config('livekit.late_minutes'));
        if (! $decision['ok'] || ! $this->minutes->stops($found['booking'])) {
            return $decision;
        }

        // Guests need not know why; the host can do something about it.
        return ['ok' => false, 'status' => 409, 'message' => $found['attendee'] === null
            ? 'The video minutes of your plan are used up for this month, so this meeting cannot start. Add minutes or take a larger plan, then load this page again.'
            : 'This meeting cannot start right now. Ask the host for another way to talk, or load this page again in a few minutes.'];
    }

    /** Keys stay out of Referer headers and caches; the page may use the camera and microphone. */
    private function harden(Response|JsonResponse $response): Response|JsonResponse
    {
        $response->headers->add([
            'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex',
            'Permissions-Policy' => 'camera=(self), microphone=(self), display-capture=(self), autoplay=(self)',
        ]);

        return $response;
    }

    public function show(string $key): Response
    {
        $found = $this->entry($key);
        $booking = $found['booking'];
        $attendee = $found['attendee'];
        $tz = $attendee?->timezone ?? \App\Models\Calendar\Schedule::query()
            ->where(['workspace_id' => $booking->workspace_id, 'user_id' => $booking->host_id, 'is_default' => true])->value('timezone') ?? 'UTC';

        return $this->harden(response()->view('meet.show', [
            'booking' => $booking, 'attendee' => $attendee, 'key' => $key, 'decision' => $this->decide($found),
            'enabled' => $this->livekit->enabled(), 'tz' => $tz,
            'start' => $booking->starts_at->setTimezone($tz), 'end' => $booking->ends_at->setTimezone($tz),
        ]));
    }

    /** A pass for this room, or the reason there is none (404, 410, 425 with when it opens). */
    public function token(string $key): JsonResponse
    {
        $found = $this->entry($key);
        $decision = $this->decide($found);
        if (! $this->livekit->enabled()) {
            return $this->harden(response()->json(['message' => 'Video meetings are not available right now.'], 503));
        }
        if (! $decision['ok']) {
            return $this->harden(response()->json(array_intersect_key($decision, array_flip(['message', 'opensAt'])), $decision['status']));
        }

        return $this->harden(response()->json([
            'url' => $this->livekit->url(),
            'token' => $this->livekit->joinToken((string) $found['booking']->room_name, $decision['identity'], $decision['name'], $decision['isHost'], $decision['ttl']),
            'identity' => $decision['identity'], 'name' => $decision['name'], 'isHost' => $decision['isHost'],
        ]));
    }

    private function hostOnly(array $found): void
    {
        abort_if($found['attendee'] !== null, 403, 'Only the host can do this.');
    }

    public function end(string $key): JsonResponse
    {
        $found = $this->entry($key);
        $this->hostOnly($found);
        if (! $this->video->endForEveryone($found['booking'])) {
            return $this->harden(response()->json(['message' => 'The video server did not answer. Try again.'], 502));
        }

        return $this->harden(response()->json(['ok' => true]));
    }

    public function remove(Request $r, string $key): JsonResponse
    {
        $found = $this->entry($key);
        $this->hostOnly($found);
        $identity = (string) $r->validate(['identity' => ['required', 'string', 'regex:/^guest-\d+$/']])['identity'];
        $attendee = $found['booking']->attendees()->whereKey((int) substr($identity, 6))->first();
        abort_if($attendee === null, 404);
        $this->video->remove($found['booking'], $attendee);

        return $this->harden(response()->json(['ok' => true]));
    }
}
