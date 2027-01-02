<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Booking;
use App\Models\Calendar\Holiday;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\CalendarSetup;
use App\Services\Calendar\Schedules;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Everyone keeps their own sets of working hours, special dates and days off. */
final class CalendarAvailabilityController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly CalendarSetup $setup, private readonly Schedules $schedules) {}

    private function workspace(Request $r): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);

        return $this->access->workspace($r->user(), $r->input('workspace'));
    }

    public function edit(Request $r): View
    {
        $workspace = $this->workspace($r);
        $wanted = (int) ($r->validate(['schedule' => ['nullable', 'integer']])['schedule'] ?? 0);
        $schedules = $this->schedules->mine($r->user(), $workspace);
        $schedule = $wanted ? ($schedules->firstWhere('id', $wanted) ?? abort(404)) : $this->setup->scheduleFor($r->user(), $workspace);

        return view('calendar.availability', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()),
            'manage' => $this->access->canManage($r->user(), $workspace),
            'schedules' => $schedules, 'schedule' => $schedule, 'uses' => $schedule->exists ? $this->schedules->uses($schedule) : [],
            'dates' => collect($schedule->overrides ?: [])->filter(fn ($v, $d) => $d >= now($schedule->timezone)->format('Y-m-d'))->sortKeys(),
            'holidays' => Holiday::query()->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id])
                ->where('day', '>=', now()->subDay()->format('Y-m-d'))->orderBy('day')->get(),
            // Days with meetings: closing one does not cancel them, so the form says it.
            'bookedDays' => Booking::query()->where('host_id', $r->user()->id)->whereIn('status', Booking::BLOCKING)->where('starts_at', '>=', now())
                ->orderBy('starts_at')->limit(500)->pluck('starts_at')->map(fn ($at) => $at->setTimezone($schedule->timezone)->format('Y-m-d'))->unique()->values()->all(),
            'zones' => DateTimeZone::listIdentifiers(),
            'connections' => \App\Models\Calendar\Connection::query()->whereIn('workspace_id', app(\App\Services\Accounts::class)->parts($workspace->id))->where('user_id', $r->user()->id)->orderBy('provider')->get(),
            'syncProviders' => ($sync = app(\App\Services\Calendar\Sync\CalendarSync::class))->configured(),
            'syncAvailable' => $sync->availableFor($workspace->id), 'meetOn' => app(\App\Services\Calendar\Video\GoogleMeet::class)->on(),
            'feed' => ($feed = DB::connection(config('tenancy.database.central_connection'))->table('cal_calendar_feeds')
                ->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id])->first())
                ? ['url' => CalendarFeedController::url($feed->feed_key), 'used' => $feed->last_used_at] : null,
        ]);
    }

    public function update(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $data = $r->validate(['timezone' => ['required', 'string', 'max:64'], 'days' => ['nullable', 'array'],
            'schedule' => ['nullable', 'integer'], 'name' => ['nullable', 'string', 'min:2', 'max:80']]);
        $schedule = isset($data['schedule']) ? $this->schedules->find($r->user(), $workspace, (int) $data['schedule']) : null;
        DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($r, $workspace, $data, $schedule) {
            $saved = $this->setup->saveSchedule($r->user(), $workspace, $data['timezone'], $data['days'] ?? [], $schedule);
            if (isset($data['name']) && $data['name'] !== $saved->name) {
                $this->schedules->rename($r->user(), $workspace, $saved, $data['name']);
            }
        });

        return back()->with('status', 'Working hours saved. New bookings follow them straight away.');
    }

    public function storeSchedule(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $data = $r->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'copy' => ['nullable', 'integer']]);
        $schedule = $this->schedules->create($r->user(), $workspace, $data['name'], isset($data['copy']) ? (int) $data['copy'] : null);

        return redirect()->route('calendar.availability', ['workspace' => $workspace->id, 'schedule' => $schedule->id])
            ->with('status', '"'.$schedule->name.'" created. Set its hours below, then choose it on a meeting type, a booking page or a chatbot.');
    }

    public function makeDefault(Request $r, int $schedule): RedirectResponse
    {
        $schedule = $this->schedules->makeDefault($r->user(), $this->workspace($r), $schedule);

        return back()->with('status', '"'.$schedule->name.'" is now your default. Meeting types without their own hours use it.');
    }

    public function destroySchedule(Request $r, int $schedule): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $this->schedules->delete($r->user(), $workspace, $schedule);

        return redirect()->route('calendar.availability', ['workspace' => $workspace->id])->with('status', 'Hours deleted.');
    }

    public function storeDate(Request $r, int $schedule): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $data = $r->validate(['date' => ['required', 'date_format:Y-m-d', 'after_or_equal:yesterday', 'before:+3 years'], 'kind' => ['required', 'in:closed,hours'], 'ranges' => ['nullable', 'array']]);
        $this->schedules->saveDate($r->user(), $workspace, $schedule, $data['date'], $data['kind'] === 'closed', $data['ranges'] ?? []);

        return back()->with('status', $data['date'].($data['kind'] === 'closed' ? ' is closed' : ' has its own hours').' now.');
    }

    public function destroyDate(Request $r, int $schedule, string $date): RedirectResponse
    {
        $this->schedules->removeDate($r->user(), $this->workspace($r), $schedule, $date);

        return back()->with('status', $date.' follows the weekly hours again.');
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
