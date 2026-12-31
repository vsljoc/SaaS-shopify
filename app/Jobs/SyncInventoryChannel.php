<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Inventory\ChannelSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Brings one store or marketplace in step with the shared stock. */
class SyncInventoryChannel implements ShouldQueue
{
    use Queueable;

    public int $tries = 12;

    public int $timeout = 140;

    public function __construct(public readonly int $channelId) {}

    public function handle(ChannelSync $sync): void
    {
        // Another run is busy with it: come back, because that run may have passed what changed just now.
        // After two minutes the five-minute run takes care of it.
        if (! $sync->run($this->channelId) && $this->job && $this->attempts() < $this->tries) {
            $this->release(10);
        }
    }
}
