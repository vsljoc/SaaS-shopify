<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BillingSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SubscriptionRepository;

class SubscriptionService
{
    public function __construct(private readonly SubscriptionRepository $subscriptions) {}

    public function startFree(User $actor, Tenant $site, string $planId,
        string $currency, string $interval): BillingSubscription
    {
        abort_unless($actor->can('invite', $site), 403);
        abort_unless(in_array($currency, ['INR', 'USD'], true)
            && in_array($interval, ['monthly', 'annual'], true), 422);

        return $this->subscriptions->startFree($site, $actor, $planId, $currency, $interval);
    }

    public function cancelAtPeriodEnd(User $actor, Tenant $site,
        BillingSubscription $subscription): BillingSubscription
    {
        abort_unless($actor->can('invite', $site)
            && $subscription->workspace_id === $site->workspace_id, 403);

        return $this->subscriptions->cancelAtPeriodEnd($subscription, $actor);
    }

    public function expireDue(): int
    {
        return $this->subscriptions->expireDue();
    }
}
