<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\CalendarReminderMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** One reminder to one guest. Already logged; this only sends it, unless the meeting changed meanwhile. */
class SendCalendarReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $bookingId,
        public readonly int $attendeeId,
        public readonly string $kind,
        public readonly int $sequence,
    ) {}

    public function handle(): void
    {
        $booking = Booking::query()->with(['host', 'page'])->find($this->bookingId);
        $attendee = BookingAttendee::query()->find($this->attendeeId);
        if (! $booking || ! $attendee || $attendee->booking_id !== $booking->id || $booking->sequence !== $this->sequence
            || $attendee->status !== BookingAttendee::CONFIRMED || $attendee->removed_at) {
            return;
        }
        $before = str_starts_with($this->kind, 'before:');
        if ($before ? $booking->status !== Booking::CONFIRMED : ! in_array($booking->status, [Booking::CONFIRMED, Booking::COMPLETED], true)) {
            return;
        }
        Mail::to($attendee->email, $attendee->name)->send(new CalendarReminderMail($booking, $attendee, $before ? 'reminder' : 'thanks'));
    }
}
