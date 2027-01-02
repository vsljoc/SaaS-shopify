<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class AiPlans
{
    use AiDatabase;

    /** How the source of credits given for a trial starts. */
    public const TRIAL = 'trial:';

    public function subscription(string $workspace): ?object
    {
        return $this->db()->table('billing_subscriptions')->where('workspace_id', $workspace)
            ->whereIn('status', ['active', 'trialing'])->where('period_starts_at', '<=', now())->where('period_ends_at', '>', now())
            ->orderByDesc('period_starts_at')->first();
    }

    /** What all plans of the owner allow together. Monthly credits belong to the workspace they are given to. */
    public function limit(string $workspace, string $feature): int
    {
        if ($feature === 'ai.monthly_credits') {
            return array_sum(array_map(fn (string $id): int => $this->own($id, $feature), [$workspace, ...$this->db()->table('workspaces')->where('merged_into', $workspace)->pluck('id')]));
        }
        $total = 0;
        $group = app(\App\Services\Billing\PlanLimits::class)->group($workspace);
        foreach ($group as $id) {
            $limit = $this->own($id, $feature);
            if ($limit === PHP_INT_MAX) {
                return PHP_INT_MAX;
            }
            $total += $limit;
        }
        // Nobody has less than what is free, unless the platform owner decided so for this account.
        $free = (int) (config('platform_billing.free_tools')[$feature] ?? 0);

        return $total >= $free || $this->db()->table('billing_admin_overrides')->whereIn('workspace_id', $group)->where('feature_key', $feature)->where('expires_at', '>', now())->exists() ? $total : $free;
    }

    private function own(string $workspace, string $feature): int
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

        if ($override === null && $subscription->status === 'trialing') {
            $capped = app(\App\Services\Billing\Trials::class)->capped($feature, $rule->limit_quantity === null ? null : (int) $rule->limit_quantity);

            return $capped === null ? PHP_INT_MAX : $capped + $extra;
        }

        // Credit grants must be finite even when other resource limits are unlimited.
        return $rule->limit_quantity === null ? ($feature === 'ai.monthly_credits' ? 0 : PHP_INT_MAX) : (int) $rule->limit_quantity + $extra;
    }

    public function sync(string $workspace): void
    {
        $workspace = app(\App\Services\Accounts::class)->current($workspace);
        $this->db()->transaction(function () use ($workspace) {
            $w = $this->db()->table('workspaces')->where('id', $workspace)->lockForUpdate()->firstOrFail();
            $limit = $this->limit($workspace, 'ai.assistants');
            // Stable oldest-first selection. Archive unwanted assistants to free slots for others.
            $ids = $this->db()->table('ai_assistants')->where('workspace_id', $workspace)->where('active', true)->orderBy('created_at')->orderBy('id')->pluck('id');
            foreach ($ids as $index => $id) {
                $this->db()->table('ai_assistants')->where('id', $id)->update(['suspended' => $index >= $limit]);
            }
            $free = (int) config('platform_billing.free_credits');
            if ($free > 0 && (int) $w->account_user_id === (int) $w->owner_id) {
                // Once for a person: their one account keeps the mark of it, also when the credits are used up.
                app(AiCredits::class)->grant($workspace, AiCredits::units((string) $free), (int) $w->owner_id, (string) Str::uuid(), 'Free to start with', null, 'free:start');
            }
            $this->monthly($workspace, $workspace, (int) $w->owner_id, '');
            // Plans from before that still run give their credits to the account too.
            foreach ($this->db()->table('workspaces')->where('merged_into', $workspace)->orderBy('id')->pluck('id') as $old) {
                $this->monthly($old, $workspace, (int) $w->owner_id, self::mark($old));
            }
        });
    }

    /** What keeps the credits of a plan from before apart from those of the account's own plan. */
    public static function mark(string $workspace): string
    {
        return '|'.substr($workspace, 0, 13);
    }

    /** The credits of this month for the plan of $from, once. */
    private function monthly(string $from, string $into, int $owner, string $mark): void
    {
        $subscription = $this->subscription($from);
        $amount = min(9999999, $this->own($from, 'ai.monthly_credits'));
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
        $account = app(AiCredits::class)->account($into);
        $given = fn () => $this->db()->table('ai_credit_grants')->where('account_id', $account->id);
        if ($subscription->status === 'trialing') {
            // Once for the whole trial, and it does not stand in the way of the credits of the plan that is paid later.
            app(AiCredits::class)->grant($into, AiCredits::units((string) $amount), $owner, (string) Str::uuid(), 'Free trial', CarbonImmutable::parse($subscription->period_ends_at)->toDateTimeString(), self::TRIAL.$subscription->id.$mark);

            return;
        }
        $source = 'cycle:'.$start->format('Y-m-d H:i:s').$mark;
        if ($given()->where('kind', 'included')->where('source', 'not like', self::TRIAL.'%')->where('source', $mark === '' ? 'not like' : 'like', $mark === '' ? '%|%' : '%'.$mark)->where('expires_at', '>', now())->exists()) {
            return;
        }
        // Workspace/cycle identity prevents a mid-cycle plan change issuing a second allowance.
        if ($given()->where('source', $source)->exists()) {
            return;
        }
        app(AiCredits::class)->grant($into, AiCredits::units((string) $amount), $owner, (string) Str::uuid(), 'Monthly plan allowance', $end->toDateTimeString(), $source);
    }
}
