<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Push\WebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One push notification to every browser a person turned alerts on in. */
class SendWebPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    /** @param array{title:string, body:string, url:string, tag:string} $message */
    public function __construct(public readonly int $userId, public readonly array $message) {}

    public function handle(WebPush $push): void
    {
        $push->send($this->userId, $this->message);
    }
}
