<?php

declare(strict_types=1);

namespace Modules\Tanent\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use App\Services\UserTemplateService;
use App\Site\TemplateRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Tanent\Repositories\TenantInterface;

class TenantService implements TenantServiceInterface
{
    public function __construct(private TenantInterface $tenants, private TemplateRegistry $templates, private UserTemplateService $own, private PlanLimits $limits) {}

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

        if (is_string($data['user_template_id'] ?? null)) {
            // One of the owner's own templates: find() knows no others.
            $own = $this->own->find($owner, $data['user_template_id']);
            if ($own->kind !== $type) {
                throw ValidationException::withMessages(['template_key' => 'Choose a template for this site category.']);
            }

            return $this->start($owner, fn (): Tenant => $this->tenants->reserve($owner, $data['store_name'], SiteSlug::normalize($data['slug'] ?? $data['domain']), $type, $this->own->manifest($own)['key'], userTemplateId: $own->id));
        }

        // Only templates in the gallery may start a site (drafts and hidden ones may not).
        $template = is_string($data['template_key'] ?? null) && $data['template_key'] !== '' ? $this->templates->selectable($data['template_key'], $type) : null;
        if ($template === null && is_string($data['template_key'] ?? null) && $data['template_key'] !== '') {
            throw ValidationException::withMessages(['template_key' => 'Choose a template for this site category.']);
        }

        return $this->start($owner, fn (): Tenant => $this->tenants->reserve($owner, $data['store_name'], SiteSlug::normalize($data['slug'] ?? $data['domain']), $type, $template['key'] ?? null));
    }

    /** One at a time for each person, so two forms sent at once cannot both take the last free site. */
    private function start(User $owner, \Closure $reserve): Tenant
    {
        return (new Tenant)->getConnection()->transaction(function () use ($owner, $reserve): Tenant {
            $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->first();
            if (($why = $this->limits->siteRefusal($owner)) !== null) {
                throw ValidationException::withMessages(['plan' => $why]);
            }

            return $reserve();
        });
    }
}
