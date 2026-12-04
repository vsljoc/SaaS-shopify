<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may edit a site's pages, theme and media: TenantPolicy::manage (a verified owner or admin of
 * the site's workspace, site active). Anyone else gets 404, except members of the workspace who
 * may not manage it (staff), who get 403: they know the site exists, so hiding it helps no one.
 */
final class SiteAccess
{
    public static function authorizeManage(?User $user, ?Tenant $site): void
    {
        abort_unless($user !== null && $site !== null, 404);
        if ($user->can('manage', $site)) {
            return;
        }
        $member = DB::connection(config('tenancy.database.central_connection'))->table('workspace_memberships')
            ->where('workspace_id', $site->workspace_id)
            ->where('user_id', $user->getKey())
            ->exists();
        abort($member && $site->status === 'active' ? 403 : 404);
    }
}
