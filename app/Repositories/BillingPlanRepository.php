<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\BillingPlan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BillingPlanRepository
{
    public function list(): Collection
    {
        return BillingPlan::query()->with(['prices', 'features'])->orderBy('category')->orderBy('code')
            ->orderByDesc('version')->get();
    }

    public static function taken(int $version, string $code, string $category): string
    {
        return sprintf('Version %d of %s already exists for %s. Use the next version number.', $version, $code,
            $category === 'ecommerce' ? 'online stores' : 'business websites');
    }

    public function create(array $data): BillingPlan
    {
        try {
            return DB::connection(config('tenancy.database.central_connection'))
                ->transaction(function () use ($data): BillingPlan {
                    $plan = BillingPlan::create([
                        'id' => (string) Str::uuid(),
                        'code' => $data['code'],
                        'name' => $data['name'],
                        'category' => $data['category'],
                        'version' => $data['version'],
                        'active' => (bool) ($data['active'] ?? false),
                        'effective_at' => now(),
                    ]);
                    foreach (['INR', 'USD'] as $currency) {
                        foreach (['monthly', 'annual'] as $interval) {
                            DB::connection(config('tenancy.database.central_connection'))
                                ->table('billing_plan_prices')->insert([
                                    'plan_id' => $plan->id,
                                    'currency' => $currency,
                                    'interval' => $interval,
                                    'amount_minor' => $data['prices'][$currency][$interval],
                                ]);
                        }
                    }
                    foreach ($data['features'] as $feature) {
                        DB::connection(config('tenancy.database.central_connection'))
                            ->table('billing_plan_features')->insert([
                                'plan_id' => $plan->id,
                                'feature_key' => $feature['key'],
                                'enabled' => (bool) $feature['enabled'],
                                'limit_quantity' => $feature['enabled'] ? ($feature['limit'] ?? null) : null,
                            ]);
                    }

                    return $plan;
                });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['version' => self::taken((int) $data['version'], $data['code'], $data['category'])]);
        }
    }
}
