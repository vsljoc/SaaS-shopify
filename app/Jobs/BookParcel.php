<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Shipping\ParcelWork;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Books one parcel, or looks up one whose booking got no clear answer. */
class BookParcel implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Never repeated by the queue: a broken booking is looked up first (ParcelWork::sweep). */
    public int $tries = 1;

    public int $timeout = 140;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $parcelId) {}

    public function uniqueId(): string
    {
        return (string) $this->parcelId;
    }

    public function handle(ParcelWork $work): void
    {
        $work->run($this->parcelId);
    }
}
