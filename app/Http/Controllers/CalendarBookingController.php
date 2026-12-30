<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Booking;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Holiday;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Clock;
use App\Services\Calendar\SlotCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CalendarBookingController extends Controller
{
    public const VIEWS = ['upcoming' => 'Upcoming', 'month' => 'Month', 'pending' => 'Needs approval', 'past' => 'Past', 'cancelled' => 'Cancelled'];

    public function __construct(private readonly CalendarAccess $access, private readonly BookingService $bookings) {}

    public function index(Request $r): View
    {
        $r->validate(['workspace' => ['nullable', 'uuid'], 'view' => ['nullable', 'in:'.implode(',', array_keys(self::VIEWS))], 'month' => ['nullable', 'date_format:Y-m'],
            'q' => ['nullable', 'string', 'max:120'], 'type' => ['nullable', 'integer'], 'host' => ['nullable', 'integer']]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        $manage = $this->access->canManage($r->user(), $workspace);
        $view = $r->input('view', 'upcoming');
        $filters = array_filter(['q' => trim((string) $r->input('q')), 'type' => (int) $r->input('type'), 'host' => $manage ? (int) $r->input('host') : 0]);
        $mine = fn () => Booking::query()->where('workspace_id', $workspace->id)
            ->when(! $manage, fn ($q) => $q->where('host_id', $r->user()->id));
        $scope = fn () => $this->filtered($mine(), $filters);
        $shared = fn () => [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()), 'manage' => $manage, 'view' => $view,
            'filters' => $filters,
            'types' => EventType::query()->where('workspace_id', $workspace->id)->when(! $manage, fn ($q) => $q->whereIn('id', $mine()->select('event_type_id')))->orderBy('title')->pluck('title', 'id'),
            'hosts' => $manage ? $this->access->members($workspace)->pluck('name', 'id') : collect(),
            'pendingCount' => $mine()->where('status', Booking::PENDING)->count(), 'timezone' => $this->viewerTimezone($r, $workspace),
        ];
        if ($view === 'month') {
            return view('calendar.month', ($data = $shared()) + $this->month($r, $workspace, $scope(), $data['timezone']));
        }
        $query = $scope()->with(['host:id,name', 'activeAttendees:id,booking_id,name,email']);
        match ($view) {
            'upcoming' => $query->whereIn('status', Booking::BLOCKING)->where('ends_at', '>=', now())->orderBy('starts_at'),
            'pending' => $query->where('status', Booking::PENDING)->orderBy('starts_at'),
            'past' => $query->where(fn ($q) => $q->whereIn('status', [Booking::COMPLETED, Booking::NO_SHOW])
                ->orWhere(fn ($q) => $q->where('status', Booking::CONFIRMED)->where('ends_at', '<', now())))->orderByDesc('starts_at'),
            // Times nobody paid for are here too, so an owner can see who tried.
            'cancelled' => $query->whereIn('status', [Booking::CANCELLED, Booking::EXPIRED])->orderByDesc('starts_at'),
        };

        return view('calendar.bookings', $shared() + ['bookings' => $query->paginate(25)->withQueryString()]);
    }

    /** Search by guest, title or booking number; every word has to match somewhere. */
    private function filtered(Builder $query, array $filters): Builder
    {
        foreach (array_slice(preg_split('/\s+/u', mb_strtolower($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
            $like = '%'.addcslashes($word, '\\%_').'%';
            $query->where(fn ($q) => $q->whereRaw("lower(cal_bookings.title) like ? escape '\\'", [$like])
                ->when(\Illuminate\Support\Str::isUuid($word), fn ($q) => $q->orWhere('uid', $word))
                ->orWhereHas('attendees', fn ($a) => $a->whereRaw("(lower(name) like ? escape '\\' or email like ? escape '\\' or phone like ? escape '\\')", [$like, $like, $like])));
        }

        return $query->when($filters['type'] ?? null, fn ($q, $id) => $q->where('event_type_id', $id))
            ->when($filters['host'] ?? null, fn ($q, $id) => $q->where('host_id', $id));
    }

    /** Whole weeks, Monday first, that cover one month in the viewer's time zone. Cancelled meetings are left out. */
    private function month(Request $r, object $workspace, Builder $scope, string $tz): array
    {
        $today = Clock::localDate(now()->getTimestamp(), $tz);
        $month = CarbonImmutable::parse(($r->input('month') ?: substr($today, 0, 7)).'-01', 'UTC');
        $first = $month->startOfWeek(CarbonImmutable::MONDAY)->format('Y-m-d');
        $last = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->format('Y-m-d');
        $days = [];
        for ($d = $first; $d <= $last; $d = Clock::addDays($d, 1)) {
            $days[$d] = [];
        }
        $at = fn (string $date) => gmdate('Y-m-d H:i:s', Clock::zonedToUtc($date, '00:00', $tz));
        $bookings = $scope->whereIn('status', [...Booking::BLOCKING, Booking::COMPLETED, Booking::NO_SHOW])
            ->where('starts_at', '>=', $at($first))->where('starts_at', '<', $at(Clock::addDays($last, 1)))
            ->with(['host:id,name', 'activeAttendees:id,booking_id,name'])->orderBy('starts_at')->limit(1000)->get();
        foreach ($bookings as $b) {
            $days[$b->starts_at->setTimezone($tz)->format('Y-m-d')][] = $b;
        }

        return [
            'days' => $days, 'month' => $month, 'today' => $today,
            'daysOff' => Holiday::query()->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id, 'is_enabled' => true])
                ->whereBetween('day', [$first, $last])->get(['day', 'name'])->mapWithKeys(fn ($h) => [substr((string) $h->day, 0, 10) => $h->name]),
        ];
    }

    public function show(Request $r, Booking $booking): View
    {
        $workspace = $this->authorizeBooking($r, $booking);

        return view('calendar.booking', [
            'workspace' => $workspace, 'booking' => $booking->load(['host:id,name,email', 'attendees', 'history', 'eventType:id,title,kind,seats']),
            'timezone' => $this->viewerTimezone($r, $workspace),
            // The host link opens the room as this host; anyone else using it would replace them.
            'canHost' => (int) $r->user()->id === (int) $booking->host_id,
            'canSeeContacts' => $this->access->canManage($r->user(), $workspace),
            'otherHosts' => $this->canReassign($r, $workspace, $booking) ? $this->access->members($workspace)->where('id', '!=', $booking->host_id)->values() : collect(),
        ]);
    }

    public function approve(Request $r, Booking $booking): RedirectResponse
    {
        $this->authorizeBooking($r, $booking);

        return $this->act(fn () => $this->bookings->approve($booking, $r->user()), 'Approved. The guest has been emailed.');
    }

    public function decline(Request $r, Booking $booking): RedirectResponse
    {
        $this->authorizeBooking($r, $booking);
        $reason = $r->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->act(fn () => $this->bookings->decline($booking, $r->user(), $reason), 'Declined. The guest has been told and the time is free again.');
    }

    public function cancel(Request $r, Booking $booking): RedirectResponse
    {
        $this->authorizeBooking($r, $booking);
        $reason = $r->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->act(fn () => $this->bookings->cancelByHost($booking, $r->user(), $reason), 'Cancelled. Everyone booked has been emailed.');
    }

    public function outcome(Request $r, Booking $booking): RedirectResponse
    {
        $this->authorizeBooking($r, $booking);
        $status = $r->validate(['status' => ['required', 'in:'.Booking::COMPLETED.','.Booking::NO_SHOW]])['status'];

        return $this->act(fn () => $this->bookings->markOutcome($booking, $r->user(), $status), 'Marked as '.strtolower(Booking::LABELS[$status]).'.');
    }

    private function canReassign(Request $r, object $workspace, Booking $booking): bool
    {
        return $this->access->canManage($r->user(), $workspace) && ! $booking->eventType->isGroup()
            && in_array($booking->status, [Booking::PENDING, Booking::CONFIRMED], true) && $booking->starts_at->isFuture();
    }

    /** Owners and admins hand a meeting to someone else in the workspace. */
    public function reassign(Request $r, Booking $booking): RedirectResponse
    {
        $workspace = $this->authorizeBooking($r, $booking);
        abort_unless($this->access->canManage($r->user(), $workspace), 403);
        $id = (int) $r->validate(['host' => ['required', 'integer']], ['host.required' => 'Choose who takes the meeting.'])['host'];
        $to = $this->access->members($workspace)->firstWhere('id', $id);
        if (! $to) {
            return back()->withErrors(['host' => 'Choose someone from this workspace.']);
        }

        return $this->act(fn () => $this->bookings->reassign($booking, $to, $r->user()), $to->name.' now hosts this meeting. Everyone has been emailed.');
    }

    /** The host picks a new time. Their own notice time and limits do not apply to them. */
    public function move(Request $r, Booking $booking, SlotCalendar $slots): View
    {
        $workspace = $this->authorizeBooking($r, $booking);
        abort_unless($this->canMove($booking), 404);
        $q = $r->validate(['week' => ['nullable', 'integer', 'min:0', 'max:60'], 'start' => ['nullable', 'date_format:Y-m-d\TH:i:s\Z']]);
        $tz = $this->viewerTimezone($r, $workspace);
        $calendar = $slots->week($booking->eventType, $tz, $booking->minutes(), (int) ($q['week'] ?? 0), $booking->host_id, $booking->id, $booking->page, true);
        $start = $q['start'] ?? null;
        $offered = $start && collect($calendar['days'])->flatten(1)->contains('start', $start);

        return view('calendar.move', [
            'workspace' => $workspace, 'booking' => $booking->load('activeAttendees'), 'timezone' => $tz, 'calendar' => $calendar,
            'start' => $offered ? $start : null, 'startGone' => $start && ! $offered,
            'selected' => $offered ? CarbonImmutable::parse($start)->setTimezone($tz) : null,
        ]);
    }

    public function moveStore(Request $r, Booking $booking): RedirectResponse
    {
        $this->authorizeBooking($r, $booking);
        abort_unless($this->canMove($booking), 404);
        $start = $r->validate(['start' => ['required', 'date_format:Y-m-d\TH:i:s\Z']])['start'];
        try {
            $this->bookings->reschedule($booking, Clock::toTs($start), null, $r->user());
        } catch (CalendarException $e) {
            return redirect()->route('calendar.bookings.move', ['booking' => $booking->id])->withErrors(['booking' => $e->getMessage()]);
        }

        return redirect()->route('calendar.bookings.show', ['booking' => $booking->id])->with('status', 'Moved. The guest has been emailed the new time.');
    }

    private function canMove(Booking $booking): bool
    {
        return ! $booking->eventType->isGroup() && in_array($booking->status, [Booking::PENDING, Booking::CONFIRMED], true) && $booking->ends_at->isFuture();
    }

    private function act(callable $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (CalendarException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }

        return back()->with('status', $done);
    }

    /** Members act only on meetings they host; owners and admins on all. Anyone else gets a 404. */
    private function authorizeBooking(Request $r, Booking $booking): object
    {
        $workspace = $this->access->workspace($r->user(), $booking->workspace_id);
        abort_unless($this->access->canActOn($r->user(), $workspace, $booking), 404);

        return $workspace;
    }

    private function viewerTimezone(Request $r, object $workspace): string
    {
        return Schedule::query()->where(['workspace_id' => $workspace->id, 'user_id' => $r->user()->id, 'is_default' => true])->value('timezone') ?? 'UTC';
    }
}
