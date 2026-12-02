<?php

declare(strict_types=1);

namespace Modules\Tanent\Jobs;

use App\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProvisionTenant implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;
    public int $timeout = 60;
    public array $backoff = [5, 30, 120];

    public function __construct(public readonly string $tenantId) {}

    public function handle(): void
    {
        $central = (new Tenant)->getConnection();

        try {
            $central->transaction(function () use ($central) {
                $tenant = Tenant::query()->lockForUpdate()->find($this->tenantId);
                if (! $tenant || ! in_array($tenant->status, ['provisioning', 'provisioning_failed'], true)) {
                    return;
                }

                $schema = Tenant::schemaFor($tenant->id);
                if ($central->getDriverName() !== 'pgsql' || $schema !== $tenant->schema_name
                    || $schema !== $tenant->database()->getName()
                    || $central->getName() !== $tenant->database()->getTemplateConnectionName()) {
                    throw new RuntimeException('Invalid provisioning configuration.');
                }

                // Transactional PostgreSQL DDL keeps the schema, migrations and activation atomic.
                $previousPath = $central->scalar('show search_path');
                $category = match ($tenant->site_type) {
                    'ecommerce' => 'Ecommerce',
                    'dynamic_website' => 'Dynamicwebsite',
                    default => throw new RuntimeException('Invalid site category.'),
                };
                $tenant->database()->manager()->createDatabase($tenant);
                $central->selectOne("select set_config('search_path', ?, true)", [$schema]);
                if (Artisan::call('migrate', [
                    '--database' => $central->getName(),
                    '--path' => ['database/migrations/tenant', 'database/migrations/tenant/'.$category],
                    '--force' => true,
                ]) !== 0) {
                    throw new RuntimeException('Tenant migrations failed.');
                }
                $central->selectOne("select set_config('search_path', ?, true)", [$previousPath]);

                $tenant->domains()->create(['domain' => $tenant->platform_host]);
                $tenant->status = 'active';
                $tenant->incident_id = null;
                $tenant->save();
            });
        } catch (Throwable $failure) {
            $incident = $this->recordFailure($failure);
            throw new RuntimeException('Site provisioning failed. Reference '.$incident);
        }
    }

    public function failed(?Throwable $failure): void
    {
        $this->recordFailure($failure);
    }

    private function recordFailure(?Throwable $failure): string
    {
        $incident = (string) Str::uuid();
        Tenant::query()->whereKey($this->tenantId)->whereIn('status', ['provisioning', 'provisioning_failed'])
            ->update(['status' => 'provisioning_failed', 'incident_id' => $incident]);
        Log::error('Tenant provisioning failed', [
            'tenant_id' => $this->tenantId,
            'incident_id' => $incident,
            'exception_type' => $failure ? $failure::class : null,
        ]);

        return $incident;
    }
}
