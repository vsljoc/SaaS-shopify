<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PublicBookingRequest;
use App\Services\Ai\ChatBooking;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Clock;
use App\Services\Calendar\Insights;
use App\Services\Calendar\Questions;
use App\Services\Calendar\SlotCalendar;
use App\Services\SiteConnections;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** The public booking page: no sign-in. */
final class PublicBookingController extends Controller
{
    public function __construct(private readonly SlotCalendar $calendar, private readonly BookingService $bookings, private readonly Insights $insights, private readonly SiteConnections $sites) {}

    private function findPage(string $slug): BookingPage
    {
        return BookingPage::query()->where(['slug' => $slug, 'is_active' => true])->firstOrFail();
    }

    /** The site to lead back to, when the visitor came from one. */
    private function fromSite(Request $r, BookingPage $page): ?array
    {
        return SiteConnections::back($r->session()->get(SiteConnections::SESSION_KEY), (int) $page->id);
    }

    /** Hidden types still open from a direct link; inactive ones never do. */
    private function findType(BookingPage $page, string $slug): EventType
    {
        return EventType::query()->where(['workspace_id' => $page->workspace_id, 'slug' => $slug, 'is_active' => true])->firstOrFail();
    }

    /**
     * A link from the chat carries a single-use id. Its name and email move into the session, and the id is
     * taken out of the address so it is not kept in history or shared by accident.
     */
    private function takeHandoff(Request $r, BookingPage $page): ?RedirectResponse
    {
        if (! $r->has('handoff')) {
            return null;
        }
        $handoff = app(ChatBooking::class)->redeem((string) $r->query('handoff'), $page);
        if ($handoff) {
            $r->session()->put(ChatBooking::SESSION_KEY, $handoff);
        }

        return redirect()->to($r->fullUrlWithoutQuery(['handoff']));
    }

    public function page(Request $r, string $page): View|RedirectResponse
    {
        $page = $this->findPage($page);
        if ($redirect = $this->takeHandoff($r, $page)) {
            return $redirect;
        }
        $this->sites->remember($r, $page);
        $this->insights->recordView($r, $page);

        return view('book.page', [
            'page' => $page,
            'types' => $page->eventTypes()->where('is_active', true)->where('is_hidden', false)->get(),
            'fromSite' => $this->fromSite($r, $page),
        ]);
    }

    public function event(Request $r, string $page, string $type): View|RedirectResponse
    {
        $page = $this->findPage($page);
        $type = $this->findType($page, $type);
        if ($redirect = $this->takeHandoff($r, $page)) {
            return $redirect;
        }
        $this->sites->remember($r, $page);
        $this->insights->recordView($r, $page, $type);
        $q = $r->validate([
            'tz' => ['nullable', 'string', 'max:64'],
            'duration' => ['nullable', 'integer'],
            'week' => ['nullable', 'integer', 'min:0', 'max:60'],
            'start' => ['nullable', 'date_format:Y-m-d\TH:i:s\Z'],
        ]);
        $given = Clock::canonicalZone($q['tz'] ?? null);
        $tzGiven = $given !== null;
        $tz = $given ?? $this->calendar->hostTimezone($type, $page);
        $zones = DateTimeZone::listIdentifiers();
        if (! in_array($tz, $zones, true)) {
            array_unshift($zones, $tz);
        }
        $minutes = in_array((int) ($q['duration'] ?? 0), $type->durations, true) ? (int) $q['duration'] : $type->defaultDuration();
        $start = $q['start'] ?? null;
        $week = isset($q['week']) ? (int) $q['week'] : ($start ? $this->weekOf($start, $tz) : 0);
        $calendar = $this->calendar->week($type, $tz, $minutes, $week, page: $page);
        $offered = $start ? collect($calendar['days'])->flatten(1)->firstWhere('start', $start) : null;

        return view('book.event', [
            'page' => $page, 'type' => $type, 'tz' => $tz, 'tzGiven' => $tzGiven, 'minutes' => $minutes,
            'calendar' => $calendar, 'start' => $offered ? $start : null, 'startGone' => $start && ! $offered,
            'selected' => $offered ? Carbon::parse($start)->setTimezone($tz) : null, 'seatsLeft' => $offered['seatsLeft'] ?? null,
            'zones' => $zones,
            'hosts' => $type->hosts()->wherePivot('is_active', true)->orderBy('cal_event_type_hosts.user_id')->pluck('users.name')
                ->take($type->kind === EventType::KIND_ROUND_ROBIN ? 10 : 1),
            'questions' => Questions::of($type),
            'fromSite' => $this->fromSite($r, $page),
            'prefill' => ChatBooking::fromSession($r->session()->get(ChatBooking::SESSION_KEY), $page),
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
                'timezone' => $data['tz'], 'answers' => Questions::answers($type, $data['answers'] ?? [], $data['notes'] ?? null),
            ], $data['request_id']);
        } catch (CalendarException $e) {
            // Keep what they typed, drop the lost time, and show fresh times for that week.
            return redirect()->route('book.event', ['page' => $page->slug, 'type' => $type->slug, 'tz' => $data['tz'],
                'duration' => $data['duration'], 'week' => $this->weekOf($data['start'], $data['tz'])])
                ->withInput($r->except(['start', 'request_id', 'website']))->withErrors(['start' => $e->getMessage()]);
        }

        // Booked from a chat link: say so in the chat, once.
        if ($handoff = ChatBooking::fromSession($r->session()->pull(ChatBooking::SESSION_KEY), $page)) {
            try {
                app(ChatBooking::class)->booked($handoff['chat_id'], $attendee);
            } catch (\Throwable $e) {
                report($e);
            }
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
