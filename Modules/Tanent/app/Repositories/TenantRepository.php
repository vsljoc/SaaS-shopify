<?php

declare(strict_types=1);

namespace Modules\Tanent\Repositories;

use App\Models\Tenant;
use App\Models\User;
use App\Support\SiteMembers;
use App\Models\Workspace;
use App\Services\Accounts;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Tanent\Jobs\ProvisionTenant;

class TenantRepository implements TenantInterface
{
    public function findOwned(User $owner, string $tenantId): ?Tenant
    {
        return $this->accessibleTo($owner)->whereKey($tenantId)->first();
    }

    /** The user's sites; template workspaces (Platform console → Templates) are left out. */
    public function listOwned(User $owner): Collection
    {
        return $this->accessibleTo($owner)
            ->whereNotIn('id', \App\Models\SiteTemplate::query()->whereNotNull('workspace_tenant_id')->select('workspace_tenant_id'))
            ->orderByDesc('created_at')
            ->get(['id', 'owner_id', 'workspace_id', 'store_name', 'slug', 'platform_host', 'site_type', 'status', 'suspended_reason', 'closed_at', 'created_at']);
    }

    public function reserve(User $owner, string $name, string $slug, string $type, ?string $templateKey = null, bool $templateWorkspace = false, ?string $userTemplateId = null, bool $apart = false): Tenant
    {
        try {
            return (new Tenant)->getConnection()->transaction(function () use ($owner, $name, $slug, $type, $templateKey, $templateWorkspace, $userTemplateId, $apart) {
                $id = (string) Str::uuid();
                $domain = $slug.'.'.config('tenancy.platform_domain');
                $workspace = $templateWorkspace || $apart ? $this->workspaceApart($owner, $name) : app(Accounts::class)->of($owner)->id;
                $tenant = new Tenant([
                    'id' => $id,
                    'owner_id' => $owner->getKey(),
                    'workspace_id' => $workspace,
                    'store_name' => $name,
                    'slug' => $slug,
                    'platform_host' => $domain,
                    'site_type' => $type,
                    'schema_name' => Tenant::schemaFor($id),
                    'status' => 'provisioning',
                ]);

                $tenant->setInternal('db_name', $tenant->schema_name);
                // Stored in the tenant's data column; provisioning seeds the site from this preset.
                $tenant->template_key = $templateKey;
                if ($templateWorkspace) {
                    $tenant->template_workspace = true;
                }
                if ($userTemplateId !== null) {
                    $tenant->user_template_id = $userTemplateId;
                }
                $tenant->save();
                if ($tenant->domains()->getRelated()->newQuery()->whereRaw('lower(domain) = ?', [$domain])->exists()) {
                    throw ValidationException::withMessages(['domain' => 'This subdomain is unavailable.']);
                }
                Queue::connection('provisioning')->push(new ProvisionTenant($id));

                return $tenant;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['domain' => 'This subdomain is unavailable.']);
        }
    }

    /** For templates and the platform's own website, which are not in anybody's account. */
    private function workspaceApart(User $owner, string $name): string
    {
        $workspace = Workspace::create(['id' => (string) Str::uuid(), 'owner_id' => $owner->getKey(), 'name' => $name]);
        DB::connection(config('tenancy.database.central_connection'))->table('workspace_memberships')->insert([
            'workspace_id' => $workspace->id, 'user_id' => $owner->getKey(), 'role' => 'owner', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $workspace->id;
    }

    private function accessibleTo(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return Tenant::query()->whereIn('id', SiteMembers::siteIds((int) $user->getKey()));
    }
}
