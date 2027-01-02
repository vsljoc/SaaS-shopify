<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use Carbon\CarbonImmutable;

/** One thing the courier saw: when, what and where. */
final readonly class Scan
{
    public function __construct(public CarbonImmutable $at, public string $title, public ?string $place = null, public ?string $detail = null) {}
}
