<?php

declare(strict_types=1);

namespace Modules\Tanent\Repositories;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Stancl\Tenancy\Facades\Tenancy;
class TenantRepository implements TenantInterface
{
    public function createTenant(array $data): void
    {
        $tenant = DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'id'       => $data['store_name'],
                'owner_id' => auth()->id(),
            ]);

            $tenant->domains()->create([
                'domain' => $data['domain'],
            ]);

            return $tenant;
        });

        $schemaName = 'tenant' . $tenant->getTenantKey();
        DB::connection('central')->statement("CREATE SCHEMA IF NOT EXISTS \"{$schemaName}\"");

        $this->runEcomMigrations($tenant, $schemaName, $data['featurePath'] ?? null);
    }

    private function runEcomMigrations(Tenant $tenant, string $schemaName, ?string $featurePath = null): void
    {
        Tenancy::initialize($tenant);

        DB::connection('tenant')->statement("SET search_path TO \"{$schemaName}\"");
        Artisan::call('tenants:migrate', [
            '--tenants' => [$tenant->id],
            '--path'   => $featurePath ? database_path($featurePath) : database_path('migrations/tenant/Ecommerce'),
            '--force'  => true,
        ]);

        Tenancy::end();

    }

}
