<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\SiteTemplate;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Whose key a request of the AI connector carries and how far it reaches. Every tool gets its site or workspace
 * from here and nowhere else, so nothing can be read or changed by sending somebody else's id.
 *
 * Stricter than the screens in two ways: a super admin reaches only their own sites (the screens let them open every
 * workspace), and template workspaces of the platform are out of reach, because a release goes to all customers.
 */
final class McpSession
{
    /**
     * @param  list<string>  $scopes
     * @param  list<string>|null  $siteIds  null = every site of this person
     */
    public function __construct(
        public readonly User $user,
        public readonly int $keyId,
        private readonly array $scopes,
        private readonly ?array $siteIds,
    ) {}

    public function can(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /** The key was limited to some sites, so it cannot add new ones. */
    public function isLimited(): bool
    {
        return $this->siteIds !== null;
    }

    /** The site, or a ToolProblem that does not tell whether it exists. */
    public function site(string $id): Tenant
    {
        $site = Str::isUuid($id) && ($this->siteIds === null || in_array($id, $this->siteIds, true)) ? Tenant::query()->find($id) : null;
        if (! $site || ! self::reaches($this->user, $site)) {
            throw new ToolProblem('There is no site with this id that you can use. Call list_sites to see them.');
        }

        return $site;
    }

    /** @return list<Tenant> newest first, also sites still being set up */
    public function sites(): array
    {
        return Tenant::query()->whereIn('workspace_id', $this->managedWorkspaces())
            ->when($this->siteIds !== null, fn ($q) => $q->whereIn('id', $this->siteIds))
            ->whereNotIn('id', SiteTemplate::query()->whereNotNull('workspace_tenant_id')->select('workspace_tenant_id'))
            ->orderByDesc('created_at')->limit(200)->get()->all();
    }

    /** Sites a key or app of this person can be limited to. @return list<Tenant> */
    public static function sitesOf(User $user): array
    {
        return array_values(array_filter((new self($user, 0, [], null))->sites(), static fn (Tenant $site): bool => self::reaches($user, $site)));
    }

    /** Workspaces whose stock this key may read. A limited key sees only those of its sites. @return list<string> */
    public function workspaceIds(): array
    {
        return $this->siteIds === null
            ? $this->managedWorkspaces()->pluck('workspace_id')->map('strval')->all()
            : array_values(array_unique(array_map(static fn (Tenant $site): string => (string) $site->workspace_id, $this->sites())));
    }

    /** Active, managed by this person as its owner or admin, and not a template workspace of the platform. */
    public static function reaches(User $user, Tenant $site): bool
    {
        return $user->can('manage', $site)
            && ! SiteTemplate::query()->where('workspace_tenant_id', $site->getKey())->exists();
    }

    /** Memberships only: being a super admin opens nothing here. */
    private function managedWorkspaces(): \Illuminate\Database\Query\Builder
    {
        return DB::connection(config('tenancy.database.central_connection'))->table('workspace_memberships')
            ->where('user_id', $this->user->getKey())->whereIn('role', ['owner', 'admin'])->select('workspace_id');
    }
}
