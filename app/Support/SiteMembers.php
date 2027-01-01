<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who may open which site (site_members). It says nothing about the owner's account: their calendar, chats, stock and
 * plan are opened with workspace_memberships.
 */
final class SiteMembers
{
    public const MANAGERS = ['owner', 'admin'];

    private static function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public static function of(Tenant|string $site): Builder
    {
        return self::db()->table('site_members')->where('tenant_id', $site instanceof Tenant ? $site->getKey() : $site);
    }

    /** Null for somebody who is not on the team of this site. */
    public static function role(int $userId, Tenant $site): ?string
    {
        $role = self::of($site)->where('user_id', $userId)->value('role');

        return is_string($role) ? $role : null;
    }

    public static function manages(int $userId, Tenant $site): bool
    {
        return in_array(self::role($userId, $site), self::MANAGERS, true);
    }

    /** Ids of their sites, for whereIn(). @param list<string>|null $roles */
    public static function siteIds(int $userId, ?array $roles = null): Builder
    {
        return self::db()->table('site_members')->where('user_id', $userId)->when($roles !== null, fn (Builder $q) => $q->whereIn('role', $roles))->select('tenant_id');
    }

    public static function put(Tenant|string $site, int $userId, string $role): void
    {
        self::db()->table('site_members')->upsert([['tenant_id' => (string) ($site instanceof Tenant ? $site->getKey() : $site), 'user_id' => $userId, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]],
            ['tenant_id', 'user_id'], ['role', 'updated_at']);
    }
}
