<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Calendar\Connection;
use App\Services\Calendar\Sync\AuthRevoked;
use App\Services\Calendar\Sync\CalendarSync;
use App\Services\Calendar\Sync\ProviderFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Read one connected calendar's busy times. One run per connection at a time. */
class SyncCalendarBusy implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public readonly int $connectionId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('cal-busy-'.$this->connectionId))->dontRelease()->expireAfter(300)];
    }

    public function handle(CalendarSync $sync): void
    {
        $c = Connection::query()->with('user:id,name,email')->find($this->connectionId);
        if (! $c) {
            return;
        }
        try {
            $sync->syncBusy($c);
        } catch (AuthRevoked) {
            // Already marked "needs reconnecting" and the host told; trying again will not help.
        } catch (ProviderFailed $e) {
            $c->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 300)])->save();
            throw $e;
        }
    }
}
