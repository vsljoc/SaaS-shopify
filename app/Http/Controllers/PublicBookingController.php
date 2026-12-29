<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PublicBookingRequest;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Clock;
use App\Services\Calendar\Insights;
use App\Services\Calendar\SlotCalendar;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** The public booking page: no sign-in. */
final class PublicBookingController extends Controller
{
    public function __construct(private readonly SlotCalendar $calendar, private readonly BookingService $bookings, private readonly Insights $insights) {}

    private function findPage(string $slug): BookingPage
    {
        return BookingPage::query()->where(['slug' => $slug, 'is_active' => true])->firstOrFail();
    }

    /** Hidden types still open from a direct link; inactive ones never do. */
    private function findType(BookingPage $page, string $slug): EventType
    {
        return EventType::query()->where(['workspace_id' => $page->workspace_id, 'slug' => $slug, 'is_active' => true])->firstOrFail();
    }

    public function page(Request $r, string $page): View
    {
        $page = $this->findPage($page);
        $this->insights->recordView($r, $page);

        return view('book.page', [
            'page' => $page,
            'types' => $page->eventTypes()->where('is_active', true)->where('is_hidden', false)->get(),
        ]);
    }

    public function event(Request $r, string $page, string $type): View
    {
        $page = $this->findPage($page);
        $type = $this->findType($page, $type);
        $this->insights->recordView($r, $page, $type);
        $q = $r->validate([
            'tz' => ['nullable', 'string', 'max:64'],
            'duration' => ['nullable', 'integer'],
            'week' => ['nullable', 'integer', 'min:0', 'max:60'],
            'start' => ['nullable', 'date_format:Y-m-d\TH:i:s\Z'],
        ]);
        $given = Clock::canonicalZone($q['tz'] ?? null);
        $tzGiven = $given !== null;
        $tz = $given ?? $this->calendar->hostTimezone($type);
        $zones = DateTimeZone::listIdentifiers();
        if (! in_array($tz, $zones, true)) {
            array_unshift($zones, $tz);
        }
        $minutes = in_array((int) ($q['duration'] ?? 0), $type->durations, true) ? (int) $q['duration'] : $type->defaultDuration();
        $start = $q['start'] ?? null;
        $week = isset($q['week']) ? (int) $q['week'] : ($start ? $this->weekOf($start, $tz) : 0);
        $calendar = $this->calendar->week($type, $tz, $minutes, $week);
        $offered = $start ? collect($calendar['days'])->flatten(1)->firstWhere('start', $start) : null;

        return view('book.event', [
            'page' => $page, 'type' => $type, 'tz' => $tz, 'tzGiven' => $tzGiven, 'minutes' => $minutes,
            'calendar' => $calendar, 'start' => $offered ? $start : null, 'startGone' => $start && ! $offered,
            'selected' => $offered ? Carbon::parse($start)->setTimezone($tz) : null, 'seatsLeft' => $offered['seatsLeft'] ?? null,
            'zones' => $zones,
        ]);
    }

    public function store(PublicBookingRequest $r, string $page, string $type): RedirectResponse
    {
        $page = $this->findPage($page);
        $type = $this->findType($page, $type);
        $data = $r->validated();
        $data['tz'] = Clock::canonicalZone($data['tz']) ?? 'UTC';
        try {
            $attendee = $this->bookings->book($type, $page, Clock::toTs($data['start']), (int) $data['duration'], [
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'timezone' => $data['tz'], 'answers' => array_filter(['notes' => $data['notes'] ?? null]),
            ], $data['request_id']);
        } catch (CalendarException $e) {
            // Keep what they typed, drop the lost time, and show fresh times for that week.
            return redirect()->route('book.event', ['page' => $page->slug, 'type' => $type->slug, 'tz' => $data['tz'],
                'duration' => $data['duration'], 'week' => $this->weekOf($data['start'], $data['tz'])])
                ->withInput($r->except(['start', 'request_id', 'website']))->withErrors(['start' => $e->getMessage()]);
        }

        if ($attendee->booking->status === \App\Models\Calendar\Booking::AWAITING_PAYMENT) {
            // The time is held; the provider's page takes the money. Only its confirmation books the meeting.
            try {
                return redirect()->away(app(\App\Services\Calendar\Payments\PaidBookings::class)->checkoutUrl($attendee));
            } catch (CalendarException $e) {
                return redirect()->route('booking.manage', $attendee->manage_key)->withErrors(['pay' => $e->getMessage()]);
            }
        }

        return redirect()->route('booking.manage', $attendee->manage_key)->with('just_booked', true);
    }

    /** Which week page (from today, in the visitor's zone) holds a start time. */
    private function weekOf(string $start, string $tz): int
    {
        $today = Carbon::now($tz)->startOfDay();
        $day = Carbon::parse($start)->setTimezone($tz)->startOfDay();

        return max(0, intdiv((int) $today->diffInDays($day, false), 7));
    }
}
