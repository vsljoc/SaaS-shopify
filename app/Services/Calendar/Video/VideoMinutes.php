<?php

declare(strict_types=1);

namespace App\Services\Calendar\Video;

use App\Models\Calendar\Booking;
use App\Services\Ai\AiPlans;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The minutes of built-in video meetings a plan includes in a calendar month. Everybody in a meeting counts, because that
 * is what the video server costs: 30 minutes with 2 people are 60.
 *
 * Once a minute the video server is asked how many people are in each meeting. So it works without webhooks, and a
 * browser cannot change what is counted.
 *
 * A meeting that has started always goes on. At the limit only the next one cannot start.
 */
final class VideoMinutes
{
    /** When the server could not be asked for a while, at most this many minutes are counted afterwards. */
    private const LONGEST_GAP = 5;

    private const ROOMS_AT_ONCE = 100;

    public function __construct(private readonly LiveKit $livekit, private readonly AiPlans $plans) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    private function month(): string
    {
        return now()->startOfMonth()->toDateString();
    }

    public function used(string $workspace): int
    {
        return (int) $this->db()->table('cal_video_usage')->where('workspace_id', $workspace)->where('month', $this->month())->sum('minutes');
    }

    /** PHP_INT_MAX is no limit. */
    public function limit(string $workspace): int
    {
        return $this->plans->limit($workspace, VideoMeetings::FEATURE);
    }

    /** Whether this meeting cannot start because the minutes are used up. One that has started is never stopped. */
    public function stops(Booking $booking): bool
    {
        $limit = $this->limit($booking->workspace_id);
        if ($limit === PHP_INT_MAX || $this->used($booking->workspace_id) < $limit) {
            return false;
        }

        return $booking->host_joined_at === null && ! $this->db()->table('cal_video_usage')->where('booking_id', $booking->id)->exists();
    }

    /**
     * Workspaces with video meetings that have used most of their minutes, or all of them.
     *
     * @param  list<string>  $workspaces
     * @return array<string, array{used: int, limit: int}>
     */
    public function running(array $workspaces): array
    {
        $ahead = $this->db()->table('cal_bookings')->whereIn('workspace_id', $workspaces)->whereNotNull('room_name')->whereNull('room_closed_at')
            ->where('status', Booking::CONFIRMED)->whereBetween('ends_at', [now(), now()->endOfMonth()])->distinct()->pluck('workspace_id');
        $low = [];
        foreach ($ahead as $workspace) {
            $limit = $this->limit($workspace);
            $used = $limit === PHP_INT_MAX ? 0 : $this->used($workspace);
            if ($limit !== PHP_INT_MAX && $used >= $limit * 0.8) {
                $low[$workspace] = ['used' => $used, 'limit' => $limit];
            }
        }

        return $low;
    }

    /** Adds the time since the last look for everybody who is in a meeting now. Returns how many people there are. */
    public function count(): int
    {
        if (! $this->livekit->enabled()) {
            return 0;
        }
        $people = 0;
        // A room stays open a little after the last moment to join, until the sweep closes it.
        $open = $this->db()->table('cal_bookings')->whereNotNull('room_name')->whereNull('room_closed_at')
            ->where('starts_at', '<=', now()->addMinutes((int) config('livekit.early_minutes')))
            ->where('ends_at', '>=', now()->subMinutes((int) config('livekit.late_minutes') + 30))
            ->orderBy('id')->get(['id', 'workspace_id', 'room_name']);
        foreach ($open->chunk(self::ROOMS_AT_ONCE) as $rooms) {
            $in = $this->livekit->peopleIn($rooms->pluck('room_name')->values()->all());
            if ($in === null) {
                continue; // No answer: the next look counts this time too.
            }
            foreach ($rooms as $room) {
                $now = $in[$room->room_name] ?? 0;
                $this->add($room, $now);
                $people += $now;
            }
        }

        return $people;
    }

    private function add(object $room, int $people): void
    {
        $at = ['booking_id' => $room->id, 'month' => $this->month()];
        $row = $this->db()->table('cal_video_usage')->where($at)->first();
        if ($row === null) {
            if ($people > 0) {
                $this->db()->table('cal_video_usage')->insertOrIgnore($at + ['workspace_id' => $room->workspace_id, 'minutes' => $people, 'counted_at' => now()]);
            }

            return;
        }
        $minutes = (int) round(Carbon::parse($row->counted_at)->diffInSeconds(now()) / 60);
        if ($minutes < 1) {
            return; // Asked twice in the same minute.
        }
        $this->db()->table('cal_video_usage')->where('id', $row->id)->where('counted_at', $row->counted_at)
            ->update(['minutes' => $row->minutes + $people * min(self::LONGEST_GAP, $minutes), 'counted_at' => now()]);
    }
}
