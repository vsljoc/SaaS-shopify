<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use Illuminate\Mail\Mailable;

/** "Reminder: … tomorrow at 10:00" before the meeting, or "Thank you for your time" after it. */
class CalendarReminderMail extends Mailable
{
    public function __construct(
        public readonly Booking $booking,
        public readonly BookingAttendee $attendee,
        public readonly string $kind,
    ) {}

    public function build(): self
    {
        $zone = $this->attendee->timezone;
        $start = $this->booking->starts_at->setTimezone($zone);
        $today = \Carbon\CarbonImmutable::now($zone)->startOfDay();
        $day = $start->startOfDay();
        $when = match (true) {
            $day->equalTo($today) => 'today',
            $day->equalTo($today->addDay()) => 'tomorrow',
            default => 'on '.$start->format('D j M'),
        };
        $subject = $this->kind === 'thanks' ? 'Thank you for your time' : 'Reminder: '.$this->booking->title.' '.$when.' at '.$start->format('H:i');

        return $this->subject($subject)->view('emails.calendar-reminder', [
            'when' => $when,
            'start' => $start,
            'end' => $this->booking->ends_at->setTimezone($zone),
            'timezone' => $zone,
            'joinUrl' => $this->kind === 'reminder' && $this->booking->room_name && $this->attendee->join_key ? \App\Services\Calendar\OwnAddress::link($this->booking->page, 'meet.show', $this->attendee->join_key) : null,
            'manageUrl' => $this->kind === 'reminder' ? \App\Services\Calendar\OwnAddress::link($this->booking->page, 'booking.manage', $this->attendee->manage_key) : null,
            'bookAgainUrl' => $this->kind === 'thanks' && $this->booking->page && app(\App\Services\ToolSwitches::class)->on('calendar') ? \App\Services\Calendar\OwnAddress::link($this->booking->page, 'book.page', $this->booking->page->slug) : null,
        ]);
    }
}
