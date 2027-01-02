<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Ai\AiPlans;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A plan for some days without paying: once for a person, without a card, and it ends by itself. It is a subscription
 * with the status "trialing" and no price, so paying starts a normal period and there is nothing to give back.
 *
 * What costs the platform money is smaller during a trial than in the plan (caps), or somebody could fill 30 GB or use
 * a month of AI credits and leave.
 */
final class Trials
{
    public const SETTING = 'free_trial';

    public const DEFAULTS = ['on' => true, 'days' => 15, 'caps' => self::CAPS];

    /** The most of each during a trial, also when the plan has more. */
    public const CAPS = ['ai.monthly_credits' => 50, 'storage.media_bytes' => 1024 ** 3, 'staff.seats' => 3, 'sites.count' => 2, 'inventory.marketplaces' => 1, 'inventory.orders' => 100, 'calendar.video' => 120];

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** @return array{on: bool, days: int, caps: array<string, int>} */
    public function terms(): array
    {
        $saved = $this->settings->read(self::SETTING);

        return ['on' => (bool) ($saved['on'] ?? true), 'days' => max(1, (int) ($saved['days'] ?? self::DEFAULTS['days'])),
            'caps' => array_map('intval', array_intersect_key((array) ($saved['caps'] ?? []), self::CAPS) + self::CAPS)];
    }

    /** @param array<string, int> $caps */
    public function save(bool $on, int $days, array $caps, int $by): void
    {
        $this->settings->write(self::SETTING, ['on' => $on, 'days' => $days, 'caps' => array_intersect_key($caps, self::CAPS)], $by);
    }

    public function cap(string $key): ?int
    {
        return isset(self::CAPS[$key]) ? $this->terms()['caps'][$key] : null;
    }

    /** What a limit is during a trial. null stands for no limit. */
    public function capped(string $key, ?int $limit): ?int
    {
        $cap = $this->cap($key);

        return $cap === null ? $limit : min($cap, $limit ?? $cap);
    }

    /** Days to promise on the sales pages; 0 when there is no trial or nothing to try. */
    public function days(): int
    {
        $terms = $this->terms();

        return $terms['on'] && app(WalletBilling::class)->catalog()->contains(static fn (object $p): bool => max($p->prices) > 0) ? $terms['days'] : 0;
    }

    /** Why this person cannot start one; null when they can. */
    public function refusal(User $user, string $workspace): ?string
    {
        if (! $this->terms()['on']) {
            return 'There is no free trial right now.';
        }
        if ($this->db()->table('billing_trials')->where('user_id', $user->id)->orWhere('email_hash', self::hash($user))->exists()) {
            return 'You had your free trial already.';
        }
        $mine = $this->db()->table('workspaces')->where('owner_id', $user->id)->select('id');
        if ($this->db()->table('billing_subscriptions')->whereIn('workspace_id', $mine)->where(fn ($q) => $q->where('price_minor', '>', 0)
            ->orWhere(fn ($q) => $q->whereIn('status', ['trialing', 'active', 'past_due'])->where('period_ends_at', '>', now())))->exists()) {
            return 'A free trial is for people who have not had a plan yet.';
        }

        return $this->db()->table('workspaces')->where(['id' => $workspace, 'owner_id' => $user->id])->exists() ? null : 'Only the owner of the account can start a trial.';
    }

    public function start(User $user, string $workspace, string $planId): object
    {
        $sub = $this->db()->transaction(function () use ($user, $workspace, $planId): object {
            // One at a time for each person: two clicks cannot start two.
            $this->db()->table('users')->where('id', $user->id)->lockForUpdate()->first();
            $this->db()->table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
            if ($why = $this->refusal($user, $workspace)) {
                throw ValidationException::withMessages(['plan' => $why]);
            }
            $plan = app(WalletBilling::class)->catalog()->firstWhere('id', $planId);
            if (! $plan || max($plan->prices) <= 0) {
                throw ValidationException::withMessages(['plan' => 'This plan cannot be tried. Choose another one.']);
            }
            // One that ran out and that the hourly clean-up has not seen yet.
            $this->db()->table('billing_subscriptions')->where('workspace_id', $workspace)->whereIn('status', ['trialing', 'active', 'past_due'])->where('period_ends_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
            $id = (string) Str::uuid();
            $ends = now()->addDays($this->terms()['days']);
            $this->db()->table('billing_subscriptions')->insert(['id' => $id, 'workspace_id' => $workspace, 'plan_id' => $planId, 'status' => 'trialing', 'period_starts_at' => now(), 'period_ends_at' => $ends,
                'auto_renew' => false, 'payer_user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->db()->table('billing_subscription_events')->insert(['subscription_id' => $id, 'actor_id' => $user->id, 'event_key' => 'trial_started', 'from_status' => null, 'to_status' => 'trialing',
                'reason' => $plan->name.' free until '.$ends->toDateString().'.', 'created_at' => now()]);
            $this->db()->table('billing_trials')->insert(['user_id' => $user->id, 'email_hash' => self::hash($user), 'workspace_id' => $workspace, 'plan_id' => $planId, 'subscription_id' => $id, 'ends_at' => $ends, 'created_at' => now(), 'updated_at' => now()]);

            return $this->db()->table('billing_subscriptions')->where('id', $id)->first();
        });
        app(AiPlans::class)->sync($workspace);
        \App\Services\Push\Alerts::platform('Free trial started', $user->name.' tries a plan until '.\Illuminate\Support\Carbon::parse($sub->period_ends_at)->format('j M').'.', \App\Services\Push\Alerts::path('platform.plans.index'), 'trial-'.$sub->id);

        return $sub;
    }

    private static function hash(User $user): string
    {
        return hash('sha256', mb_strtolower(trim((string) $user->email)));
    }
}
