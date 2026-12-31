<?php

declare(strict_types=1);

namespace Modules\Tanent\Jobs;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTemplate;
use App\Services\UserTemplateService;
use App\Site\PresetInstaller;
use App\Site\SitePresets;
use App\Site\StarterContent;
use App\Site\TemplateAssets;
use App\Site\TemplateRegistry;
use App\Support\TenantMigrator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class ProvisionTenant implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;
    public int $timeout = 60;
    public array $backoff = [5, 30, 120];

    /** Template pictures copied during this attempt, removed again when it fails. */
    private array $copiedFiles = [];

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
                // Central reads (owner, template preset) happen before the search path moves to
                // the tenant schema.
                $ownerEmail = User::query()->whereKey($tenant->owner_id)->value('email');
                // A template workspace keeps the template's sample addresses (…@….example), so the
                // platform owner's address never ends up in a released template.
                $preset = $this->starterPreset($tenant, is_string($ownerEmail) && ! ($tenant->template_workspace ?? false) ? $ownerEmail : null);
                // Samples read the template registry (central), so they are picked here too.
                $samples = app(StarterContent::class)->samples($preset, (string) ($preset['theme']['template_key'] ?? $tenant->template_key ?? ''), (string) $tenant->site_type);
                $migrator->inSchema($central, $tenant, fn (Connection $schema) => $this->seedStarterContent($schema, $tenant, $preset, $samples));

                $tenant->domains()->create(['domain' => $tenant->platform_host]);
                $tenant->status = 'active';
                $tenant->incident_id = null;
                $tenant->save();
            });
        } catch (Throwable $failure) {
            app(TemplateAssets::class)->deleteFiles($this->copiedFiles);
            $this->copiedFiles = [];
            $incident = $this->recordFailure($failure);
            throw new RuntimeException('Site provisioning failed. Reference '.$incident);
        }
    }

    /**
     * The chosen template's preset (theme + draft pages, not published) with the site's name in
     * the header and footer and the owner's email in place of the sample addresses. A missing or
     * invalid preset falls back to the minimal one. Reads central tables: call it before the
     * search path moves to the tenant schema.
     */
    private function starterPreset(Tenant $tenant, ?string $ownerEmail): array
    {
        $templates = app(TemplateRegistry::class);
        $key = is_string($tenant->template_key ?? null) ? $tenant->template_key : '';
        if (! $templates->get($key, (string) $tenant->site_type)) {
            $key = (string) array_key_first($templates->allFor((string) $tenant->site_type));
        }
        $options = ['brand' => (string) $tenant->store_name, 'email' => $ownerEmail];
        if (is_string($tenant->user_template_id ?? null)) {
            // The owner's own template, still theirs. Gone or no longer usable: the gallery template of its look.
            $own = UserTemplate::query()->where(['owner_id' => $tenant->owner_id, 'kind' => $tenant->site_type])->find($tenant->user_template_id);
            try {
                if ($own) {
                    return app(UserTemplateService::class)->build($own, $options);
                }
            } catch (ValidationException|InvalidArgumentException $failure) {
                Log::warning('A template a customer made is invalid; using the gallery template of its look', ['template' => $own->id, 'exception_type' => $failure::class]);
            }
        }

        return app(SitePresets::class)->buildOrFallback($key, (string) $tenant->site_type, $options);
    }

    /** Installs the preset, copies the template's pictures into the media library and adds the sample products or projects. */
    private function seedStarterContent(Connection $schema, Tenant $tenant, array $preset, array $samples): void
    {
        if ($schema->table('site_pages')->exists()) {
            return;
        }
        $copied = app(TemplateAssets::class)->copyToSite($tenant, $preset['assets'] ?? []);
        $this->copiedFiles = $copied['files'];
        // Sample products or projects, the same ones the template's preview shows (StarterContent).
        $starter = app(StarterContent::class);
        $kind = (string) $tenant->site_type;
        $art = $starter->copyArt($tenant, $samples);
        $this->copiedFiles = array_merge($this->copiedFiles, $art['files']);
        app(PresetInstaller::class)->install($schema, $preset, null, $copied['rows']);
        $starter->seed($schema, $kind, $samples, $copied['rows'], $art['paths']);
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
