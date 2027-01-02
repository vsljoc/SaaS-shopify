<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Billing\FeatureCatalog;
use App\Models\BillingAddon;
use App\Models\BillingPlan;
use App\Repositories\PlatformSettingsRepository;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * What a plan or an add-on costs the platform when a buyer uses all of it, and what is left of the price after GST and
 * the payment fee. Nothing that would lose money then can be put on sale. The costs are the platform owner's own
 * numbers (Platform → Plans → Costs & free trial); the defaults are careful guesses.
 */
final class PlanCosts
{
    public const SETTING = 'plan_costs';

    /** All in paise a month, except the two percentages (in hundredths of a percent) and the dollar. */
    public const DEFAULTS = [
        'account' => 3000, 'site' => 1500, 'gigabyte' => 1500, 'seat' => 500, 'credit' => 25, 'video_minute' => 10,
        'marketplace' => 1000, 'order' => 2, 'gst' => 1800, 'gateway' => 236, 'dollar' => 10000,
    ];

    /** Limits that cost money for each one more: without a number nobody knows what they cost. */
    private const COUNTED = [
        'sites.count' => 'site', 'storage.media_bytes' => 'gigabyte', 'staff.seats' => 'seat', 'ai.monthly_credits' => 'credit',
        'calendar.video' => 'video_minute', 'inventory.marketplaces' => 'marketplace', 'inventory.orders' => 'order',
    ];

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** @return array<string, int> */
    public function costs(): array
    {
        $saved = $this->settings->read(self::SETTING);

        return array_map('intval', array_intersect_key($saved, self::DEFAULTS) + self::DEFAULTS);
    }

    /** @param array<string, int> $costs */
    public function save(array $costs, int $by): void
    {
        $this->settings->write(self::SETTING, array_intersect_key($costs, self::DEFAULTS), $by);
    }

    /** What stays of a price after the GST in it and the payment fee. */
    public function net(int $price): int
    {
        $c = $this->costs();

        return (int) floor($price * 10000 / (10000 + $c['gst']) - $price * $c['gateway'] / 10000);
    }

    /** Credits to write for each dollar a model costs for a million tokens, so that a credit never costs more than set here. */
    public function creditsPerDollar(): int
    {
        $c = $this->costs();

        return (int) ceil($c['dollar'] / max(1, $c['credit']));
    }

    /**
     * What a month costs at most; null when something that costs money has no limit.
     *
     * @param  array<string, ?int>  $features  what is switched on => how much
     */
    public function month(array $features, bool $account = true): ?int
    {
        $c = $this->costs();
        $sum = $account ? (float) $c['account'] : 0.0;
        foreach (self::COUNTED as $key => $unit) {
            if (! array_key_exists($key, $features)) {
                continue;
            }
            if ($features[$key] === null) {
                return null;
            }
            $sum += $c[$unit] * ($key === 'storage.media_bytes' ? $features[$key] / 1024 ** 3 : $features[$key]);
        }

        return (int) ceil($sum);
    }

    /** What is left of a month when all of it is used; null when that is not known. @param array<string, ?int> $features */
    public function left(array $features, ?int $price, string $interval, bool $account = true): ?int
    {
        $cost = $this->month($features, $account);

        return $cost === null || $price === null ? null : intdiv($this->net($price), $interval === 'annual' ? 12 : 1) - $cost;
    }

    /**
     * Why this cannot be on sale, in words; null when it earns money. A price of 0 is a decision of its own and is let through.
     *
     * @param  array<string, ?int>  $features
     * @param  array<string, ?int>  $prices  monthly and annual, in paise
     */
    public function refusal(array $features, array $prices, bool $account = true): ?string
    {
        $prices = array_filter($prices);
        if ($prices === []) {
            return null;
        }
        if (($cost = $this->month($features, $account)) === null) {
            $open = array_keys(array_filter(self::COUNTED, static fn (string $unit, string $key): bool => array_key_exists($key, $features) && $features[$key] === null, ARRAY_FILTER_USE_BOTH));

            return 'Write a limit for '.implode(' and ', array_map(static fn (string $key): string => '“'.FeatureCatalog::label($key).'”', $open)).'. It costs you money for each one, so without a limit this could lose money.';
        }
        foreach ($prices as $interval => $price) {
            $left = $this->left($features, $price, $interval, $account);
            if ($left < 0) {
                return 'At '.WalletBilling::money($price).' '.($interval === 'annual' ? 'a year' : 'a month').' you would lose '.WalletBilling::money(-$left).' a month when all of it is used. Charge at least '
                    .WalletBilling::money($this->least($cost, $interval)).', or give less.';
            }
        }

        return null;
    }

    /** The lowest price in full rupees that covers this cost. */
    private function least(int $month, string $interval): int
    {
        $need = $month * ($interval === 'annual' ? 12 : 1);
        $price = (int) ceil($need / max(1, $this->net(1000000)) * 10000) * 100;
        while ($this->net($price) < $need) {
            $price += 100;
        }

        return $price;
    }

    /** @return array<string, ?int> what a plan has switched on */
    public static function of(BillingPlan $plan): array
    {
        return $plan->features->where('enabled', true)->mapWithKeys(static fn ($f): array => [$f->feature_key => $f->limit_quantity === null ? null : (int) $f->limit_quantity])->all();
    }

    public function plan(BillingPlan $plan): ?string
    {
        $plan->loadMissing(['features', 'prices']);

        return $this->refusal(self::of($plan), ['monthly' => $plan->priceFor('INR', 'monthly'), 'annual' => $plan->priceFor('INR', 'annual')]);
    }

    /** A service done by hand costs the platform owner's time, which is not counted here. @param array<string, mixed>|BillingAddon $addon */
    public function addon(array|BillingAddon $addon): ?string
    {
        return $addon['feature_key'] === null ? null
            : $this->refusal([$addon['feature_key'] => $addon['amount'] ?? 1], ['monthly' => $addon['monthly_minor'], 'annual' => $addon['annual_minor']], false);
    }

    /** Why credits cannot be sold at this rate. */
    public function creditSale(int $perRupee): ?string
    {
        $most = intdiv($this->net(10000), max(1, $this->costs()['credit']) * 100);

        return $perRupee <= $most ? null : ($most > 0 ? 'At '.$perRupee.' credits for ₹1 you would lose money on each one. Give at most '.$most.'.' : 'A credit costs you more than ₹1, so they cannot be sold. Change the cost of a credit first.');
    }

    /** Everything that is on now and loses money. @return list<array{text: string, url: string}> */
    public function losses(): array
    {
        $out = [];
        foreach (BillingPlan::query()->where('active', true)->whereNull('deleted_at')->with(['prices', 'features'])->get() as $plan) {
            if ($why = $this->plan($plan)) {
                $out[] = ['text' => $plan->name.': '.$why, 'url' => route('platform.plans.edit', $plan->id)];
            }
        }
        foreach (BillingAddon::query()->where('active', true)->get() as $addon) {
            if ($why = $this->addon($addon)) {
                $out[] = ['text' => $addon->name.': '.$why, 'url' => route('platform.plans.addons.edit', $addon->id)];
            }
        }
        foreach ($this->db()->table('ai_models')->where('enabled', true)->where('input_rate', 0)->where('output_rate', 0)->pluck('label') as $model) {
            $out[] = ['text' => 'AI model '.$model.' has a price of 0 credits, so customers use it at your cost.', 'url' => route('platform.ai.index')];
        }
        $sale = $this->settings->read('ai_purchase');
        if (! empty($sale['enabled']) && ($why = $this->creditSale((int) ($sale['credits_per_rupee'] ?? 0)))) {
            $out[] = ['text' => 'Selling AI credits: '.$why, 'url' => route('platform.ai.index')];
        }

        return $out;
    }
}
