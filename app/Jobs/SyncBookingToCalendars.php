<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Calendar\Booking;
use App\Services\Calendar\Sync\CalendarSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Make the host's own calendar match one booking. Runs one at a time per booking, so changes apply in order. */
class SyncBookingToCalendars implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public array $backoff = [10, 60, 300, 900, 3600];

    public function __construct(public readonly int $bookingId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('cal-push-'.$this->bookingId))->releaseAfter(15)->expireAfter(120)];
    }

    public function handle(CalendarSync $sync): void
    {
        // Always the booking as it is now, so a late retry never puts back an old time.
        $booking = Booking::query()->find($this->bookingId);
        if ($booking) {
            $sync->pushBooking($booking);
        }
    }
}
