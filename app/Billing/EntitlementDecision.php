<?php

declare(strict_types=1);

namespace App\Billing;

use Carbon\CarbonImmutable;

final readonly class EntitlementDecision
{
    public function __construct(
        public bool $allowed,
        public ?int $limit,
        public int $used,
        public ?int $remaining,
        public ?CarbonImmutable $resetAt,
        public string $reason,
    ) {}
}
