<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Mail\AddonBoughtMail;
use App\Mail\BillingRenewalMail;
use App\Models\User;
use App\Services\Ai\AiPlans;
use App\Services\ToolSwitches;
use App\Services\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Plans and add-ons paid from the workspace owner's wallet. Wallet money only ever arrives through a verified provider
 * payment, so paying from it needs no browser redirect: one locked transaction moves the money, writes an invoice and
 * starts the period. Changing plan gives the unused time of the current paid period back first.
 *
 * Everything starts with quote(): what an order costs now, line by line. buy() carries a quote out.
 *
 * Add-ons share the period of the plan: bought in the middle of it they cost their part of it, and they renew together.
 * A plan that is switched off is not sold any more, but who has it keeps it, and it renews at the price it had.
 */
final class WalletBilling
{
    public const CURRENCY = 'INR';

    public const INTERVALS = ['monthly' => 'Monthly', 'annual' => 'Yearly'];

    /** Kinds of sites: an add-on can be for one of them. */
    public const CATEGORIES = ['ecommerce', 'dynamic_website'];

    /** What a plan is made for. Everybody can choose each of them. */
    public const KINDS = ['all' => 'All in one', 'ecommerce' => 'Online store', 'dynamic_website' => 'Business website', 'chatbot' => 'Chatbot', 'booking' => 'Booking page'];

    /** Renewal is tried this long before the period ends, then every hour until it does. */
    public const RENEW_AHEAD_HOURS = 24;

    private const LIVE = ['trialing', 'active', 'past_due'];

    public function __construct(private readonly WalletService $wallet, private readonly AiPlans $plans, private readonly Addons $addons) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    // ---- Reading ------------------------------------------------------------------------------

    /** Plans someone can choose now, each with its INR prices and features: by what they are for, then the cheapest first. */
    public function catalog(): Collection
    {
        $plans = $this->db()->table('billing_plans')->where('active', true)
            ->where(fn ($q) => $q->whereNull('effective_at')->orWhere('effective_at', '<=', now()))->get();
        $prices = $this->db()->table('billing_plan_prices')->whereIn('plan_id', $plans->pluck('id'))->where('currency', self::CURRENCY)->get()->groupBy('plan_id');
        $features = $this->db()->table('billing_plan_features')->whereIn('plan_id', $plans->pluck('id'))->where('enabled', true)->get()->groupBy('plan_id');

        return $plans->map(function ($p) use ($prices, $features) {
            $p->prices = collect($prices[$p->id] ?? [])->mapWithKeys(fn ($x) => [$x->interval => (int) $x->amount_minor])->only(array_keys(self::INTERVALS))->all();
            $p->features = collect($features[$p->id] ?? [])->keyBy('feature_key');

            return $p;
        })->filter(fn ($p) => $p->prices !== [])->sortBy(fn ($p) => [array_search($p->category, array_keys(self::KINDS), true), $p->prices['monthly'] ?? $p->prices['annual'], $p->name])->values();
    }

    /** The kinds of sites its owner has, for add-ons; all before there is a site. @return list<string> */
    public function categories(string $workspace): array
    {
        $own = $this->db()->table('tenants')->whereIn('workspace_id', $this->db()->table('workspaces')->where('owner_id', $this->db()->table('workspaces')->where('id', $workspace)->value('owner_id'))->select('id'))->distinct()->pluck('site_type')->intersect(self::CATEGORIES)->values()->all();

        return $own ?: self::CATEGORIES;
    }

    public function current(string $workspace): ?object
    {
        return $this->live($workspace)->first();
    }

    private function live(string $workspace): \Illuminate\Database\Query\Builder
    {
        return $this->db()->table('billing_subscriptions')->where('workspace_id', $workspace)->whereIn('status', self::LIVE)
            ->where('period_ends_at', '>', now())->orderByDesc('period_starts_at');
    }

    /** Unused value of the current paid period, add-ons included, in paise. */
    public function credit(?object $sub, ?CarbonImmutable $at = null): int
    {
        if (! $sub || $sub->price_minor === null || $sub->currency !== self::CURRENCY) {
            return 0;
        }

        $held = $this->addons->held($sub->workspace_id);
        $left = $held->reduce(fn (int $sum, object $h): int => $sum + self::share((int) Addons::price($h, $sub->interval), $sub, $at), self::share((int) $sub->price_minor, $sub, $at));
        $paid = (int) $sub->price_minor + $held->sum(fn (object $h): int => (int) Addons::price($h, $sub->interval));

        // Who used a month of AI credits on the first day does not get the whole price back.
        return min($left, max(0, $paid - $this->spent($sub)));
    }

    /** What the AI credits and video minutes used in this cycle cost the platform, in paise. */
    private function spent(object $sub): int
    {
        $features = $this->db()->table('billing_plan_features')->where('plan_id', $sub->plan_id)->where('enabled', true)->whereIn('feature_key', ['ai.monthly_credits', 'calendar.video'])->pluck('feature_key')->all();
        if ($features === []) {
            return 0;
        }
        $costs = app(PlanCosts::class)->costs();
        $used = in_array('ai.monthly_credits', $features, true) ? (int) $this->db()->table('ai_credit_allocations as a')->join('ai_requests as r', 'r.id', '=', 'a.request_id')->join('ai_credit_grants as g', 'g.id', '=', 'a.grant_id')
            ->join('ai_accounts as c', 'c.id', '=', 'g.account_id')->where('c.workspace_id', $sub->workspace_id)->where('g.kind', 'included')->where('g.source', 'not like', AiPlans::TRIAL.'%')->where('g.expires_at', '>', now())
            ->where('r.status', 'completed')->selectRaw('sum(case when r.charged < a.amount then r.charged else a.amount end) as used')->value('used') : 0;
        $minutes = in_array('calendar.video', $features, true) ? (int) $this->db()->table('cal_video_usage')->where('workspace_id', $sub->workspace_id)->where('month', now()->startOfMonth()->toDateString())->sum('minutes') : 0;

        return (int) ceil($used / 1000000 * $costs['credit']) + $minutes * $costs['video_minute'];
    }

    /**
     * The part of a period's price that belongs to the time left, counted in started hours so that the amount on the
     * page and the amount that is paid are the same.
     *
     * A renewed plan keeps the day it started (the monthly AI credits count from it), so the paid period is the last
     * interval before the end.
     */
    private static function share(int $price, object $sub, ?CarbonImmutable $at = null): int
    {
        [$left, $whole] = self::hours($sub, $at);

        return $whole > 0 ? intdiv($price * $left, $whole) : 0;
    }

    /** @return array{0: int, 1: int} hours left and hours in the whole paid period */
    public static function hours(object $sub, ?CarbonImmutable $at = null): array
    {
        $end = CarbonImmutable::parse($sub->period_ends_at);
        $from = CarbonImmutable::parse($sub->period_starts_at)->max($sub->interval === 'annual' ? $end->subYearNoOverflow() : $end->subMonthNoOverflow());

        return [max(0, (int) ceil(($end->getTimestamp() - ($at ?? now())->getTimestamp()) / 3600)), (int) ceil(($end->getTimestamp() - $from->getTimestamp()) / 3600)];
    }

    public static function periodEnd(CarbonImmutable $from, string $interval): CarbonImmutable
    {
        return $interval === 'annual' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow();
    }

    public static function money(int $minor): string
    {
        return '₹'.number_format($minor / 100, 2);
    }

    // ---- What an order costs --------------------------------------------------------------------

    /**
     * $wanted says how many of each add-on there should be in the end (for a service: how many now).
     *
     * With another plan or another interval a new period starts: everything is paid for the whole of it, and what is
     * left of the old one comes back. Otherwise only the new add-ons are paid, for the time that is left.
     *
     * @param  array<string, int>  $wanted  add-on => how many
     * @return array{plan: string, plan_name: string, interval: string, wanted: array<string, int>, change: bool, from: ?string, until: ?string, credit: int, total: int, due: int, renews: int, lines: list<array<string, mixed>>}
     */
    public function quote(string $workspace, string $planId, string $interval, array $wanted = [], ?CarbonImmutable $at = null): array
    {
        if (! isset(self::INTERVALS[$interval])) {
            throw ValidationException::withMessages(['plan' => 'Choose monthly or yearly.']);
        }
        $wanted = array_filter(array_map('intval', $wanted));
        $sub = $this->current($workspace);
        // A plan the platform set up has no price yet: choosing it here starts paying for it.
        $change = ! $sub || $sub->price_minor === null || $sub->plan_id !== $planId || $sub->interval !== $interval;
        $categories = $this->categories($workspace);
        $plan = $change ? $this->catalog()->firstWhere('id', $planId) : $this->db()->table('billing_plans')->where('id', $planId)->first();
        $price = $change ? ($plan?->prices[$interval] ?? null) : (int) $sub->price_minor;
        if (! $plan || $price === null) {
            throw ValidationException::withMessages(['plan' => 'This plan is not available with that billing period.']);
        }
        $held = $sub ? $this->addons->held($workspace) : collect();
        $offered = $this->addons->offered($categories)->keyBy('id');
        $lines = $change ? [['name' => $plan->name.' plan', 'quantity' => 1, 'amount' => $price]] : [];
        foreach ($wanted as $id => $many) {
            $has = $held->where('addon_id', $id);
            $have = (int) $has->sum('quantity');
            // Not sold any more: who has it can take it along at the price it had.
            $addon = $offered[$id] ?? ($change && $many <= $have ? $has->first() : null);
            $add = $addon?->repeats && ! $change ? $many - $have : $many;
            if ($add === 0) {
                continue;
            }
            if (! $addon || $add < 0) {
                throw ValidationException::withMessages(['addons' => $add < 0 ? 'To have fewer of an add-on, stop it under Billing. It then ends with the period.' : 'An add-on you chose is not sold any more. Reload the page.']);
            }
            if (isset($addon->most) && $many > (int) $addon->most) {
                throw ValidationException::withMessages(['addons' => 'You can have '.$addon->most.' of “'.$addon->name.'” at most.']);
            }
            $each = $addon->repeats ? ($interval === 'annual' ? $addon->annual_minor : $addon->monthly_minor) : $addon->once_minor;
            if ($each === null) {
                throw ValidationException::withMessages(['addons' => '“'.$addon->name.'” has no price for this billing period.']);
            }
            $lines[] = ['name' => $addon->name, 'quantity' => $add, 'amount' => $addon->repeats && ! $change ? self::share((int) $each * $add, $sub, $at) : (int) $each * $add,
                'addon' => $id, 'feature_key' => $addon->feature_key, 'size' => $addon->amount === null ? null : (int) $addon->amount, 'repeats' => (bool) $addon->repeats,
                'monthly_minor' => $addon->monthly_minor, 'annual_minor' => $addon->annual_minor, 'once_minor' => $addon->once_minor];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['plan' => 'You have this already. Choose another plan or an add-on.']);
        }
        $credit = $change ? $this->credit($sub, $at) : 0;
        $total = array_sum(array_column($lines, 'amount'));
        // What one period costs from now on.
        $renews = $price + ($change ? 0 : $held->where('auto_renew', true)->sum(fn (object $h): int => (int) Addons::price($h, $interval)))
            + array_sum(array_map(static fn (array $l): int => ($l['repeats'] ?? false) ? (int) $l[$interval.'_minor'] * $l['quantity'] : 0, $lines));

        return ['plan' => $planId, 'plan_name' => $plan->name, 'interval' => $interval, 'wanted' => $wanted, 'change' => $change, 'from' => $sub?->id, 'until' => $sub?->period_ends_at,
            'credit' => $credit, 'total' => $total, 'due' => $total - $credit, 'renews' => $renews, 'lines' => $lines];
    }

    // ---- Paying -------------------------------------------------------------------------------

    /**
     * Carries out a quote, paid from the owner's wallet. The reference makes a repeated click safe: the same reference
     * never charges twice. The quote counts as long as the plan it started from is still the current one.
     *
     * @param  array<string, mixed>  $quote
     */
    public function buy(User $owner, string $workspace, array $quote, string $reference): object
    {
        [$invoice, $new] = $this->db()->transaction(function () use ($owner, $workspace, $quote, $reference) {
            $ws = $this->db()->table('workspaces')->where('id', $workspace)->lockForUpdate()->firstOrFail();
            $this->owned($ws, $owner, 'Only the owner of the account can change its plan.');
            if ($done = $this->db()->table('billing_invoices')->where('reference', $reference)->first()) {
                if ($done->workspace_id !== $ws->id) {
                    throw ValidationException::withMessages(['plan' => 'Reload the page and try again.']);
                }

                return [$done, false];
            }
            $current = $this->live($ws->id)->lockForUpdate()->first();
            if ($current?->id !== $quote['from'] || ($current && ! CarbonImmutable::parse($current->period_ends_at)->equalTo(CarbonImmutable::parse($quote['until'])))) {
                $quote = $this->quote($ws->id, $quote['plan'], $quote['interval'], $quote['wanted']);
            }
            $wallet = $this->wallet->lock($owner->id);
            $short = $quote['due'] - $this->wallet->spendable($wallet);
            if ($short > 0) {
                throw ValidationException::withMessages(['plan' => 'Your wallet needs '.self::money($short).' more. Add money, then try again.']);
            }

            $invoiceId = (string) Str::uuid();
            [$sub, $start, $end] = $quote['change'] ? $this->startPeriod($ws->id, $owner->id, $current, $quote) : [$current->id, CarbonImmutable::now(), CarbonImmutable::parse($current->period_ends_at)];
            foreach ($quote['lines'] as $line) {
                if (isset($line['addon'])) {
                    $this->hold($ws->id, $line, $end);
                }
            }
            if (! $quote['change']) {
                $this->event($sub, $owner->id, 'addon_paid', $current->status, $current->status, implode(', ', array_map(static fn (array $l): string => $l['quantity'].' × '.$l['name'], $quote['lines'])).', '.self::money($quote['total']).' from wallet.');
            }
            if ($quote['credit'] > 0) {
                $this->wallet->move($wallet, $quote['credit'], 'plan_credit', $invoiceId);
            }
            if ($quote['total'] > 0) {
                $this->wallet->move($wallet, -$quote['total'], $quote['change'] ? 'plan' : 'addon', $invoiceId);
            }

            return [$this->invoice($invoiceId, $ws->id, $sub, $quote['plan'], $owner->id, $quote['change'] ? ($current ? 'change' : 'new') : 'addon', $quote['interval'],
                $quote['total'], $quote['credit'], $start, $end, $reference, $quote['lines']), true];
        });
        // Assistants, monthly credits and other limits follow the new plan at once.
        $this->plans->sync($workspace);
        if ($new) {
            $what = implode(', ', array_map(static fn (array $l): string => ($l['quantity'] > 1 ? $l['quantity'].' × ' : '').$l['name'], $quote['lines'])) ?: $quote['plan_name'];
            \App\Services\Push\Alerts::people([(int) $owner->id], 'money', 'You bought '.$what, self::money($quote['total']).' from your wallet.', \App\Services\Push\Alerts::path('billing.index'), 'bought-'.$invoice->id);
            \App\Services\Push\Alerts::platform('New sale: '.self::money($quote['total']), $owner->name.': '.$what, \App\Services\Push\Alerts::path('platform.plans.index'), 'sale-'.$invoice->id);
            $this->tellAboutServices($owner, $workspace, $quote['lines']);
        }

        return $invoice;
    }

    /** @param array<string, mixed> $quote @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} */
    private function startPeriod(string $workspace, int $owner, ?object $current, array $quote): array
    {
        $start = CarbonImmutable::now();
        $end = self::periodEnd($start, $quote['interval']);
        if ($current) {
            $this->db()->table('billing_subscriptions')->where('id', $current->id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'period_ends_at' => now(), 'auto_renew' => false, 'updated_at' => now()]);
            $this->db()->table('billing_workspace_addons')->where('workspace_id', $workspace)->where('repeats', true)->where('period_ends_at', '>', now())->update(['period_ends_at' => now(), 'updated_at' => now()]);
            $this->event($current->id, $owner, 'plan_changed', $current->status, 'cancelled', 'Changed to '.$quote['plan_name'].($quote['credit'] ? '; '.self::money($quote['credit']).' unused time back to wallet.' : '.'));
        }
        $price = $quote['lines'][0]['amount'];
        $id = (string) Str::uuid();
        $this->db()->table('billing_subscriptions')->insert([
            'id' => $id, 'workspace_id' => $workspace, 'plan_id' => $quote['plan'], 'status' => 'active',
            'period_starts_at' => $start, 'period_ends_at' => $end, 'currency' => self::CURRENCY, 'interval' => $quote['interval'],
            'price_minor' => $price, 'auto_renew' => true, 'payer_user_id' => $owner, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->event($id, $owner, $quote['total'] > 0 ? 'wallet_paid' : 'free_activated', null, 'active', $quote['plan_name'].' '.strtolower(self::INTERVALS[$quote['interval']]).', '.self::money($quote['total']).' from wallet.');

        return [$id, $start, $end];
    }

    /** @param array<string, mixed> $line */
    private function hold(string $workspace, array $line, CarbonImmutable $end): void
    {
        $this->db()->table('billing_workspace_addons')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            // It may have been deleted while the payment was on its way.
            'addon_id' => $this->db()->table('billing_addons')->where('id', $line['addon'])->value('id'),
            'name' => $line['name'], 'feature_key' => $line['feature_key'], 'amount' => $line['size'], 'repeats' => $line['repeats'], 'quantity' => $line['quantity'],
            'monthly_minor' => $line['monthly_minor'], 'annual_minor' => $line['annual_minor'], 'once_minor' => $line['once_minor'],
            'auto_renew' => $line['repeats'], 'period_ends_at' => $line['repeats'] ? $end : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A service is done by hand, so the platform owner gets to know about it. @param list<array<string, mixed>> $lines */
    private function tellAboutServices(User $owner, string $workspace, array $lines): void
    {
        $services = array_values(array_filter($lines, static fn (array $l): bool => isset($l['addon']) && $l['feature_key'] === null));
        $to = $services === [] ? [] : User::on(config('tenancy.database.central_connection'))->where('role', 'super_admin')->whereNotNull('email_verified_at')->pluck('email')->all();
        if ($to !== []) {
            rescue(fn () => Mail::to($to)->queue(new AddonBoughtMail(array_map(static fn (array $l): string => $l['quantity'].' × '.$l['name'], $services),
                (string) $this->db()->table('workspaces')->where('id', $workspace)->value('name'), (string) $owner->email, route('platform.plans.index').'#to-do')));
        }
    }

    private function owned(object $workspace, User $owner, string $otherwise): void
    {
        if ((int) $workspace->owner_id !== (int) $owner->id) {
            throw ValidationException::withMessages(['plan' => $otherwise]);
        }
    }

    public function setAutoRenew(User $owner, object $workspace, bool $on): void
    {
        $this->db()->transaction(function () use ($owner, $workspace, $on) {
            $ws = $this->db()->table('workspaces')->where('id', $workspace->id)->lockForUpdate()->firstOrFail();
            $this->owned($ws, $owner, 'Only the owner of the account can change renewal.');
            $sub = $this->current($ws->id);
            if (! $sub || $sub->price_minor === null) {
                throw ValidationException::withMessages(['plan' => 'Choose a plan here first; this one was set up by the platform.']);
            }
            $this->db()->table('billing_subscriptions')->where('id', $sub->id)->update(['auto_renew' => $on, 'payer_user_id' => $owner->id, 'cancelled_at' => $on ? null : now(), 'renewal_failed_at' => null, 'updated_at' => now()]);
            $this->event($sub->id, $owner->id, $on ? 'renewal_on' : 'renewal_off', $sub->status, $sub->status, $on ? 'Renews from wallet.' : 'Ends at period end.');
        });
    }

    /** An add-on that is stopped stays until the period ends. Returns it, or null when this workspace does not have it. */
    public function setAddonRenew(User $owner, object $workspace, string $held, bool $on): ?object
    {
        $this->owned($workspace, $owner, 'Only the owner of the account can change add-ons.');
        $row = $this->addons->held($workspace->id)->firstWhere('id', $held);
        if ($row) {
            $this->db()->table('billing_workspace_addons')->where('id', $row->id)->update(['auto_renew' => $on, 'updated_at' => now()]);
        }

        return $row;
    }

    // ---- Renewing -----------------------------------------------------------------------------

    /** Hourly: renew plans that end soon from the owner's wallet. Owners who need to add money hear about it days before (DripMails). */
    public function renewDue(): array
    {
        $stats = ['renewed' => 0, 'short' => 0];
        $due = $this->db()->table('billing_subscriptions')->where('status', 'active')->where('auto_renew', true)->whereNull('cancelled_at')
            ->where('period_ends_at', '>', now())->where('period_ends_at', '<=', now()->addHours(self::RENEW_AHEAD_HOURS))->orderBy('period_ends_at')->limit(500)->get();
        foreach ($due as $sub) {
            if ($result = $this->renew($sub->id)) {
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
            [$name, $price] = $this->sold($sub);
            $owner = $ws ? User::on(config('tenancy.database.central_connection'))->find($ws->owner_id) : null;
            $addons = $this->renewing($sub);
            $total = (int) $price + $addons->sum(fn (object $h): int => (int) Addons::price($h, $sub->interval));
            if (! $owner || $price === null || (int) $sub->payer_user_id !== (int) $owner->id) {
                // The workspace changed owner, or the plan has no price for this period any more: it ends at period end.
                $this->db()->table('billing_subscriptions')->where('id', $sub->id)->update(['auto_renew' => false, 'updated_at' => now()]);
                $this->event($sub->id, null, 'renewal_stopped', 'active', 'active', 'Owner changed or plan without a price.');
                $mail = $owner ? [$owner, 'stopped', $sub, $name, (int) ($price ?? $sub->price_minor)] : null;

                return 'short';
            }
            $wallet = $this->wallet->lock($owner->id);
            if ($total > $this->wallet->spendable($wallet)) {
                if (! $sub->renewal_failed_at) {
                    $mail = [$owner, 'failed', $sub, $name, $total];
                }
                $this->db()->table('billing_subscriptions')->where('id', $sub->id)->update(['renewal_failed_at' => now(), 'updated_at' => now()]);

                return 'short';
            }
            $from = CarbonImmutable::parse($sub->period_ends_at);
            $end = self::periodEnd($from, $sub->interval);
            $invoiceId = (string) Str::uuid();
            if ($total > 0) {
                $this->wallet->move($wallet, -$total, 'plan', $invoiceId);
            }
            // The period start stays: monthly AI credits keep counting from it.
            $this->db()->table('billing_subscriptions')->where('id', $sub->id)->update(['period_ends_at' => $end, 'price_minor' => $price, 'renewal_failed_at' => null, 'updated_at' => now()]);
            $this->db()->table('billing_workspace_addons')->whereIn('id', $addons->pluck('id'))->update(['period_ends_at' => $end, 'updated_at' => now()]);
            $this->event($sub->id, null, 'renewed', 'active', 'active', 'Renewed until '.$end->toDateString().', '.self::money($total).' from wallet.');
            $lines = [['name' => $name.' plan', 'quantity' => 1, 'amount' => $price], ...$addons->map(fn (object $h): array => ['name' => $h->name, 'quantity' => (int) $h->quantity, 'amount' => (int) Addons::price($h, $sub->interval)])->all()];
            $this->invoice($invoiceId, $sub->workspace_id, $sub->id, $sub->plan_id, $owner->id, 'renewal', $sub->interval, $total, 0, $from, $end, 'renewal:'.$sub->id.':'.$from->getTimestamp(), $lines);
            $mail = [$owner, 'renewed', $sub, $name, $total, $end];

            return 'renewed';
        });
        if ($mail) {
            $this->mail(...$mail);
        }

        return $result;
    }

    /** Name and price of the plan version someone has, on sale or not. @return array{0: string, 1: ?int} */
    private function sold(object $sub): array
    {
        $price = $this->db()->table('billing_plan_prices')->where(['plan_id' => $sub->plan_id, 'currency' => self::CURRENCY, 'interval' => $sub->interval])->value('amount_minor');

        return [(string) $this->db()->table('billing_plans')->where('id', $sub->plan_id)->value('name'), $price === null ? null : (int) $price];
    }

    /** Add-ons that go on with the plan. */
    private function renewing(object $sub): Collection
    {
        return $this->addons->held($sub->workspace_id)->where('auto_renew', true)->filter(fn (object $h): bool => Addons::price($h, $sub->interval) !== null)->values();
    }

    /** What the next period of this plan costs, add-ons included; null when it cannot renew. */
    public function nextPrice(object $sub): ?int
    {
        [, $price] = $this->sold($sub);

        return $price === null ? null : $price + $this->renewing($sub)->sum(fn (object $h): int => (int) Addons::price($h, $sub->interval));
    }

    private function mail(User $owner, string $kind, object $sub, ?string $planName, int $price, ?CarbonImmutable $until = null): void
    {
        $name = (string) $this->db()->table('workspaces')->where('id', $sub->workspace_id)->value('name');
        [$title, $body] = match ($kind) {
            'renewed' => ['Your '.$planName.' plan is renewed', self::money($price).' from your wallet.'],
            'failed' => ['Your '.$planName.' plan could not renew', 'Your wallet needs '.self::money($price).'. Add money to keep your plan.'],
            default => ['Your '.$planName.' plan will not renew', 'It ends with the time you paid for. Choose a plan to go on.'],
        };
        \App\Services\Push\Alerts::people([(int) $owner->id], 'money', $title, $body, \App\Services\Push\Alerts::path($kind === 'failed' ? 'wallet.index' : 'billing.index'), 'renewal-'.$sub->id);
        Mail::to($owner->email)->queue(new BillingRenewalMail($kind, $name, (string) $planName, self::money($price),
            ($until ?? CarbonImmutable::parse($sub->period_ends_at))->toFormattedDateString(), app(ToolSwitches::class)->on('billing') ? route('billing.index', ['workspace' => $sub->workspace_id]) : null));
    }

    // ---- Records ------------------------------------------------------------------------------

    /** @param list<array<string, mixed>> $lines */
    private function invoice(string $id, string $workspace, string $sub, string $plan, int $payer, string $kind, string $interval, int $amount, int $credit, CarbonImmutable $start, CarbonImmutable $end, string $reference, array $lines): object
    {
        $this->db()->table('billing_invoices')->insert([
            'id' => $id, 'number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)), 'workspace_id' => $workspace,
            'subscription_id' => $sub, 'plan_id' => $plan, 'payer_user_id' => $payer, 'kind' => $kind, 'currency' => self::CURRENCY,
            'interval' => $interval, 'amount_minor' => $amount, 'credit_minor' => $credit, 'period_starts_at' => $start, 'period_ends_at' => $end,
            'reference' => $reference, 'lines' => json_encode(array_map(static fn (array $l): array => ['name' => $l['name'], 'quantity' => $l['quantity'], 'amount' => $l['amount']], $lines), JSON_UNESCAPED_UNICODE), 'created_at' => now(),
        ]);

        return $this->db()->table('billing_invoices')->where('id', $id)->first();
    }

    private function event(string $sub, ?int $actor, string $key, ?string $from, string $to, string $reason): void
    {
        $this->db()->table('billing_subscription_events')->insert(['subscription_id' => $sub, 'actor_id' => $actor, 'event_key' => $key,
            'from_status' => $from, 'to_status' => $to, 'reason' => $reason, 'created_at' => now()]);
    }
}
