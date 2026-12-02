<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\BillingCheckoutIntent;
use App\Models\BillingPlan;
use App\Models\BillingSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutIntentRepository
{
    public function prepare(User $actor, Tenant $site, string $planId,
        string $currency, string $interval): BillingCheckoutIntent
    {
        return DB::connection(config('tenancy.database.central_connection'))
            ->transaction(function () use ($actor, $site, $planId, $currency, $interval): BillingCheckoutIntent {
                Workspace::query()->whereKey($site->workspace_id)->lockForUpdate()->firstOrFail();
                $plan = BillingPlan::query()->whereKey($planId)->where('category', $site->site_type)
                    ->where('active', true)->first();
                if (! $plan || ($plan->effective_at && $plan->effective_at->isFuture())) {
                    throw ValidationException::withMessages(['plan' => 'This plan is unavailable for the site.']);
                }
                $price = DB::connection(config('tenancy.database.central_connection'))
                    ->table('billing_plan_prices')->where('plan_id', $plan->id)
                    ->where('currency', $currency)->where('interval', $interval)
                    ->value('amount_minor');
                if ($price === null || (int) $price < 1) {
                    throw ValidationException::withMessages(['plan' => 'Choose an available paid plan price.']);
                }
                if (BillingSubscription::query()->where('workspace_id', $site->workspace_id)
                    ->whereIn('status', ['trialing', 'active', 'past_due'])->exists()) {
                    throw ValidationException::withMessages(['plan' => 'A subscription is already current.']);
                }

                BillingCheckoutIntent::query()->where('workspace_id', $site->workspace_id)
                    ->whereIn('status', ['pending', 'session_created'])
                    ->where('expires_at', '<=', now())->update(['status' => 'expired']);
                $pending = BillingCheckoutIntent::query()->where('workspace_id', $site->workspace_id)
                    ->whereIn('status', ['pending', 'session_created'])->first();
                if ($pending) {
                    if ($pending->plan_id === $planId && $pending->currency === $currency
                        && $pending->interval === $interval) {
                        return $pending;
                    }
                    throw ValidationException::withMessages(['plan' => 'Another checkout is already in progress.']);
                }

                return BillingCheckoutIntent::create([
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $site->workspace_id,
                    'plan_id' => $plan->id,
                    'actor_id' => $actor->id,
                    'currency' => $currency,
                    'interval' => $interval,
                    'amount_minor' => (int) $price,
                    'provider' => $currency === 'INR' ? 'razorpay' : 'stripe',
                    'status' => 'pending',
                    'expires_at' => now()->addMinutes(30),
                ]);
            });
    }
}
