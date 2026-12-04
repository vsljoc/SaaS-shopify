<?php

declare(strict_types=1);

namespace Modules\Tanent\Jobs;

use App\Models\Tenant;
use App\Models\User;
use App\Site\PresetInstaller;
use App\Site\SitePresets;
use App\Site\TemplateRegistry;
use App\Support\TenantMigrator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Queue\Queueable;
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

                $migrator = app(TenantMigrator::class);
                $migrator->assertSafe($central, $tenant);
                TenantMigrator::categoryFolder((string) $tenant->site_type);

                // Transactional PostgreSQL DDL keeps the schema, migrations, starter content and
                // activation atomic.
                $tenant->database()->manager()->createDatabase($tenant);
                $migrator->migrate($central, $tenant);
                // Read before the search path moves to the tenant schema.
                $ownerEmail = User::query()->whereKey($tenant->owner_id)->value('email');
                $migrator->inSchema($central, $tenant, fn (Connection $schema) => $this->seedStarterContent($schema, $tenant, is_string($ownerEmail) ? $ownerEmail : null));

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

    /**
     * The chosen template's preset (theme + draft pages, not published) with the site's name in
     * the header and footer and the owner's email in place of the sample addresses. A missing or
     * invalid preset falls back to the minimal one.
     */
    private function seedStarterContent(Connection $schema, Tenant $tenant, ?string $ownerEmail): void
    {
        if ($schema->table('site_pages')->exists()) {
            return;
        }
        $templates = app(TemplateRegistry::class);
        $key = is_string($tenant->template_key ?? null) ? $tenant->template_key : '';
        if (! $templates->get($key, (string) $tenant->site_type)) {
            $key = (string) array_key_first($templates->allFor((string) $tenant->site_type));
        }
        $preset = app(SitePresets::class)->buildOrFallback($key, (string) $tenant->site_type, ['brand' => (string) $tenant->store_name, 'email' => $ownerEmail]);
        app(PresetInstaller::class)->install($schema, $preset);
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
