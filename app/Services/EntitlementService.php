<?php

declare(strict_types=1);

namespace App\Services;

use App\Billing\EntitlementDecision;
use App\Billing\FeatureCatalog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\BillingSubscription;
use App\Repositories\BillingRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EntitlementService
{
    public function __construct(private readonly BillingRepository $billing) {}

    public function decide(User $actor, Tenant $site, string $feature): EntitlementDecision
    {
        abort_unless($actor->can('manage', $site), 403);

        return $this->evaluate($site, $feature, $this->billing->currentSubscription($site->workspace_id));
    }

    public function reserve(User $actor, Tenant $site, string $feature,
        int $quantity, string $reference): EntitlementDecision
    {
        abort_unless($actor->can('manage', $site), 403);
        if ($quantity < 1 || strlen($reference) < 1 || strlen($reference) > 120) {
            throw new InvalidArgumentException('Invalid usage reservation.');
        }

        return DB::connection(config('tenancy.database.central_connection'))
            ->transaction(function () use ($site, $feature, $quantity, $reference): EntitlementDecision {
                $subscription = $this->billing->currentSubscription($site->workspace_id, true);
                $decision = $this->evaluate($site, $feature, $subscription);
                if (! $decision->allowed || ! $subscription) {
                    return $decision;
                }

                $result = $this->billing->reserveUsage($site->workspace_id, $feature,
                    $subscription->period_starts_at->toDateString(), $quantity, $reference, $decision->limit);
                $remaining = $decision->limit === null ? null : max(0, $decision->limit - $result['used']);

                return new EntitlementDecision(
                    $result['status'] === 'reserved', $decision->limit, $result['used'],
                    $remaining, $decision->resetAt,
                    match ($result['status']) {
                        'reserved' => 'Reserved.',
                        'duplicate' => 'Usage reference already reserved.',
                        default => 'Requested quantity exceeds plan limit.',
                    },
                );
            });
    }

    private function evaluate(Tenant $site, string $feature,
        ?BillingSubscription $subscription): EntitlementDecision
    {

        if (! FeatureCatalog::known($feature)) {
            return new EntitlementDecision(false, null, 0, null, null, 'Unknown feature.');
        }

        if (! $subscription) {
            return new EntitlementDecision(false, null, 0, null, null, 'No active subscription.');
        }

        $resetAt = CarbonImmutable::instance($subscription->period_ends_at);
        if (! in_array($subscription->status, ['active', 'trialing'], true)
            || now()->lessThan($subscription->period_starts_at)
            || now()->greaterThanOrEqualTo($subscription->period_ends_at)) {
            return new EntitlementDecision(false, null, 0, null, $resetAt, 'Subscription is not current.');
        }

        $plan = $subscription->getConnection()->table('billing_plans')
            ->where('id', $subscription->plan_id)->first(['category']);
        if (! $plan || $plan->category !== $site->site_type) {
            return new EntitlementDecision(false, null, 0, null, $resetAt, 'Plan category does not match site.');
        }

        $grant = $this->billing->latestOverride($site->workspace_id, $feature)
            ?? $this->billing->feature($subscription->plan_id, $feature);
        if (! $grant || ! $grant->enabled) {
            return new EntitlementDecision(false, null, 0, null, $resetAt, 'Feature is unavailable on this plan.');
        }

        $limit = $grant->limit_quantity === null ? null : (int) $grant->limit_quantity;
        $used = $this->billing->used($site->workspace_id, $feature, $subscription->period_starts_at->toDateString());
        $remaining = $limit === null ? null : max(0, $limit - $used);

        return new EntitlementDecision($remaining === null || $remaining > 0,
            $limit, $used, $remaining, $resetAt,
            $remaining === 0 ? 'Plan limit reached.' : 'Allowed.');
    }
}
