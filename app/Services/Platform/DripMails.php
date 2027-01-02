<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Mail\DripMail;
use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Billing\WalletBilling;
use App\Services\ToolSwitches;
use App\Services\WalletService;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Reminders that go out by themselves: around a free trial, before a renewal the wallet cannot pay, and when the wallet
 * falls below the minimum. The platform owner switches each one on or off and writes its days and words (Platform → Mail).
 *
 * Each occasion is written down first (platform_mails, unique), so nobody gets the same mail twice. Nobody gets more
 * than one of these in 20 hours; what waits goes out later if it is still true then.
 */
final class DripMails
{
    public const SETTING = 'drip_mails';

    private const QUIET_HOURS = 20;

    /** What can be written in the words. */
    public const WORDS = ['name' => 'First name', 'plan' => 'Plan', 'left' => 'Time left, like “3 days”', 'date' => 'End or renewal date', 'price' => 'Price of the plan', 'balance' => 'Money in the wallet', 'minimum' => 'The minimum you set', 'platform' => 'Your platform’s name'];

    /** days: when, in days before the end (before) or after it (after). */
    public const RULES = [
        'trial_started' => ['title' => 'Free trial started', 'when' => 'At once', 'days' => null, 'button' => 'Open my account', 'to' => 'home',
            'subject' => 'Your free trial of {plan} has started', 'body' => "Hello {name},\n\nYou can use {plan} until {date} without paying. We did not ask for a card, so nothing is charged when it ends.\n\nA good first step: make your site or booking page, and look at it on your phone."],
        'trial_ending' => ['title' => 'Free trial ends soon', 'when' => 'Days before the end', 'days' => [7, 3, 1], 'button' => 'Keep my plan', 'to' => 'plans',
            'subject' => '{left} left in your free trial', 'body' => "Hello {name},\n\nYour free trial of {plan} ends on {date}. To keep everything {plan} has, choose it for {price} a month.\n\nIf you do nothing, you go on with what is free. Nothing you made is deleted."],
        'trial_ended' => ['title' => 'Free trial ended', 'when' => 'Days after the end', 'days' => [0, 3], 'button' => 'See plans', 'to' => 'plans',
            'subject' => 'Your free trial of {plan} has ended', 'body' => "Hello {name},\n\nYour free trial ended on {date}. Everything you made is still there, and what is free keeps working.\n\nYou can go on with {plan} for {price} a month whenever you like."],
        'renewal_short' => ['title' => 'Wallet too low for the renewal', 'when' => 'Days before the renewal', 'days' => [7, 3], 'button' => 'Add money', 'to' => 'wallet',
            'subject' => 'Add money to renew your {plan} plan', 'body' => "Hello {name},\n\nYour {plan} plan renews on {date} for {price} from your wallet. Your wallet has {balance}.\n\nAdd money before then to keep your plan without a break."],
        'low_balance' => ['title' => 'Wallet below the minimum', 'when' => 'Once, until there is enough again', 'days' => null, 'button' => 'Add money', 'to' => 'wallet',
            'subject' => 'Your wallet is down to {balance}', 'body' => "Hello {name},\n\nYour wallet has {balance}. We suggest at least {minimum}, so your plan, AI credits and parcel fees can be paid without a break."],
    ];

    /** After a plan was paid the wallet is often empty, and that is fine for a while. */
    private const REST_DAYS = 3;

    public function __construct(private readonly PlatformSettingsRepository $settings, private readonly WalletBilling $billing, private readonly WalletService $wallet, private readonly ToolSwitches $tools) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** @return array{minimum: int, rules: array<string, array{on: bool, days: ?list<int>, subject: string, body: string}>} */
    public function rules(): array
    {
        $saved = $this->settings->read(self::SETTING);
        $rules = [];
        foreach (self::RULES as $key => $rule) {
            $own = (array) ($saved['rules'][$key] ?? []);
            $rules[$key] = ['on' => (bool) ($own['on'] ?? true), 'days' => $rule['days'] === null ? null : array_map('intval', (array) ($own['days'] ?? $rule['days'])),
                'subject' => (string) ($own['subject'] ?? $rule['subject']), 'body' => (string) ($own['body'] ?? $rule['body'])];
        }

        return ['minimum' => (int) ($saved['minimum'] ?? 20000), 'rules' => $rules];
    }

    /** @param array{on: bool, days: ?list<int>, subject: string, body: string} $rule */
    public function saveRule(string $key, array $rule, ?int $minimum, int $by): void
    {
        $this->db()->transaction(function () use ($key, $rule, $minimum, $by): void {
            $this->db()->table('platform_settings')->where('key', self::SETTING)->lockForUpdate()->first();
            $saved = $this->settings->read(self::SETTING);
            $saved['rules'][$key] = $rule;
            if ($minimum !== null) {
                $saved['minimum'] = $minimum;
            }
            $this->settings->write(self::SETTING, $saved, $by);
        });
    }

    /** Hourly. @return array<string, int> how many of each went out */
    public function run(): array
    {
        $set = $this->rules();
        $on = array_filter($set['rules'], static fn (array $r): bool => $r['on']);
        $sent = [];
        foreach (['trial_ending' => $this->trialsEnding(...), 'trial_ended' => $this->trialsEnded(...), 'renewal_short' => $this->renewalsShort(...)] as $key => $find) {
            if (isset($on[$key]) && $on[$key]['days'] !== []) {
                $sent[$key] = $find($on[$key]['days']);
            }
        }
        // Also while it is off: who has enough again is ready for the next time.
        $sent['low_balance'] = $this->lowBalances($set['minimum'], isset($on['low_balance']));

        return array_filter($sent);
    }

    /** Right after somebody started a trial. */
    public function trialStarted(User $user, object $sub): void
    {
        if ($this->rules()['rules']['trial_started']['on']) {
            $this->send($user, 'trial_started', $sub->id, $this->about($sub), quiet: false);
        }
    }

    /** What the owner sees when they send one to themselves. */
    public function sample(User $to, string $key): void
    {
        $this->mail($to, $key, ['plan' => 'All in one', 'left' => '3 days', 'date' => now()->addDays(3)->format('j M Y'), 'price' => WalletBilling::money(149900), 'balance' => WalletBilling::money(4500)], null);
    }

    // ---- Who gets one -------------------------------------------------------------------------

    /** @param list<int> $days */
    private function trialsEnding(array $days): int
    {
        $sent = 0;
        foreach ($this->db()->table('billing_subscriptions')->where('status', 'trialing')->where('period_ends_at', '>', now())->where('period_ends_at', '<=', now()->addDays(max($days)))->orderBy('period_ends_at')->limit(1000)->get() as $sub) {
            $day = $this->before($sub->period_ends_at, $days);
            $sent += $day !== null && ($user = $this->owner($sub->workspace_id)) && $this->send($user, 'trial_ending', $sub->id.':'.$day, $this->about($sub)) ? 1 : 0;
        }

        return $sent;
    }

    /** @param list<int> $days */
    private function trialsEnded(array $days): int
    {
        $sent = 0;
        // Two days of grace: a mail that is later than that no longer says something new.
        foreach ($this->db()->table('billing_trials as t')->join('billing_subscriptions as s', 's.id', '=', 't.subscription_id')->whereIn('s.status', ['trialing', 'expired'])
            ->where('s.period_ends_at', '<=', now())->where('s.period_ends_at', '>', now()->subDays(max($days) + 2))->orderBy('s.period_ends_at')->limit(1000)->get(['s.*', 't.user_id']) as $sub) {
            $since = intdiv((int) now()->getTimestamp() - CarbonImmutable::parse($sub->period_ends_at)->getTimestamp(), 86400);
            $day = collect($days)->filter(static fn (int $d): bool => $d <= $since && $since < $d + 2)->max();
            if ($day === null || $this->billing->current($sub->workspace_id) !== null) {
                continue;
            }
            $sent += ($user = $this->owner($sub->workspace_id)) && $this->send($user, 'trial_ended', $sub->id.':'.$day, $this->about($sub)) ? 1 : 0;
        }

        return $sent;
    }

    /** @param list<int> $days */
    private function renewalsShort(array $days): int
    {
        $sent = 0;
        foreach ($this->db()->table('billing_subscriptions')->where('status', 'active')->where('auto_renew', true)->whereNull('cancelled_at')->where('period_ends_at', '>', now()->addHours(WalletBilling::RENEW_AHEAD_HOURS))
            ->where('period_ends_at', '<=', now()->addDays(max($days)))->orderBy('period_ends_at')->limit(1000)->get() as $sub) {
            $price = $this->billing->nextPrice($sub);
            $day = $this->before($sub->period_ends_at, $days);
            if ($day === null || ! $price || ! ($user = $this->owner($sub->workspace_id)) || ($has = $this->has((int) $user->id)) >= $price) {
                continue;
            }
            $sent += $this->send($user, 'renewal_short', $sub->id.':'.CarbonImmutable::parse($sub->period_ends_at)->getTimestamp().':'.$day, ['price' => WalletBilling::money($price), 'balance' => WalletBilling::money($has)] + $this->about($sub)) ? 1 : 0;
        }

        return $sent;
    }

    /** People who pay something from their wallet: a plan that renews, or fees for parcels. */
    private function lowBalances(int $minimum, bool $on): int
    {
        $open = $this->db()->table('platform_mails')->where('rule', 'low_balance')->whereNull('closed_at')->pluck('id', 'user_id');
        foreach ($open as $user => $id) {
            if ($this->has((int) $user) >= $minimum) {
                $this->db()->table('platform_mails')->where('id', $id)->update(['closed_at' => now()]);
                unset($open[$user]);
            }
        }
        if (! $on || $minimum <= 0) {
            return 0;
        }
        $payers = $this->db()->table('billing_subscriptions as s')->join('workspaces as w', 'w.id', '=', 's.workspace_id')->where('s.status', 'active')->where('s.auto_renew', true)->whereNull('s.cancelled_at')->where('s.price_minor', '>', 0)->where('s.period_ends_at', '>', now())->pluck('w.owner_id')
            ->merge($this->db()->table('wallet_ledger')->whereIn('source_type', ['parcel_fee', 'parcel_ship'])->where('created_at', '>', now()->subDays(30))->distinct()->pluck('user_id'))->unique();
        $rest = $this->db()->table('wallet_ledger')->whereIn('source_type', ['plan', 'addon'])->where('created_at', '>', now()->subDays(self::REST_DAYS))->distinct()->pluck('user_id')->flip();
        $sent = 0;
        foreach ($payers as $id) {
            if (isset($open[$id]) || $rest->has($id) || ($has = $this->has((int) $id)) >= $minimum || $this->wallet->closing((int) $id) || ! ($user = $this->person((int) $id))) {
                continue;
            }
            $times = $this->db()->table('platform_mails')->where(['user_id' => $id, 'rule' => 'low_balance'])->count();
            $sent += $this->send($user, 'low_balance', 'low:'.$times, ['balance' => WalletBilling::money($has)]) ? 1 : 0;
        }

        return $sent;
    }

    // ---- Sending ------------------------------------------------------------------------------

    /** @param array<string, string> $words */
    private function send(User $user, string $rule, string $mark, array $words, bool $quiet = true): bool
    {
        $log = $this->db()->table('platform_mails');
        if ((clone $log)->where(['user_id' => $user->id, 'rule' => $rule, 'mark' => $mark])->exists()
            || ($quiet && (clone $log)->where('user_id', $user->id)->where('created_at', '>', now()->subHours(self::QUIET_HOURS))->exists())) {
            return false;
        }
        $row = ['user_id' => $user->id, 'rule' => $rule, 'mark' => $mark];
        if (! (clone $log)->insertOrIgnore($row + ['email' => $user->email, 'subject' => mb_substr($this->fill($this->rules()['rules'][$rule]['subject'], $user, $words), 0, 250), 'created_at' => now()])) {
            return false;
        }
        \App\Services\Push\Alerts::people([(int) $user->id], 'money', $this->fill($this->rules()['rules'][$rule]['subject'], $user, $words), 'Tap to see it.',
            \App\Services\Push\Alerts::path(['home' => 'dashboard', 'wallet' => 'wallet.index'][self::RULES[$rule]['to']] ?? 'billing.index'), 'drip-'.$rule);
        try {
            $this->mail($user, $rule, $words, $mark);
        } catch (\Throwable $failure) {
            // Not handed over: the next round tries again.
            (clone $log)->where($row)->delete();
            report($failure);

            return false;
        }

        return true;
    }

    /** @param array<string, string> $words */
    private function mail(User $user, string $key, array $words, ?string $mark): void
    {
        $rule = $this->rules()['rules'][$key];
        $mail = new DripMail(($mark === null ? 'Example: ' : '').$this->fill($rule['subject'], $user, $words), $this->fill($rule['body'], $user, $words), $this->link(self::RULES[$key]['to']), self::RULES[$key]['button']);
        $mark === null ? Mail::to($user->email)->sendNow($mail) : Mail::to($user->email)->queue($mail);
    }

    /** @param array<string, string> $words */
    private function fill(string $text, User $user, array $words): string
    {
        $words += ['name' => explode(' ', trim((string) $user->name))[0] ?: 'there', 'minimum' => WalletBilling::money($this->rules()['minimum']), 'platform' => (string) config('platform.name')];

        return strtr($text, collect(self::WORDS)->mapWithKeys(static fn ($_, string $word): array => ['{'.$word.'}' => $words[$word] ?? ''])->all());
    }

    private function link(string $to): ?string
    {
        return match (true) {
            $to === 'home' => route('dashboard'),
            ! $this->tools->on('billing') => null,
            $to === 'wallet' && $this->tools->on('wallet.deposit') => route('wallet.index').'#add-money',
            default => route($to === 'plans' ? 'billing.checkout' : 'billing.index'),
        };
    }

    /** @return array<string, string> */
    private function about(object $sub): array
    {
        $plan = $this->db()->table('billing_plans')->where('id', $sub->plan_id)->value('name');
        $price = $this->db()->table('billing_plan_prices')->where(['plan_id' => $sub->plan_id, 'currency' => WalletBilling::CURRENCY, 'interval' => $sub->interval ?? 'monthly'])->value('amount_minor');
        $end = CarbonImmutable::parse($sub->period_ends_at);
        $days = max(1, (int) ceil(($end->getTimestamp() - now()->getTimestamp()) / 86400));

        return ['plan' => (string) $plan, 'price' => WalletBilling::money((int) $price), 'date' => $end->setTimezone(app(Clock::class)->zone())->format('j M Y'), 'left' => $days.($days === 1 ? ' day' : ' days')];
    }

    /** The reminder that is due: the smallest number of days that is not over yet. @param list<int> $days */
    private function before(string $end, array $days): ?int
    {
        $left = (CarbonImmutable::parse($end)->getTimestamp() - now()->getTimestamp()) / 86400;

        return collect($days)->filter(static fn (int $d): bool => $left <= $d)->min();
    }

    private function owner(string $workspace): ?User
    {
        return $this->person((int) $this->db()->table('workspaces')->where('id', $workspace)->value('owner_id'));
    }

    private function person(int $id): ?User
    {
        $user = User::on(config('tenancy.database.central_connection'))->whereNotNull('email_verified_at')->find($id);

        // Who was locked out cannot do what the mail asks for.
        return $user?->getAttribute('suspended_at') === null ? $user : null;
    }

    private function has(int $user): int
    {
        $account = $this->db()->table('wallet_accounts')->where('user_id', $user)->first();

        return $account ? max(0, (int) $account->balance_minor - (int) $account->security_fee_minor) : 0;
    }
}
