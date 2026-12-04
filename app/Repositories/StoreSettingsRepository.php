<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use App\Support\TenantScope;
use Illuminate\Support\Facades\DB;

/** Key/value documents in a store's site_settings (shipping, cod, …). */
class StoreSettingsRepository
{
    /** Inside the current tenant. */
    public function readCurrentTenant(string $key): array
    {
        $value = DB::connection('tenant')->table('site_settings')->where('key', $key)->value('value');
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? $decoded : [];
    }

    public function read(Tenant $site, string $key): array
    {
        return TenantScope::run($site, fn (): array => $this->readCurrentTenant($key));
    }

    public function write(Tenant $site, string $key, array $value): void
    {
        TenantScope::run($site, static function () use ($key, $value): void {
            DB::connection('tenant')->table('site_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value, JSON_THROW_ON_ERROR)]);
        });
    }
}
