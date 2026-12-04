<?php

declare(strict_types=1);

namespace App\Payments;

/** What a provider says about a payment. */
final class GatewayResult
{
    public function __construct(
        public readonly string $gatewayOrderId,
        public readonly bool $paid,
        public readonly ?string $paymentId = null,
        public readonly ?int $amountMinor = null,
        public readonly ?string $currency = null,
        public readonly bool $failed = false,
        public readonly ?string $error = null,
        public readonly array $payload = [],
    ) {}
}
