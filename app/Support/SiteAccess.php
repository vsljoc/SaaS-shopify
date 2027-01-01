<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;

/**
 * Who may edit a site's pages, theme and media: TenantPolicy::manage (a verified owner or admin of
 * the site, site active). Anyone else gets 404, except people on its team who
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
        $member = SiteMembers::role((int) $user->getKey(), $site) !== null;
        abort($member && $site->status === 'active' ? 403 : 404);
    }
}
