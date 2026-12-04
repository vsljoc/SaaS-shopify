<?php

declare(strict_types=1);

namespace Modules\Tanent\Repositories;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface TenantInterface
{
    public function reserve(User $owner, string $name, string $slug, string $type, ?string $templateKey = null): Tenant;

    public function findOwned(User $owner, string $tenantId): ?Tenant;

    public function listOwned(User $owner): Collection;
}
