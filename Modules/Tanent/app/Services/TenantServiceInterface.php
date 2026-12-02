<?php

declare(strict_types=1);

namespace Modules\Tanent\Services;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface TenantServiceInterface
{
    public function createTenant(User $owner, array $data, string $type): Tenant;

    public function findOwned(User $owner, string $tenantId): ?Tenant;

    public function listOwned(User $owner): Collection;
}
