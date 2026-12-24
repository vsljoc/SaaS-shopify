<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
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
            default => 'Update: '.$title,
        } : match ($this->kind) {
            'created' => ($this->booking->status === Booking::PENDING ? 'Request received: ' : 'Confirmed: ').$title.' on '.$when,
            'approved' => 'Confirmed: '.$title.' on '.$when,
            'declined' => 'Not confirmed: '.$title,
            'cancelled' => 'Cancelled: '.$title.' on '.$when,
            'rescheduled' => 'New time: '.$title.' on '.$when,
            default => 'Update: '.$title,
        };

        return $this->subject($subject)->view('emails.calendar-booking', [
            'start' => $this->booking->starts_at->setTimezone($this->timezone),
            'end' => $this->booking->ends_at->setTimezone($this->timezone),
            'manageUrl' => $this->recipient === 'attendee' && $this->attendee ? route('booking.manage', $this->attendee->manage_key) : null,
            'adminUrl' => $this->recipient === 'host' ? route('calendar.bookings.show', ['booking' => $this->booking->id, 'workspace' => $this->booking->workspace_id]) : null,
            // Built-in video: each person gets their own join link; shown only while the meeting can happen.
            'joinUrl' => $this->booking->room_name && $this->booking->status === Booking::CONFIRMED && in_array($this->kind, ['created', 'approved', 'rescheduled'], true)
                ? route('meet.show', $this->recipient === 'host' ? $this->booking->host_join_key : ($this->attendee?->join_key ?? '')) : null,
            'bookAgainUrl' => $this->booking->page ? route('book.page', $this->booking->page->slug) : null,
        ]);
    }
}
