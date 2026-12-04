<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use App\Models\Tenant\PaymentGatewaySetting;
use Closure;
use Illuminate\Support\Facades\DB;

/** Gateway settings rows in one store's schema. Reading never creates a row. */
class PaymentSettingsRepository
{
    /** @return array<string, PaymentGatewaySetting> keyed by provider */
    public function all(Tenant $site): array
    {
        return $this->within($site, fn (): array => PaymentGatewaySetting::query()->get()->keyBy('provider')->all());
    }

    /**
     * Runs $change on the provider's row (locked), or on a new unsaved row when there is none yet.
     *
     * @template T
     * @param  Closure(PaymentGatewaySetting): T  $change
     * @return T
     */
    public function withSetting(Tenant $site, string $provider, Closure $change): mixed
    {
        return $this->within($site, fn () => DB::transaction(fn () => $change(
            PaymentGatewaySetting::query()->where('provider', $provider)->lockForUpdate()->first()
                ?? new PaymentGatewaySetting(['provider' => $provider, 'is_active' => false, 'is_test_mode' => true])
        )));
    }

    public function save(PaymentGatewaySetting $setting): void
    {
        $setting->save();
    }

    private function within(Tenant $site, Closure $callback): mixed
    {
        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
