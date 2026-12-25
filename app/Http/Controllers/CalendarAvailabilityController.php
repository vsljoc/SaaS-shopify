<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Holiday;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\CalendarSetup;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Everyone sets their own working hours and days off. */
final class CalendarAvailabilityController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly CalendarSetup $setup) {}

    private function workspace(Request $r): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);

        return $this->access->workspace($r->user(), $r->input('workspace'));
    }

    public function edit(Request $r): View
    {
        $workspace = $this->workspace($r);

        return view('calendar.availability', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()),
            'manage' => $this->access->canManage($r->user(), $workspace),
            'schedule' => $this->setup->scheduleFor($r->user(), $workspace),
            'holidays' => Holiday::query()->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id])
                ->where('day', '>=', now()->subDay()->format('Y-m-d'))->orderBy('day')->get(),
            'zones' => DateTimeZone::listIdentifiers(),
            'connections' => \App\Models\Calendar\Connection::query()->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id])->orderBy('provider')->get(),
            'syncProviders' => ($sync = app(\App\Services\Calendar\Sync\CalendarSync::class))->configured(),
            'syncAvailable' => $sync->availableFor($workspace->id),
            'feed' => ($feed = \Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'))->table('cal_calendar_feeds')
                ->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id])->first())
                ? ['url' => CalendarFeedController::url($feed->feed_key), 'used' => $feed->last_used_at] : null,
        ]);
    }

    public function update(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $data = $r->validate(['timezone' => ['required', 'string', 'max:64'], 'days' => ['nullable', 'array']]);
        $this->setup->saveSchedule($r->user(), $workspace, $data['timezone'], $data['days'] ?? []);

        return back()->with('status', 'Working hours saved. New bookings follow them straight away.');
    }

    public function addHoliday(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $data = $r->validate(['day' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'name' => ['required', 'string', 'max:80']]);
        $clashes = $this->setup->addHoliday($r->user(), $workspace, $data['day'], $data['name']);
        $message = 'Day off added. Nobody can book you on '.$data['day'].'.';
        if ($clashes > 0) {
            $message .= ' You already have '.$clashes.' '.Str::plural('meeting', $clashes).' that day; move or cancel '.($clashes === 1 ? 'it' : 'them').' from Bookings.';
        }

        return back()->with('status', $message);
    }

    public function removeHoliday(Request $r, int $holiday): RedirectResponse
    {
        $this->setup->removeHoliday($r->user(), $this->workspace($r), $holiday);

        return back()->with('status', 'Day off removed.');
    }
}
