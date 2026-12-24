<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Calendar\Booking;
use App\Services\Calendar\Video\LiveKit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/**
 * Close a meeting's video room and disconnect everyone: after a cancellation, or once the meeting is over.
 * With $onlyAttendeeId, take just that person out (one group seat cancelled); the room stays open.
 */
class CloseVideoRoom implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public readonly int $bookingId, public readonly ?int $onlyAttendeeId = null) {}

    public function handle(LiveKit $livekit): void
    {
        $booking = Booking::query()->find($this->bookingId);
        if (! $booking || ! $booking->room_name) {
            return;
        }
        if (! $livekit->enabled()) {
            // No server to call: record the room as done so the sweep stops picking it up.
            if (! $this->onlyAttendeeId && ! $booking->room_closed_at) {
                $booking->forceFill(['room_closed_at' => now()])->save();
            }

            return;
        }
        if ($this->onlyAttendeeId) {
            if (! $livekit->removeParticipant($booking->room_name, 'guest-'.$this->onlyAttendeeId)) {
                throw new RuntimeException('LiveKit did not remove the participant; will retry.');
            }

            return;
        }
        if ($booking->room_closed_at) {
            return;
        }
        if (! $livekit->endRoom($booking->room_name)) {
            throw new RuntimeException('LiveKit did not close the room; will retry.');
        }
        $booking->forceFill(['room_closed_at' => now()])->save();
    }
}
