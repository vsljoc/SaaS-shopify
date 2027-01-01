<?php

declare(strict_types=1);

namespace Modules\Tanent\Repositories;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface TenantInterface
{
    /**
     * $templateWorkspace marks the site as a template's workspace (Platform console → Templates). $userTemplateId is
     * a template the owner made (UserTemplateService) to start from; $templateKey is then its look.
     */
    public function reserve(User $owner, string $name, string $slug, string $type, ?string $templateKey = null, bool $templateWorkspace = false, ?string $userTemplateId = null, bool $apart = false): Tenant;

    public function findOwned(User $owner, string $tenantId): ?Tenant;

    public function listOwned(User $owner): Collection;
}
