<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use Carbon\CarbonImmutable;

/** What a courier says about one parcel. $state is null when its words are new to us: the parcel then keeps its state and shows the words. */
final readonly class Tracking
{
    /** @param list<Scan> $scans */
    public function __construct(public ?string $state, public string $words, public array $scans = [], public ?CarbonImmutable $expectedOn = null, public ?string $url = null) {}
}
