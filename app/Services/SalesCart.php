<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Services\Billing\Addons;
use App\Services\Billing\WalletBilling;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * What a visitor wants to buy before they have an account: a plan, how often they pay, and add-ons. It lives in the
 * session and holds no price: prices are read again on every page, and /billing/checkout counts the order itself.
 *
 * People often confirm their email in another browser, where the session is a new one. So the choice is also kept under
 * their account from the moment they sign up or log in.
 */
final class SalesCart
{
    private const SESSION = 'sales_cart';

    private const KEPT_DAYS = 7;

    public function __construct(private readonly WalletBilling $billing, private readonly Addons $addons, private readonly ToolSwitches $tools) {}

    public function plans(): Collection
    {
        return $this->billing->catalog();
    }

    /** Puts a plan in the cart; false when it is not on sale. Add-ons that do not fit the new plan go. */
    public function choose(Request $r, string $plan, ?string $interval = null): bool
    {
        $found = $this->plans()->firstWhere('id', $plan);
        if ($found === null) {
            return false;
        }
        $now = $this->raw($r);
        $this->put($r, $plan, $interval ?? $now['interval'] ?? 'monthly', $now['addons'] ?? []);

        return true;
    }

    /** One more thing beside the plan. Without a plan the recommended one that fits comes along, because an add-on needs one. */
    public function add(Request $r, string $addon): bool
    {
        $now = $this->raw($r);
        $plans = $this->plans();
        // The plan in the cart first, then the recommended ones.
        $order = $plans->sortByDesc(fn (object $p): int => $p->id === ($now['plan'] ?? null) ? 2 : (int) $p->highlighted)->values();
        $plan = $order->first(fn (object $p): bool => $this->offered($p)->contains('id', $addon));
        if ($plan === null) {
            return false;
        }
        $this->put($r, $plan->id, $now['interval'] ?? 'monthly', [$addon => 1] + ($now['addons'] ?? []));

        return true;
    }

    /** @param array<string, mixed> $addons add-on => how many */
    public function put(Request $r, string $plan, string $interval, array $addons): void
    {
        $r->session()->put(self::SESSION, ['plan' => $plan, 'interval' => $interval, 'addons' => array_filter(array_map('intval', $addons), static fn (int $n): bool => $n > 0)]);
    }

    public function clear(Request $r, ?User $user = null): void
    {
        $r->session()->forget(self::SESSION);
        if ($user !== null) {
            Cache::forget(self::key($user));
        }
    }

    /**
     * The cart with today's prices, or null when there is nothing in it that is still on sale.
     *
     * @return ?array{plan: object, interval: string, price: int, intervals: array<string, int>, offered: Collection, lines: list<array{name: string, amount: int, once: bool}>, addons: array<string, int>, total: int, renews: int, until: string}
     */
    public function read(Request $r): ?array
    {
        $raw = $this->raw($r);
        $plan = $raw === null ? null : $this->plans()->firstWhere('id', $raw['plan']);
        if ($plan === null) {
            return null;
        }
        // A plan may be sold for one of the two periods only.
        $interval = isset($plan->prices[$raw['interval']]) ? $raw['interval'] : (string) array_key_first($plan->prices);
        $offered = $this->offered($plan)->map(function (object $a) use ($interval, $raw): object {
            $a = clone $a;
            $each = $a->repeats ? ($interval === 'annual' ? $a->annual_minor : $a->monthly_minor) : $a->once_minor;
            $a->each = $each === null ? null : (int) $each;
            $a->want = min((int) ($raw['addons'][$a->id] ?? 0), (int) ($a->most ?? 1000));

            return $a;
        })->filter(fn (object $a): bool => $a->each !== null)->values();
        $lines = [['name' => $plan->name.' plan, '.($interval === 'annual' ? '1 year' : '1 month'), 'amount' => $plan->prices[$interval], 'once' => false]];
        $renews = $plan->prices[$interval];
        $addons = [];
        foreach ($offered->where('want', '>', 0) as $a) {
            $lines[] = ['name' => ($a->want > 1 ? $a->want.' × ' : '').$a->name, 'amount' => $a->each * $a->want, 'once' => ! $a->repeats];
            $renews += $a->repeats ? $a->each * $a->want : 0;
            $addons[$a->id] = $a->want;
        }

        return ['plan' => $plan, 'interval' => $interval, 'price' => $plan->prices[$interval], 'intervals' => $plan->prices, 'offered' => $offered, 'lines' => $lines, 'addons' => $addons,
            'total' => array_sum(array_column($lines, 'amount')), 'renews' => $renews, 'until' => WalletBilling::periodEnd(CarbonImmutable::now(), $interval)->format('j M Y')];
    }

    public function count(Request $r): int
    {
        $raw = $r->hasSession() ? $this->raw($r) : null;

        return $raw === null ? 0 : 1 + count($raw['addons'] ?? []);
    }

    /** The page that takes the payment, with this cart filled in. */
    public function payUrl(Request $r): ?string
    {
        $cart = $this->read($r);

        return $cart === null ? null : route('billing.checkout', array_filter(['plan' => $cart['plan']->id, 'interval' => $cart['interval'], 'addons' => $cart['addons']]));
    }

    /** Called when somebody signed up or logged in, so that the choice is there in any browser. */
    public function keep(Request $r, User $user): void
    {
        if ($raw = $this->raw($r)) {
            Cache::put(self::key($user), $raw, now()->addDays(self::KEPT_DAYS));
        }
    }

    /** Where somebody who just confirmed their email goes on paying, or null when they chose nothing. */
    public function resume(Request $r, User $user): ?string
    {
        if ($this->raw($r) === null && is_array($kept = Cache::get(self::key($user)))) {
            $r->session()->put(self::SESSION, $kept);
        }

        return $this->payUrl($r);
    }

    /** Add-ons that make sense with this plan. */
    private function offered(object $plan): Collection
    {
        $kinds = $plan->category === 'all' ? WalletBilling::CATEGORIES : [$plan->category];

        return $this->addons->offered($kinds)->reject(fn (object $a): bool => $a->feature_key !== null && $this->tools->hidesFeature($a->feature_key))->values();
    }

    /** @return ?array{plan: string, interval: string, addons: array<string, int>} */
    private function raw(Request $r): ?array
    {
        $raw = $r->session()->get(self::SESSION);

        return is_array($raw) && isset($raw['plan'], $raw['interval']) ? $raw : null;
    }

    private static function key(User $user): string
    {
        return 'sales-cart:'.$user->getKey();
    }
}
