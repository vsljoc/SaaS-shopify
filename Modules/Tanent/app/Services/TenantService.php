<?php

declare(strict_types=1);

namespace Modules\Tanent\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Site\TemplateRegistry;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use Modules\Tanent\Repositories\TenantInterface;

class TenantService implements TenantServiceInterface
{
    public function __construct(private TenantInterface $tenants, private TemplateRegistry $templates) {}

    public function findOwned(User $owner, string $tenantId): ?Tenant
    {
        return $this->tenants->findOwned($owner, $tenantId);
    }

    public function listOwned(User $owner): Collection
    {
        return $this->tenants->listOwned($owner);
    }

    public function createTenant(User $owner, array $data, string $type): Tenant
    {
        abort_unless($owner->can('provision-tenant') && ! tenancy()->initialized, 403);

        if (! in_array($type, ['ecommerce', 'dynamic_website'], true)) {
            throw new InvalidArgumentException('Unknown site type.');
        }

        $template = is_string($data['template_key'] ?? null) ? $this->templates->get($data['template_key'], $type) : null;

        return $this->tenants->reserve($owner, $data['store_name'], SiteSlug::normalize($data['slug'] ?? $data['domain']), $type, $template['key'] ?? null);
    }
}
