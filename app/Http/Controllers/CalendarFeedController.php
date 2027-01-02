<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\Ics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * A private calendar link per host and workspace. Added once to Google, Outlook or Apple Calendar,
 * it keeps the host's bookings there. The key in the link is the only credential: a new link ends the old one.
 * The feed carries times, titles and guest names, never guest emails or phone numbers.
 */
final class CalendarFeedController extends Controller
{
    public function __construct(private readonly CalendarAccess $access) {}

    private function db()
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public static function url(string $key): string
    {
        return route('calendar.feed', $key);
    }

    /** Make a link, or replace the current one (the old link stops working at once). */
    public function store(Request $r): RedirectResponse
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        $existed = $this->db()->table('cal_calendar_feeds')->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id])->exists();
        $this->db()->table('cal_calendar_feeds')->upsert(
            [['workspace_id' => $workspace->id, 'user_id' => $r->user()->id, 'feed_key' => bin2hex(random_bytes(24)), 'last_used_at' => null, 'created_at' => now(), 'updated_at' => now()]],
            ['workspace_id', 'user_id'], ['feed_key', 'last_used_at', 'updated_at'],
        );

        return back()->withFragment('calendar-feed')->with('status', $existed ? 'New calendar link made. The old link no longer works; add the new one to your calendar app.' : 'Calendar link ready. Add it to your calendar app below.');
    }

    public function destroy(Request $r): RedirectResponse
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        $this->db()->table('cal_calendar_feeds')->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id])->delete();

        return back()->withFragment('calendar-feed')->with('status', 'Calendar link turned off. Calendar apps using it stop updating.');
    }

    /** The feed itself, fetched by calendar apps without signing in. */
    public function show(string $key): Response
    {
        $feed = $this->db()->table('cal_calendar_feeds')->where('feed_key', $key)->first();
        abort_unless($feed, 404);
        $workspace = $this->db()->table('workspaces')->where('id', app(\App\Services\Accounts::class)->current((string) $feed->workspace_id))->first();
        // Someone who left the workspace no longer sees its meetings.
        abort_unless($workspace && $this->access->isMember($workspace, (int) $feed->user_id), 404);

        $bookings = Booking::query()->with(['attendees' => fn ($q) => $q->where('status', BookingAttendee::CONFIRMED)])
            ->where(['workspace_id' => $workspace->id, 'host_id' => $feed->user_id])
            ->whereIn('status', [Booking::PENDING, Booking::CONFIRMED, Booking::COMPLETED])
            ->where('starts_at', '>=', now()->subDays(30))->where('starts_at', '<=', now()->addDays(400))
            ->orderBy('starts_at')->limit(2000)->get();

        $events = $bookings->map(function (Booking $b) {
            $names = $b->attendees->pluck('name')->take(3)->implode(', ').($b->attendees->count() > 3 ? ' +'.($b->attendees->count() - 3) : '');
            $open = route('calendar.bookings.show', ['booking' => $b->id, 'workspace' => $b->workspace_id]);

            return [
                'uid' => $b->uid, 'sequence' => (int) $b->sequence, 'start' => $b->starts_at, 'end' => $b->ends_at,
                'title' => ($b->status === Booking::PENDING ? 'Awaiting approval: ' : '').$b->title.($names !== '' ? ' with '.$names : ''),
                'description' => ($b->room_name ? "Built-in video meeting. Start it from the booking.\n\n" : '').'Open the booking: '.$open,
                'location' => Ics::where($b), 'url' => $open, 'tentative' => $b->status === Booking::PENDING,
            ];
        })->all();

        if (! $feed->last_used_at || now()->diffInMinutes($feed->last_used_at, true) >= 10) {
            $this->db()->table('cal_calendar_feeds')->where('id', $feed->id)->update(['last_used_at' => now()]);
        }

        return response(Ics::calendar('PUBLISH', $events, config('platform.name').' bookings'), 200, [
            'Content-Type' => Ics::MIME,
            'Content-Disposition' => 'inline; filename="bookings.ics"',
            'Cache-Control' => 'private, max-age=300',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
