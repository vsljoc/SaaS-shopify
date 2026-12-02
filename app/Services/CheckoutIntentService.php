<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BillingCheckoutIntent;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\CheckoutIntentRepository;

class CheckoutIntentService
{
    public function __construct(private readonly CheckoutIntentRepository $intents) {}

    public function prepare(User $actor, Tenant $site, string $planId,
        string $currency, string $interval): BillingCheckoutIntent
    {
        abort_unless($actor->can('invite', $site), 403);
        abort_unless(in_array($currency, ['INR', 'USD'], true)
            && in_array($interval, ['monthly', 'annual'], true), 422);

        return $this->intents->prepare($actor, $site, $planId, $currency, $interval);
    }
}
