<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\CalendarBookingMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\Sync\CalendarSync;
use App\Services\Calendar\Sync\ProviderFailed;
use App\Services\Calendar\Video\GoogleMeet;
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
        /** Someone who no longer hosts the meeting; everyone else is found from the booking. */
        public readonly ?int $hostId = null,
    ) {}

    public function handle(): void
    {
        $booking = Booking::query()->with(['eventType', 'host', 'page'])->find($this->bookingId);
        // A later change sends its own, newer email; an older one would show stale details.
        if (! $booking || $booking->sequence !== $this->sequence) {
            return;
        }
        if (GoogleMeet::waits($booking) && $this->waitForLink($booking)) {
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
        // Jobs queued before this field existed do not have it.
        $hostId = $this->hostId ?? null;
        $host = $hostId ? \App\Models\User::on($booking->getConnectionName())->find($hostId) : $booking->host;
        if (! $host) {
            return;
        }
        $timezone = Schedule::query()->where(['workspace_id' => $booking->workspace_id, 'user_id' => $host->id, 'is_default' => true])->value('timezone') ?? 'UTC';
        if (in_array($this->kind, ['reassigned', 'unassigned'], true)) {
            $attendee ??= $booking->activeAttendees()->first();
        }
        Mail::to($host->email, $host->name)->send(new CalendarBookingMail($booking, $this->kind, 'host', $attendee, $timezone));
    }

    /** Gets the Meet link, so that it is in the mail. True when the mail goes out a little later; it is never held back for long. */
    private function waitForLink(Booking $booking): bool
    {
        try {
            app(CalendarSync::class)->pushBooking($booking);
        } catch (ProviderFailed) {
        }
        $booking->refresh();
        if (! GoogleMeet::waits($booking) || ! app(GoogleMeet::class)->connected($booking->workspace_id, (int) $booking->host_id)
            || $this->job === null || $this->job->getConnectionName() === 'sync' || $this->attempts() >= 3) {
            return false;
        }
        $this->release(20);

        return true;
    }
}
