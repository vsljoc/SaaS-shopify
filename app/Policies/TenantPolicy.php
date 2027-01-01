<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use App\Support\SiteMembers;

class TenantPolicy
{
    public function invite(User $user, Tenant $tenant): bool
    {
        return in_array($user->role, ['admin', 'customer_owner'], true)
            && $tenant->status === 'active'
            && $user->hasVerifiedEmail()
            && SiteMembers::role((int) $user->getKey(), $tenant) === 'owner';
    }

    public function manage(User $user, Tenant $tenant): bool
    {
        // The platform owner manages the template workspaces they created (Platform console → Templates).
        return in_array($user->role, ['admin', 'customer_owner', 'customer_admin', 'super_admin'], true)
            && $tenant->status === 'active'
            && $user->hasVerifiedEmail()
            && SiteMembers::manages((int) $user->getKey(), $tenant);
    }
}
