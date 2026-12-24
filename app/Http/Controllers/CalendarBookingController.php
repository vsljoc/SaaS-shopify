<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Booking;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\CalendarException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CalendarBookingController extends Controller
{
    public const VIEWS = ['upcoming' => 'Upcoming', 'pending' => 'Needs approval', 'past' => 'Past', 'cancelled' => 'Cancelled'];

    public function __construct(private readonly CalendarAccess $access, private readonly BookingService $bookings) {}

    public function index(Request $r): View
    {
        $r->validate(['workspace' => ['nullable', 'uuid'], 'view' => ['nullable', 'in:'.implode(',', array_keys(self::VIEWS))]]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        $manage = $this->access->canManage($r->user(), $workspace);
        $view = $r->input('view', 'upcoming');
        $scope = fn () => Booking::query()->where('workspace_id', $workspace->id)
            ->when(! $manage, fn ($q) => $q->where('host_id', $r->user()->id));
        $query = $scope()->with(['host:id,name', 'activeAttendees:id,booking_id,name,email']);
        match ($view) {
            'upcoming' => $query->whereIn('status', Booking::BLOCKING)->where('ends_at', '>=', now())->orderBy('starts_at'),
            'pending' => $query->where('status', Booking::PENDING)->orderBy('starts_at'),
            'past' => $query->where(fn ($q) => $q->whereIn('status', [Booking::COMPLETED, Booking::NO_SHOW])
                ->orWhere(fn ($q) => $q->where('status', Booking::CONFIRMED)->where('ends_at', '<', now())))->orderByDesc('starts_at'),
            'cancelled' => $query->where('status', Booking::CANCELLED)->orderByDesc('starts_at'),
        };

        return view('calendar.bookings', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()), 'manage' => $manage,
            'view' => $view, 'bookings' => $query->paginate(25)->withQueryString(),
            'pendingCount' => $scope()->where('status', Booking::PENDING)->count(),
            'timezone' => $this->viewerTimezone($r, $workspace),
        ]);
    }

    public function show(Request $r, Booking $booking): View
    {
        $workspace = $this->authorizeBooking($r, $booking);

        return view('calendar.booking', [
            'workspace' => $workspace, 'booking' => $booking->load(['host:id,name,email', 'attendees', 'history', 'eventType:id,title,kind,seats']),
            'timezone' => $this->viewerTimezone($r, $workspace),
            // The host link opens the room as this host; anyone else using it would replace them.
            'canHost' => (int) $r->user()->id === (int) $booking->host_id,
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
