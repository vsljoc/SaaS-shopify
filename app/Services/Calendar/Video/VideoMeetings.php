<?php

declare(strict_types=1);

namespace App\Services\Calendar\Video;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingHistory;
use App\Models\Calendar\EventType;
use App\Services\Ai\AiPlans;
use App\Services\ToolSwitches;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Built-in video around a booking: offering it, attendance from LiveKit events, and the outcome. */
class VideoMeetings
{
    public const FEATURE = 'calendar.video';

    public function __construct(private readonly LiveKit $livekit, private readonly AiPlans $plans) {}

    public static function newKey(): string
    {
        return bin2hex(random_bytes(24));
    }

    /** Video is offered when the server is configured and the workspace's plan includes it. */
    public function availableFor(string $workspaceId): bool
    {
        return $this->livekit->enabled() && app(ToolSwitches::class)->on('calendar.video') && $this->plans->limit($workspaceId, self::FEATURE) > 0;
    }

    public function isVideo(Booking|EventType $item): bool
    {
        return $item->location === EventType::LOCATION_VIDEO;
    }

    /** Link a person opens to join; null when this booking has no built-in video. */
    public static function joinUrl(?string $key): ?string
    {
        return $key ? route('meet.show', $key) : null;
    }

    /**
     * Apply one verified LiveKit event. Repeats are ignored by event id. Joins and leaves keep attendance;
     * "room finished" after the end time decides the outcome.
     */
    public function handle(array $event): void
    {
        $id = (string) ($event['id'] ?? '');
        $kind = (string) ($event['event'] ?? '');
        $room = (string) ($event['room']['name'] ?? '');
        if ($id === '' || $room === '') {
            return;
        }
        $db = DB::connection(config('tenancy.database.central_connection'));
        $fresh = $db->table('cal_video_events')->insertOrIgnore(['event_id' => $id, 'event' => substr($kind, 0, 40), 'room_name' => substr($room, 0, 64), 'created_at' => now()]);
        if ($fresh === 0) {
            return;
        }
        $booking = Booking::query()->where('room_name', $room)->first();
        if (! $booking) {
            return;
        }
        $at = isset($event['createdAt']) && is_numeric($event['createdAt']) ? Carbon::createFromTimestamp((int) $event['createdAt']) : now();
        $identity = (string) ($event['participant']['identity'] ?? '');
        match ($kind) {
            'participant_joined' => $this->joined($booking, $identity, $at),
            'participant_left' => $this->left($booking, $identity, $at),
            'room_finished' => $this->settle($booking),
            default => null,
        };
    }

    private function attendeeFor(Booking $booking, string $identity): ?BookingAttendee
    {
        if (! preg_match('/^guest-(\d+)$/', $identity, $m)) {
            return null;
        }

        return $booking->attendees()->whereKey((int) $m[1])->first();
    }

    private function joined(Booking $booking, string $identity, Carbon $at): void
    {
        if ($identity === 'host-'.$booking->host_id) {
            $booking->host_joined_at ??= $at;
            $booking->save();

            return;
        }
        $attendee = $this->attendeeFor($booking, $identity);
        if ($attendee) {
            // Keep the first join; a rejoin starts a new stretch of time in the meeting.
            $attendee->forceFill(['joined_at' => $attendee->joined_at ?? $at, 'last_joined_at' => $at, 'left_at' => null])->save();
        }
    }

    private function left(Booking $booking, string $identity, Carbon $at): void
    {
        $attendee = $this->attendeeFor($booking, $identity);
        if (! $attendee || ! $attendee->last_joined_at) {
            return;
        }
        $seconds = max(0, $at->getTimestamp() - $attendee->last_joined_at->getTimestamp());
        $attendee->forceFill(['left_at' => $at, 'last_joined_at' => null, 'seconds_in_meeting' => $attendee->seconds_in_meeting + $seconds])->save();
    }

    /**
     * Decide the outcome once the meeting time is over: host and a guest came → completed; only the host →
     * no-show; nobody → left for the host to decide. Before the end nothing changes: people may come back.
     */
    public function settle(Booking $booking): ?string
    {
        return DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($booking) {
            $booking = Booking::query()->lockForUpdate()->find($booking->id);
            if (! $booking || $booking->status !== Booking::CONFIRMED || $booking->ends_at->isFuture()) {
                return null;
            }
            $guestCame = $booking->attendees()->where('status', BookingAttendee::CONFIRMED)->whereNotNull('joined_at')->exists();
            $outcome = match (true) {
                $booking->host_joined_at !== null && $guestCame => Booking::COMPLETED,
                $booking->host_joined_at !== null => Booking::NO_SHOW,
                default => null,
            };
            if ($outcome) {
                $booking->update(['status' => $outcome]);
                BookingHistory::create(['booking_id' => $booking->id, 'action' => $outcome, 'actor' => 'video', 'details' => ['source' => 'attendance']]);
                app(\App\Services\Calendar\Webhooks::class)->record($booking, $outcome);
            }

            return $outcome;
        });
    }

    /** End for everyone: close the room now, and mark the meeting completed once it has started. */
    public function endForEveryone(Booking $booking): bool
    {
        if (! $this->livekit->endRoom((string) $booking->room_name)) {
            return false;
        }
        DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($booking) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $started = $booking->starts_at->getTimestamp() <= now()->getTimestamp();
            $booking->update(['room_closed_at' => now()] + ($started && $booking->status === Booking::CONFIRMED ? ['status' => Booking::COMPLETED] : []));
            BookingHistory::create(['booking_id' => $booking->id, 'action' => 'video_ended', 'actor' => 'user:'.$booking->host_id]);
        });

        return true;
    }

    /** A host removes someone: their link stops giving passes, then they are taken out of the room. */
    public function remove(Booking $booking, BookingAttendee $attendee): bool
    {
        $attendee->forceFill(['removed_at' => now()])->save();
        BookingHistory::create(['booking_id' => $booking->id, 'action' => 'video_removed', 'actor' => 'user:'.$booking->host_id, 'details' => ['attendee' => $attendee->id]]);

        return $this->livekit->removeParticipant((string) $booking->room_name, 'guest-'.$attendee->id);
    }
}
