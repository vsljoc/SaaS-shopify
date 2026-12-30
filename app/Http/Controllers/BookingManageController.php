<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\BookingAttendee;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Clock;
use App\Services\Calendar\SlotCalendar;
use App\Services\SiteConnections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * A visitor's own booking, reached only through the random key in their link. Opening a link never
 * changes anything (email scanners open links); only pressing a button does.
 */
final class BookingManageController extends Controller
{
    public function __construct(private readonly BookingService $bookings, private readonly SlotCalendar $calendar) {}

    private function attendee(string $key): BookingAttendee
    {
        return BookingAttendee::query()->where('manage_key', $key)->with(['booking.eventType', 'booking.host:id,name', 'booking.page'])->firstOrFail();
    }

    /** The key is a credential: keep it out of Referer headers and caches. */
    private function private(Response $response): Response
    {
        return $response->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function show(Request $r, string $key): Response
    {
        $attendee = $this->attendee($key);
        $tz = $attendee->timezone;
        $payment = \App\Models\Calendar\BookingPayment::query()->where('attendee_id', $attendee->id)->latest('id')->first();
        $response = $this->private(response()->view('book.manage', [
            'attendee' => $attendee, 'booking' => $attendee->booking, 'key' => $key, 'tz' => $tz, 'payment' => $payment,
            'start' => $attendee->booking->starts_at->setTimezone($tz), 'end' => $attendee->booking->ends_at->setTimezone($tz),
            'fromSite' => SiteConnections::back($r->session()->get(SiteConnections::SESSION_KEY), $attendee->booking->booking_page_id),
        ]));
        // While we wait for the provider's confirmation, the page checks again on its own.
        if ($attendee->booking->status === \App\Models\Calendar\Booking::AWAITING_PAYMENT) {
            $response->header('Refresh', '8');
        }

        return $response;
    }

    /** Opens (or reopens) the payment page for a booking held for payment. Never confirms anything itself. */
    public function pay(string $key): RedirectResponse
    {
        $attendee = $this->attendee($key);
        try {
            return redirect()->away(app(\App\Services\Calendar\Payments\PaidBookings::class)->checkoutUrl($attendee));
        } catch (\App\Services\Calendar\CalendarException $e) {
            return redirect()->route('booking.manage', $key)->withErrors(['pay' => $e->getMessage()]);
        }
    }

    /** "Add to calendar": the same entry as the email invitation, so adding both never makes two. */
    public function calendar(string $key): Response
    {
        $attendee = $this->attendee($key);
        $booking = $attendee->booking->loadMissing('host');
        abort_unless($booking->status === \App\Models\Calendar\Booking::CONFIRMED && $attendee->status === \App\Models\Calendar\BookingAttendee::CONFIRMED, 404);

        return $this->private(response(\App\Services\Calendar\Ics::forBooking($booking, 'attendee', $attendee, 'PUBLISH'), 200, [
            'Content-Type' => \App\Services\Calendar\Ics::MIME,
            'Content-Disposition' => 'attachment; filename="meeting.ics"',
        ]));
    }

    public function cancel(Request $r, string $key): RedirectResponse
    {
        $reason = $r->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;
        try {
            $this->bookings->cancelByAttendee($this->attendee($key), $reason);
        } catch (CalendarException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }

        return redirect()->route('booking.manage', $key)->with('status', 'Your booking is cancelled. A confirmation is on its way to your email.');
    }

    public function reschedule(Request $r, string $key): Response
    {
        $attendee = $this->attendee($key);
        $booking = $attendee->booking;
        abort_if($booking->eventType->isGroup() || ! $booking->isUpcoming(), 404);
        $q = $r->validate(['week' => ['nullable', 'integer', 'min:0', 'max:60'], 'start' => ['nullable', 'date_format:Y-m-d\TH:i:s\Z']]);
        $tz = $attendee->timezone;
        $calendar = $this->calendar->week($booking->eventType, $tz, $booking->minutes(), (int) ($q['week'] ?? 0), $booking->host_id, $booking->id, $booking->page);
        $start = $q['start'] ?? null;
        $offered = $start && collect($calendar['days'])->flatten(1)->contains('start', $start);

        return $this->private(response()->view('book.reschedule', [
            'attendee' => $attendee, 'booking' => $booking, 'key' => $key, 'tz' => $tz, 'calendar' => $calendar,
            'start' => $offered ? $start : null, 'startGone' => $start && ! $offered,
            'selected' => $offered ? Carbon::parse($start)->setTimezone($tz) : null,
            'current' => $booking->starts_at->setTimezone($tz),
            'movesLeft' => max(0, $booking->eventType->max_reschedules - $booking->reschedule_count),
        ]));
    }

    public function rescheduleStore(Request $r, string $key): RedirectResponse
    {
        $attendee = $this->attendee($key);
        $start = $r->validate(['start' => ['required', 'date_format:Y-m-d\TH:i:s\Z']])['start'];
        try {
            $this->bookings->reschedule($attendee->booking, Clock::toTs($start), $attendee);
        } catch (CalendarException $e) {
            return redirect()->route('booking.reschedule', $key)->withErrors(['start' => $e->getMessage()]);
        }

        return redirect()->route('booking.manage', $key)->with('status', 'Moved. Your link stays the same, and the new time is on its way to your email.');
    }
}
