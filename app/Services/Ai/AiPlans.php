<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class AiPlans
{
    use AiDatabase;

    public function subscription(string $workspace): ?object
    {
        return $this->db()->table('billing_subscriptions')->where('workspace_id', $workspace)
            ->whereIn('status', ['active', 'trialing'])->where('period_starts_at', '<=', now())->where('period_ends_at', '>', now())
            ->orderByDesc('period_starts_at')->first();
    }

    public function limit(string $workspace, string $feature): int
    {
        $subscription = $this->subscription($workspace);
        if (! $subscription) {
            return 0;
        }
        // Add-ons come on top of the plan.
        $extra = app(\App\Services\Billing\Addons::class)->extra([$workspace], $feature)[$workspace] ?? 0;
        $override = $this->db()->table('billing_admin_overrides')->where('workspace_id', $workspace)->where('feature_key', $feature)->where('expires_at', '>', now())->orderByDesc('id')->first();
        $rule = $override ?? $this->db()->table('billing_plan_features')->where('plan_id', $subscription->plan_id)->where('feature_key', $feature)->first();
        if (! $rule || ! $rule->enabled) {
            return $extra;
        }

        // Credit grants must be finite even when other resource limits are unlimited.
        return $rule->limit_quantity === null ? ($feature === 'ai.monthly_credits' ? 0 : PHP_INT_MAX) : (int) $rule->limit_quantity + $extra;
    }

    public function sync(string $workspace): void
    {
        $this->db()->transaction(function () use ($workspace) {
            $w = $this->db()->table('workspaces')->where('id', $workspace)->lockForUpdate()->firstOrFail();
            $limit = $this->limit($workspace, 'ai.assistants');
            // Stable oldest-first selection. Archive unwanted assistants to free slots for others.
            $ids = $this->db()->table('ai_assistants')->where('workspace_id', $workspace)->where('active', true)->orderBy('created_at')->orderBy('id')->pluck('id');
            foreach ($ids as $index => $id) {
                $this->db()->table('ai_assistants')->where('id', $id)->update(['suspended' => $index >= $limit]);
            }
            $subscription = $this->subscription($workspace);
            $amount = min(9999999, $this->limit($workspace, 'ai.monthly_credits'));
            if (! $subscription || $amount <= 0) {
                return;
            }
            $anchor = CarbonImmutable::parse($subscription->period_starts_at);
            $months = max(0, (now()->year - $anchor->year) * 12 + now()->month - $anchor->month);
            $start = $anchor->addMonthsNoOverflow($months);
            if ($start->isFuture()) {
                $start = $anchor->addMonthsNoOverflow(--$months);
            }
            $end = $anchor->addMonthsNoOverflow($months + 1)->min(CarbonImmutable::parse($subscription->period_ends_at));
            $account = app(AiCredits::class)->account($workspace);
            $source = 'cycle:'.$start->format('Y-m-d H:i:s');
            if ($this->db()->table('ai_credit_grants')->where('account_id', $account->id)->where('kind', 'included')->where('expires_at', '>', now())->exists()) {
                return;
            }
            // Workspace/cycle identity prevents a mid-cycle plan change issuing a second allowance.
            if ($this->db()->table('ai_credit_grants')->where(['account_id' => $account->id, 'source' => $source])->exists()) {
                return;
            }
            app(AiCredits::class)->grant($workspace, AiCredits::units((string) $amount), (int) $w->owner_id, (string) Str::uuid(), 'Monthly plan allowance', $end->toDateTimeString(), $source);
        });
    }
}
