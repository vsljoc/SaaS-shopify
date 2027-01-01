<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\BillingPlan;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Plans and their versions. A plan somebody bought never changes: editing its price or its limits makes the next
 * version, and who has the old one keeps it. Only one version of a plan is on sale at a time.
 */
class BillingPlanRepository
{
    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public function list(): Collection
    {
        return BillingPlan::query()->whereNull('deleted_at')->with(['prices', 'features'])->orderBy('category')->orderBy('code')
            ->orderByDesc('version')->get();
    }

    /** How many sites have each version now. @return array<string, int> */
    public function customers(): array
    {
        return $this->db()->table('billing_subscriptions')->whereIn('status', ['trialing', 'active', 'past_due'])->where('period_ends_at', '>', now())
            ->groupBy('plan_id')->selectRaw('plan_id, count(*) as many')->pluck('many', 'plan_id')->map(static fn ($many): int => (int) $many)->all();
    }

    public static function taken(int $version, string $code, string $category): string
    {
        return sprintf('Version %d of %s already exists for %s. Edit that plan instead, or choose another code.', $version, $code,
            $category === 'ecommerce' ? 'online stores' : 'business websites');
    }

    public function create(array $data): BillingPlan
    {
        // A deleted plan with this code keeps its receipts; a new one takes the next number.
        $data['version'] ??= 1 + (int) BillingPlan::query()->where(['code' => $data['code'], 'category' => $data['category']])->whereNotNull('deleted_at')->max('version');
        try {
            return $this->db()->transaction(fn (): BillingPlan => $this->insert($data));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => self::taken((int) $data['version'], $data['code'], $data['category'])]);
        }
    }

    /** @return array{0: BillingPlan, 1: bool} the plan, and whether that is a new version */
    public function update(BillingPlan $plan, array $data): array
    {
        return $this->db()->transaction(function () use ($plan, $data): array {
            $plan = BillingPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $own = ['code' => $plan->code, 'category' => $plan->category];
            if (! $this->bought($plan)) {
                $plan->update($this->words($data));
                $this->fill($plan, $data);
                $this->alone($plan);

                return [$plan, false];
            }
            if ($this->same($plan, $data)) {
                $plan->update($this->words($data));
                $this->alone($plan);

                return [$plan, false];
            }
            $version = 1 + (int) BillingPlan::query()->where($own)->max('version');
            BillingPlan::query()->where($own)->update(['active' => false]);

            return [$this->insert($own + ['version' => $version] + $data), true];
        });
    }

    public function copy(BillingPlan $plan): BillingPlan
    {
        $plan->loadMissing(['prices', 'features']);
        $base = mb_substr($plan->code, 0, 70).'-copy';
        $code = $base;
        for ($n = 2; BillingPlan::query()->where('code', $code)->exists(); $n++) {
            $code = $base.'-'.$n;
        }
        $copy = BillingPlan::create(['id' => (string) Str::uuid(), 'code' => $code, 'category' => $plan->category, 'version' => 1, 'name' => mb_substr($plan->name, 0, 110).' (copy)', 'summary' => $plan->summary, 'active' => false, 'effective_at' => now()]);
        $this->db()->table('billing_plan_prices')->insert($plan->prices->map(static fn ($p): array => ['plan_id' => $copy->id, 'currency' => $p->currency, 'interval' => $p->interval, 'amount_minor' => $p->amount_minor])->all());
        $this->db()->table('billing_plan_features')->insert($plan->features->map(static fn ($f): array => ['plan_id' => $copy->id, 'feature_key' => $f->feature_key, 'enabled' => $f->enabled, 'limit_quantity' => $f->limit_quantity])->all());

        return $copy;
    }

    public function setActive(BillingPlan $plan, bool $on): void
    {
        $this->db()->transaction(function () use ($plan, $on): void {
            $plan->update(['active' => $on]);
            $this->alone($plan);
        });
    }

    /** Takes a plan with all its versions away. Returns how many sites still have it; then nothing happens. */
    public function delete(BillingPlan $plan): int
    {
        return $this->db()->transaction(function () use ($plan): int {
            $versions = BillingPlan::query()->where(['code' => $plan->code, 'category' => $plan->category])->lockForUpdate()->get();
            if (($in = array_sum(array_intersect_key($this->customers(), $versions->keyBy('id')->all()))) > 0) {
                return $in;
            }
            foreach ($versions as $version) {
                try {
                    $this->db()->transaction(function () use ($version): void {
                        $this->db()->table('billing_plan_prices')->where('plan_id', $version->id)->delete();
                        $this->db()->table('billing_plan_features')->where('plan_id', $version->id)->delete();
                        $version->delete();
                    });
                } catch (QueryException) {
                    // Receipts name it, so it only goes out of sight.
                    BillingPlan::query()->whereKey($version->id)->update(['active' => false, 'deleted_at' => $version->deleted_at ?? now()]);
                }
            }

            return 0;
        });
    }

    // -------------------------------------------------------------------------------------------

    private function insert(array $data): BillingPlan
    {
        $plan = BillingPlan::create(['id' => (string) Str::uuid(), 'code' => $data['code'], 'category' => $data['category'], 'version' => $data['version'], 'effective_at' => now()] + $this->words($data));
        $this->fill($plan, $data);
        $this->alone($plan);

        return $plan;
    }

    /** @return array<string, mixed> */
    private function words(array $data): array
    {
        return ['name' => $data['name'], 'summary' => $data['summary'] ?? null, 'highlighted' => (bool) ($data['highlighted'] ?? false), 'active' => (bool) ($data['active'] ?? false)];
    }

    private function fill(BillingPlan $plan, array $data): void
    {
        foreach (['INR', 'USD'] as $currency) {
            foreach (['monthly', 'annual'] as $interval) {
                $this->db()->table('billing_plan_prices')->updateOrInsert(['plan_id' => $plan->id, 'currency' => $currency, 'interval' => $interval], ['amount_minor' => $data['prices'][$currency][$interval]]);
            }
        }
        foreach ($data['features'] as $feature) {
            $this->db()->table('billing_plan_features')->updateOrInsert(['plan_id' => $plan->id, 'feature_key' => $feature['key']], [
                'enabled' => (bool) $feature['enabled'], 'limit_quantity' => $feature['enabled'] ? ($feature['limit'] ?? null) : null,
            ]);
        }
    }

    private function bought(BillingPlan $plan): bool
    {
        return $this->db()->table('billing_subscriptions')->where('plan_id', $plan->id)->exists();
    }

    /** Whether the prices and limits in the form are those the plan has. */
    private function same(BillingPlan $plan, array $data): bool
    {
        foreach ($data['prices'] as $currency => $set) {
            foreach ($set as $interval => $amount) {
                if ($plan->priceFor($currency, $interval) !== (int) $amount) {
                    return false;
                }
            }
        }
        $has = $plan->features->keyBy('feature_key');
        foreach ($data['features'] as $feature) {
            $old = $has->get($feature['key']);
            $limit = $feature['enabled'] && isset($feature['limit']) && $feature['limit'] !== '' ? (int) $feature['limit'] : null;
            if ($old === null || (bool) $old->enabled !== (bool) $feature['enabled'] || ($old->limit_quantity === null ? null : (int) $old->limit_quantity) !== $limit) {
                return false;
            }
        }

        return true;
    }

    /** One version on sale, and one recommended plan for each kind of site. */
    private function alone(BillingPlan $plan): void
    {
        if ($plan->active) {
            BillingPlan::query()->where(['code' => $plan->code, 'category' => $plan->category])->whereKeyNot($plan->id)->update(['active' => false]);
        }
        if ($plan->highlighted) {
            BillingPlan::query()->where('category', $plan->category)->whereKeyNot($plan->id)->update(['highlighted' => false]);
        }
    }
}
