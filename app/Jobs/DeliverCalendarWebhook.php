<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Calendar\Webhooks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** One try at sending one webhook event. Retries are scheduled on the event row, not by the queue. */
class DeliverCalendarWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly int $eventId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('cal-webhook-'.$this->eventId))->dontRelease()->expireAfter(60)];
    }

    public function handle(Webhooks $webhooks): void
    {
        $webhooks->deliver($this->eventId);
    }
}
