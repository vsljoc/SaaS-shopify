<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Shipping\ParcelWork;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Asks a courier for news about the parcels of one account that are due. */
class FollowCourier implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 140;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $accountId) {}

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function handle(ParcelWork $work): void
    {
        $work->follow($this->accountId);
    }
}
