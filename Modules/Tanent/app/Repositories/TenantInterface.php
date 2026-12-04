<?php

declare(strict_types=1);

namespace Modules\Tanent\Repositories;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface TenantInterface
{
    /** $templateWorkspace marks the site as a template's workspace (Platform console → Templates). */
    public function reserve(User $owner, string $name, string $slug, string $type, ?string $templateKey = null, bool $templateWorkspace = false): Tenant;

    public function findOwned(User $owner, string $tenantId): ?Tenant;

    public function listOwned(User $owner): Collection;
}
