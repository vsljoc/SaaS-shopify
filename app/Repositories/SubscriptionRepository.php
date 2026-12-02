<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\BillingPlan;
use App\Models\BillingSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionRepository
{
    public function startFree(Tenant $site, User $actor, string $planId,
        string $currency, string $interval): BillingSubscription
    {
        return $this->central()->transaction(function () use ($site, $actor, $planId, $currency, $interval) {
            Workspace::query()->whereKey($site->workspace_id)->lockForUpdate()->firstOrFail();
            $plan = BillingPlan::query()->whereKey($planId)->where('category', $site->site_type)
                ->where('active', true)->first();
            if (! $plan || ($plan->effective_at && $plan->effective_at->isFuture())) {
                throw ValidationException::withMessages(['plan' => 'This plan is unavailable for the site.']);
            }
            $freePrice = $this->central()->table('billing_plan_prices')
                ->where('plan_id', $planId)->where('currency', $currency)
                ->where('interval', $interval)->where('amount_minor', 0)->exists();
            if (! $freePrice) {
                throw ValidationException::withMessages(['plan' => 'This plan requires checkout.']);
            }
            if (BillingSubscription::query()->where('workspace_id', $site->workspace_id)
                ->whereIn('status', ['trialing', 'active', 'past_due'])->exists()) {
                throw ValidationException::withMessages(['plan' => 'A subscription is already active.']);
            }

            $starts = now();
            $ends = $interval === 'annual' ? $starts->copy()->addYearNoOverflow() : $starts->copy()->addMonthNoOverflow();
            $subscription = BillingSubscription::create([
                'id' => (string) Str::uuid(),
                'workspace_id' => $site->workspace_id,
                'plan_id' => $plan->id,
                'status' => 'active',
                'period_starts_at' => $starts,
                'period_ends_at' => $ends,
            ]);
            $this->event($subscription, $actor, 'free_activated', null, 'active', 'Zero-price plan activated.');

            return $subscription;
        });
    }

    public function cancelAtPeriodEnd(BillingSubscription $subscription, User $actor): BillingSubscription
    {
        return $this->central()->transaction(function () use ($subscription, $actor) {
            $locked = BillingSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['subscription' => 'Only active subscriptions can be cancelled.']);
            }
            if (! $locked->cancelled_at) {
                $locked->update(['cancelled_at' => now()]);
                $this->event($locked, $actor, 'cancel_scheduled', 'active', 'active', 'Cancel at period end.');
            }

            return $locked;
        });
    }

    public function expireDue(): int
    {
        $expired = 0;
        BillingSubscription::query()->whereIn('status', ['trialing', 'active', 'past_due'])
            ->where('period_ends_at', '<=', now())->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$expired): void {
                foreach ($subscriptions as $subscription) {
                    $this->central()->transaction(function () use ($subscription, &$expired): void {
                        $locked = BillingSubscription::query()->whereKey($subscription->id)->lockForUpdate()->first();
                        if (! $locked || ! in_array($locked->status, ['trialing', 'active', 'past_due'], true)
                            || $locked->period_ends_at->isFuture()) {
                            return;
                        }
                        $from = $locked->status;
                        $locked->update(['status' => 'expired']);
                        $this->event($locked, null, 'period_expired', $from, 'expired', 'Subscription period ended.');
                        $expired++;
                    });
                }
            }, 'id');

        return $expired;
    }

    private function event(BillingSubscription $subscription, ?User $actor, string $event,
        ?string $from, string $to, string $reason): void
    {
        $this->central()->table('billing_subscription_events')->insert([
            'subscription_id' => $subscription->id,
            'actor_id' => $actor?->id,
            'event_key' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    private function central(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}
