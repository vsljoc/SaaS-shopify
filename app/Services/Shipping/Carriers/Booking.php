<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

/** A parcel the courier has taken. */
final readonly class Booking
{
    /** @param array<string, string> $refs the courier's own numbers, needed to cancel or search later */
    public function __construct(public string $awb, public ?string $carrier = null, public ?string $trackingUrl = null, public ?string $labelUrl = null, public array $refs = [], public ?string $note = null) {}
}
