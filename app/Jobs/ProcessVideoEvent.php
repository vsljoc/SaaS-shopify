<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Calendar\Video\VideoMeetings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** One verified LiveKit webhook event, applied off the request so LiveKit gets its answer quickly. */
class ProcessVideoEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [10, 60, 300];

    public function __construct(public readonly array $event) {}

    public function handle(VideoMeetings $video): void
    {
        $video->handle($this->event);
    }
}
