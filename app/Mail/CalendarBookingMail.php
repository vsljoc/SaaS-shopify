<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Services\Calendar\Ics;
use Illuminate\Mail\Mailable;

class CalendarBookingMail extends Mailable
{
    public function __construct(
        public readonly Booking $booking,
        public readonly string $kind,
        public readonly string $recipient,
        public readonly ?BookingAttendee $attendee,
        public readonly string $timezone,
    ) {}

    public function build(): self
    {
        $when = $this->booking->starts_at->setTimezone($this->timezone)->format('D j M, H:i');
        $title = $this->booking->title;
        $who = $this->attendee?->name ?? 'A guest';
        $subject = $this->recipient === 'host' ? match ($this->kind) {
            'created' => ($this->booking->status === Booking::PENDING ? 'Approval needed: ' : 'New booking: ').$who.', '.$when,
            'cancelled' => 'Cancelled: '.$title.' on '.$when,
            'rescheduled' => 'Moved: '.$title.' to '.$when,
            'reassigned' => 'You now host: '.$title.', '.$when,
            'unassigned' => 'No longer yours: '.$title.' on '.$when,
            default => 'Update: '.$title,
        } : match ($this->kind) {
            'created' => ($this->booking->status === Booking::PENDING ? 'Request received: ' : 'Confirmed: ').$title.' on '.$when,
            'approved' => 'Confirmed: '.$title.' on '.$when,
            'declined' => 'Not confirmed: '.$title,
            'cancelled' => 'Cancelled: '.$title.' on '.$when,
            'rescheduled' => 'New time: '.$title.' on '.$when,
            'reassigned' => 'New host: '.$title.' on '.$when,
            default => 'Update: '.$title,
        };

        if ($method = $this->calendarMethod()) {
            $this->attachData(Ics::forBooking($this->booking, $this->recipient, $this->attendee, $method, $this->kind === 'unassigned'), 'invite.ics',
                ['mime' => 'text/calendar; charset=UTF-8; method='.$method]);
        }

        $calendar = app(\App\Services\ToolSwitches::class)->on('calendar');

        return $this->subject($subject)->view('emails.calendar-booking', [
            'start' => $this->booking->starts_at->setTimezone($this->timezone),
            'end' => $this->booking->ends_at->setTimezone($this->timezone),
            'manageUrl' => $this->recipient === 'attendee' && $this->attendee ? \App\Services\Calendar\OwnAddress::link($this->booking->page, 'booking.manage', $this->attendee->manage_key) : null,
            'adminUrl' => $calendar && $this->recipient === 'host' && $this->kind !== 'unassigned' ? \App\Services\Calendar\OwnAddress::platform('calendar.bookings.show', ['booking' => $this->booking->id, 'workspace' => $this->booking->workspace_id]) : null,
            // Built-in video: each person gets their own join link; shown only while the meeting can happen.
            'joinUrl' => $this->booking->room_name && $this->booking->status === Booking::CONFIRMED && in_array($this->kind, ['created', 'approved', 'rescheduled', 'reassigned'], true)
                ? \App\Services\Calendar\OwnAddress::link($this->booking->page, 'meet.show', $this->recipient === 'host' ? $this->booking->host_join_key : ($this->attendee?->join_key ?? '')) : null,
            'bookAgainUrl' => $calendar && $this->booking->page ? \App\Services\Calendar\OwnAddress::link($this->booking->page, 'book.page', $this->booking->page->slug) : null,
        ]);
    }

    /**
     * Which calendar file goes with this email, if any. A confirmed meeting gets an invitation; a cancelled one
     * removes it. A request still waiting for approval gets none, so nothing lands in a calendar too early.
     */
    private function calendarMethod(): ?string
    {
        $status = $this->booking->status;
        if ($this->kind === 'unassigned') {
            return 'CANCEL'; // It leaves the old host's calendar; the meeting itself goes on.
        }
        if (in_array($this->kind, ['created', 'approved', 'rescheduled', 'reassigned'], true)) {
            return $status === Booking::CONFIRMED ? 'REQUEST' : null;
        }
        if ($this->kind === 'cancelled') {
            // One guest leaving a group session: only their own entry goes; the host's meeting still stands.
            return $status === Booking::CANCELLED || ($this->recipient === 'attendee' && $this->attendee?->status === BookingAttendee::CANCELLED) ? 'CANCEL' : null;
        }

        return null;
    }
}
