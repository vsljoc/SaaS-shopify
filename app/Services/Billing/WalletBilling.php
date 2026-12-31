<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Mail\BillingRenewalMail;
use App\Models\User;
use App\Services\Ai\AiPlans;
use App\Services\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Plans paid from the workspace owner's wallet. Wallet money only ever arrives through a verified provider
 * payment, so paying from it needs no browser redirect: one locked transaction moves the money, writes an
 * invoice and starts the period. Changing plan credits unused time of the current paid period back first.
 */
final class WalletBilling
{
    public const CURRENCY = 'INR';

    public const INTERVALS = ['monthly' => 'Monthly', 'annual' => 'Yearly'];

    /** Renewal is tried this long before the period ends, then every hour until it does. */
    public const RENEW_AHEAD_HOURS = 24;

    public const REMIND_DAYS = 3;

    private const LIVE = ['trialing', 'active', 'past_due'];

    public function __construct(private readonly WalletService $wallet, private readonly AiPlans $plans) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    // ---- Reading ------------------------------------------------------------------------------

    /** Plans someone can choose now, each with its INR prices and features. */
    public function catalog(): Collection
    {
        $plans = $this->db()->table('billing_plans')->where('active', true)
            ->where(fn ($q) => $q->whereNull('effective_at')->orWhere('effective_at', '<=', now()))->orderBy('category')->orderBy('name')->get();
        $prices = $this->db()->table('billing_plan_prices')->whereIn('plan_id', $plans->pluck('id'))->where('currency', self::CURRENCY)->get()->groupBy('plan_id');
        $features = $this->db()->table('billing_plan_features')->whereIn('plan_id', $plans->pluck('id'))->where('enabled', true)->get()->groupBy('plan_id');

        return $plans->map(function ($p) use ($prices, $features) {
            $p->prices = collect($prices[$p->id] ?? [])->mapWithKeys(fn ($x) => [$x->interval => (int) $x->amount_minor])->only(array_keys(self::INTERVALS))->all();
            $p->features = collect($features[$p->id] ?? [])->keyBy('feature_key');

            return $p;
        })->filter(fn ($p) => $p->prices !== [])->values();
    }

    public function current(string $workspace): ?object
    {
        return $this->db()->table('billing_subscriptions')->where('workspace_id', $workspace)->whereIn('status', self::LIVE)
            ->where('period_ends_at', '>', now())->orderByDesc('period_starts_at')->first();
    }

    /** Unused value of the current paid period, in paise. */
    public function credit(?object $sub): int
    {
        if (! $sub || ! $sub->price_minor || $sub->currency !== self::CURRENCY) {
            return 0;
        }
        $start = CarbonImmutable::parse($sub->period_starts_at)->getTimestamp();
        $end = CarbonImmutable::parse($sub->period_ends_at)->getTimestamp();
        $left = max(0, $end - now()->getTimestamp());

        return $end > $start ? intdiv((int) $sub->price_minor * $left, $end - $start) : 0;
    }

    public static function periodEnd(CarbonImmutable $from, string $interval): CarbonImmutable
    {
        return $interval === 'annual' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow();
    }

    public static function money(int $minor): string
    {
        return '₹'.number_format($minor / 100, 2);
    }

    // ---- Paying -------------------------------------------------------------------------------

    /**
     * Start or change to a plan, paid from the owner's wallet. The reference makes a repeated click safe:
     * the same reference never charges twice.
     */
    public function subscribe(User $owner, object $workspace, string $planId, string $interval, string $reference): object
    {
        if (! isset(self::INTERVALS[$interval])) {
            throw ValidationException::withMessages(['plan' => 'Choose monthly or yearly.']);
        }
        $invoice = $this->db()->transaction(function () use ($owner, $workspace, $planId, $interval, $reference) {
            $ws = $this->db()->table('workspaces')->where('id', $workspace->id)->lockForUpdate()->firstOrFail();
            if ((int) $ws->owner_id !== (int) $owner->id) {
                throw ValidationException::withMessages(['plan' => 'Only the workspace owner can change its plan.']);
            }
            if ($done = $this->db()->table('billing_invoices')->where('reference', $reference)->first()) {
                if ($done->workspace_id !== $ws->id) {
                    throw ValidationException::withMessages(['plan' => 'Reload the page and try again.']);
                }

                return $done;
            }
            $plan = $this->catalog()->firstWhere('id', $planId);
            $price = $plan?->prices[$interval] ?? null;
            if (! $plan || $price === null) {
                throw ValidationException::withMessages(['plan' => 'This plan is not available with that billing period.']);
            }
            $current = $this->db()->table('billing_subscriptions')->where('workspace_id', $ws->id)->whereIn('status', self::LIVE)
                ->where('period_ends_at', '>', now())->lockForUpdate()->orderByDesc('period_starts_at')->first();
            if ($current && $current->plan_id === $plan->id && $current->interval === $interval) {
                throw ValidationException::withMessages(['plan' => 'You are already on this plan.']);
            }
            $credit = $this->credit($current);
            $wallet = $this->wallet->lock($owner->id);
            if ($price > $this->wallet->spendable($wallet) + $credit) {
                throw ValidationException::withMessages(['plan' => 'Your wallet needs '.self::money($price - $credit - $this->wallet->spendable($wallet)).' more above the security hold. Add money, then try again.']);
            }

            $start = CarbonImmutable::now();
            $end = self::periodEnd($start, $interval);
            $subId = (string) Str::uuid();
            $invoiceId = (string) Str::uuid();
            if ($current) {
                $this->db()->table('billing_subscriptions')->where('id', $current->id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'period_ends_at' => now(), 'auto_renew' => false, 'updated_at' => now()]);
                $this->event($current->id, $owner->id, 'plan_changed', $current->status, 'cancelled', 'Changed to '.$plan->name.($credit ? '; '.self::money($credit).' unused time back to wallet.' : '.'));
            }
            $this->db()->table('billing_subscriptions')->insert([
                'id' => $subId, 'workspace_id' => $ws->id, 'plan_id' => $plan->id, 'status' => 'active',
                'period_starts_at' => $start, 'period_ends_at' => $end, 'currency' => self::CURRENCY, 'interval' => $interval,
                'price_minor' => $price, 'auto_renew' => true, 'payer_user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->event($subId, $owner->id, $price > 0 ? 'wallet_paid' : 'free_activated', null, 'active', $plan->name.' '.strtolower(self::INTERVALS[$interval]).', '.self::money($price).' from wallet.');
            if ($credit > 0) {
                $this->wallet->move($wallet, $credit, 'plan_credit', $invoiceId);
            }
            if ($price > 0) {
                $this->wallet->move($wallet, -$price, 'plan', $invoiceId);
            }

            return $this->invoice($invoiceId, $ws->id, $subId, $plan->id, $owner->id, $current ? 'change' : 'new', $interval, $price, $credit, $start, $end, $reference);
        });
        // Assistants, monthly credits and other limits follow the new plan at once.
        $this->plans->sync($workspace->id);

        return $invoice;
    }

    public function setAutoRenew(User $owner, object $workspace, bool $on): void
    {
        $this->db()->transaction(function () use ($owner, $workspace, $on) {
            $ws = $this->db()->table('workspaces')->where('id', $workspace->id)->lockForUpdate()->firstOrFail();
            if ((int) $ws->owner_id !== (int) $owner->id) {
                throw ValidationException::withMessages(['plan' => 'Only the workspace owner can change renewal.']);
            }
            $sub = $this->current($ws->id);
            if (! $sub || $sub->price_minor === null) {
                throw ValidationException::withMessages(['plan' => 'Choose a plan here first; this one was set up by the platform.']);
            }
            $this->db()->table('billing_subscriptions')->where('id', $sub->id)->update(['auto_renew' => $on, 'payer_user_id' => $owner->id, 'cancelled_at' => $on ? null : now(), 'renewal_failed_at' => null, 'updated_at' => now()]);
            $this->event($sub->id, $owner->id, $on ? 'renewal_on' : 'renewal_off', $sub->status, $sub->status, $on ? 'Renews from wallet.' : 'Ends at period end.');
        });
    }

    // ---- Renewing -----------------------------------------------------------------------------

    /** Hourly: renew plans that end soon from the owner's wallet, and warn owners who need to add money. */
    public function renewDue(): array
    {
        $stats = ['renewed' => 0, 'short' => 0, 'reminded' => 0];
        $due = $this->db()->table('billing_subscriptions')->where('status', 'active')->where('auto_renew', true)->whereNull('cancelled_at')
            ->where('period_ends_at', '>', now())->where('period_ends_at', '<=', now()->addDays(self::REMIND_DAYS))->orderBy('period_ends_at')->limit(500)->get();
        foreach ($due as $sub) {
            $soon = CarbonImmutable::parse($sub->period_ends_at)->lte(now()->addHours(self::RENEW_AHEAD_HOURS));
            $result = $soon ? $this->renew($sub->id) : $this->remind($sub->id);
            if ($result) {
                $stats[$result]++;
            }
        }

        return $stats;
    }

    private function renew(string $subId): ?string
    {
        $mail = null;
        $result = $this->db()->transaction(function () use ($subId, &$mail) {
            $sub = $this->db()->table('billing_subscriptions')->where('id', $subId)->lockForUpdate()->first();
            if (! $sub || $sub->status !== 'active' || ! $sub->auto_renew || $sub->cancelled_at || CarbonImmutable::parse($sub->period_ends_at)->gt(now()->addHours(self::RENEW_AHEAD_HOURS))) {
                return null;
            }
            $ws = $this->db()->table('workspaces')->where('id', $sub->workspace_id)->first();
            $plan = $this->catalog()->firstWhere('id', $sub->plan_id);
            $price = $plan?->prices[$sub->interval] ?? null;
            $owner = $ws ? User::on(config('tenancy.database.central_connection'))->find($ws->owner_id) : null;
            if (! $owner || $price === null || (int) $sub->payer_user_id !== (int) $owner->id) {
                // The plan was withdrawn or the workspace changed owner: it ends at period end.
                $this->db()->table('billing_subscriptions')->where('id', $sub->id)->update(['auto_renew' => false, 'updated_at' => now()]);
                $this->event($sub->id, null, 'renewal_stopped', 'active', 'active', 'Plan no longer offered or owner changed.');
                $mail = $owner ? [$owner, 'stopped', $sub, $plan?->name, (int) ($price ?? $sub->price_minor)] : null;

                return 'short';
            }
            $wallet = $this->wallet->lock($owner->id);
            if ($price > $this->wallet->spendable($wallet)) {
                if (! $sub->renewal_failed_at) {
                    $mail = [$owner, 'failed', $sub, $plan->name, $price];
                }
                $this->db()->table('billing_subscriptions')->where('id', $sub->id)->update(['renewal_failed_at' => now(), 'updated_at' => now()]);

                return 'short';
            }
            $from = CarbonImmutable::parse($sub->period_ends_at);
            $end = self::periodEnd($from, $sub->interval);
            $invoiceId = (string) Str::uuid();
            if ($price > 0) {
                $this->wallet->move($wallet, -$price, 'plan', $invoiceId);
            }
            // The period start stays: monthly AI credits keep counting from it.
            $this->db()->table('billing_subscriptions')->where('id', $sub->id)->update(['period_ends_at' => $end, 'price_minor' => $price, 'renewal_failed_at' => null, 'updated_at' => now()]);
            $this->event($sub->id, null, 'renewed', 'active', 'active', 'Renewed until '.$end->toDateString().', '.self::money($price).' from wallet.');
            $this->invoice($invoiceId, $sub->workspace_id, $sub->id, $sub->plan_id, $owner->id, 'renewal', $sub->interval, $price, 0, $from, $end, 'renewal:'.$sub->id.':'.$from->getTimestamp());
            $mail = [$owner, 'renewed', $sub, $plan->name, $price, $end];

            return 'renewed';
        });
        if ($mail) {
            $this->mail(...$mail);
        }

        return $result;
    }

    private function remind(string $subId): ?string
    {
        $sub = $this->db()->table('billing_subscriptions')->where('id', $subId)->first();
        if (! $sub || $sub->reminded_for_period_end === $sub->period_ends_at) {
            return null;
        }
        $ws = $this->db()->table('workspaces')->where('id', $sub->workspace_id)->first();
        $owner = $ws ? User::on(config('tenancy.database.central_connection'))->find($ws->owner_id) : null;
        $price = $this->catalog()->firstWhere('id', $sub->plan_id)?->prices[$sub->interval] ?? null;
        if (! $owner || $price === null) {
            return null;
        }
        $account = $this->db()->table('wallet_accounts')->where('user_id', $owner->id)->first();
        $spendable = $account ? max(0, (int) $account->balance_minor - (int) $account->security_fee_minor) : 0;
        // Only warn when the money is not there; a renewal that will work needs no email.
        $claimed = $this->db()->table('billing_subscriptions')->where('id', $sub->id)->where(fn ($q) => $q->whereNull('reminded_for_period_end')->orWhere('reminded_for_period_end', '!=', $sub->period_ends_at))
            ->update(['reminded_for_period_end' => $sub->period_ends_at]);
        if (! $claimed || $spendable >= $price) {
            return null;
        }
        $this->mail($owner, 'reminder', $sub, $this->db()->table('billing_plans')->where('id', $sub->plan_id)->value('name'), $price);

        return 'reminded';
    }

    private function mail(User $owner, string $kind, object $sub, ?string $planName, int $price, ?CarbonImmutable $until = null): void
    {
        $name = (string) $this->db()->table('workspaces')->where('id', $sub->workspace_id)->value('name');
        Mail::to($owner->email)->queue(new BillingRenewalMail($kind, $name, (string) $planName, self::money($price),
            ($until ?? CarbonImmutable::parse($sub->period_ends_at))->toFormattedDateString(), app(\App\Services\ToolSwitches::class)->on('billing') ? route('billing.index', ['workspace' => $sub->workspace_id]) : null));
    }

    // ---- Records ------------------------------------------------------------------------------

    private function invoice(string $id, string $workspace, string $sub, string $plan, int $payer, string $kind, string $interval, int $amount, int $credit, CarbonImmutable $start, CarbonImmutable $end, string $reference): object
    {
        $this->db()->table('billing_invoices')->insert([
            'id' => $id, 'number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)), 'workspace_id' => $workspace,
            'subscription_id' => $sub, 'plan_id' => $plan, 'payer_user_id' => $payer, 'kind' => $kind, 'currency' => self::CURRENCY,
            'interval' => $interval, 'amount_minor' => $amount, 'credit_minor' => $credit, 'period_starts_at' => $start, 'period_ends_at' => $end,
            'reference' => $reference, 'created_at' => now(),
        ]);

        return $this->db()->table('billing_invoices')->where('id', $id)->first();
    }

    private function event(string $sub, ?int $actor, string $key, ?string $from, string $to, string $reason): void
    {
        $this->db()->table('billing_subscription_events')->insert(['subscription_id' => $sub, 'actor_id' => $actor, 'event_key' => $key,
            'from_status' => $from, 'to_status' => $to, 'reason' => $reason, 'created_at' => now()]);
    }
}
