<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TenantPolicy
{
    public function invite(User $user, Tenant $tenant): bool
    {
        return in_array($user->role, ['admin', 'customer_owner'], true)
            && $tenant->status === 'active'
            && $user->hasVerifiedEmail()
            && DB::connection(config('tenancy.database.central_connection'))->table('workspace_memberships')
                ->where('workspace_id', $tenant->workspace_id)
                ->where('user_id', $user->getKey())
                ->where('role', 'owner')->exists();
    }

    public function manage(User $user, Tenant $tenant): bool
    {
        // The platform owner manages the template workspaces they created (Platform console → Templates).
        return in_array($user->role, ['admin', 'customer_owner', 'customer_admin', 'super_admin'], true)
            && $tenant->status === 'active'
            && $user->hasVerifiedEmail()
            && DB::connection(config('tenancy.database.central_connection'))->table('workspace_memberships')
                ->where('workspace_id', $tenant->workspace_id)
                ->where('user_id', $user->getKey())
                ->whereIn('role', ['owner', 'admin'])
                ->exists();
    }
}
