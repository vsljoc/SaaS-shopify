<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\CalendarBookingMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendCalendarBookingNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $bookingId,
        public readonly string $kind,
        public readonly string $recipient,
        public readonly ?int $attendeeId,
        public readonly int $sequence,
    ) {}

    public function handle(): void
    {
        $booking = Booking::query()->with(['eventType', 'host', 'page'])->find($this->bookingId);
        // A later change sends its own, newer email; an older one would show stale details.
        if (! $booking || $booking->sequence !== $this->sequence) {
            return;
        }
        $attendee = $this->attendeeId ? BookingAttendee::query()->find($this->attendeeId) : null;
        if ($this->recipient === 'attendee') {
            if (! $attendee) {
                return;
            }
            Mail::to($attendee->email, $attendee->name)->send(new CalendarBookingMail($booking, $this->kind, 'attendee', $attendee, $attendee->timezone));

            return;
        }
        if (! $booking->host) {
            return;
        }
        $timezone = Schedule::query()->where(['workspace_id' => $booking->workspace_id, 'user_id' => $booking->host_id, 'is_default' => true])->value('timezone') ?? 'UTC';
        Mail::to($booking->host->email, $booking->host->name)->send(new CalendarBookingMail($booking, $this->kind, 'host', $attendee, $timezone));
    }
}
