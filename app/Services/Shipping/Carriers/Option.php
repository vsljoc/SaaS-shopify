<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

/** One service the seller can choose, with what the courier says it costs. */
final readonly class Option
{
    public function __construct(public string $id, public string $name, public ?int $minor = null, public ?string $days = null) {}
}
