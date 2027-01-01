<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\Inventory\Item;
use App\Models\SiteTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OwnSite;
use App\Support\SiteMembers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Whose key a request of the AI connector carries and how far it reaches. Every tool gets its site or workspace
 * from here and nowhere else, so nothing can be read or changed by sending somebody else's id.
 *
 * Stricter than the screens in two ways: a super admin reaches only their own sites (the screens let them open every
 * workspace), and the platform's own website and the workspaces of gallery templates are no sites of anybody here.
 * Those two open only to a super admin's key with the right McpKeys::PLATFORM, and only for drafts: mayPublish() is
 * never true there, because what goes live there reaches every visitor and every customer.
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
        return in_array($scope, $this->scopes, true) && ($scope !== McpKeys::PLATFORM || McpKeys::designsPlatform($this->user));
    }

    /** 'studio_website', 'gallery_template' or null for an ordinary site. Says nothing about who may open it. */
    public static function platformKind(Tenant $site): ?string
    {
        return match (true) {
            app(OwnSite::class)->is($site) => 'studio_website',
            SiteTemplate::query()->where('workspace_tenant_id', $site->getKey())->exists() => 'gallery_template',
            default => null,
        };
    }

    /** Putting something live on this site. Never on the platform's own website or a gallery template. */
    public function mayPublish(Tenant $site): bool
    {
        return $this->can('sites:publish') && self::platformKind($site) === null;
    }

    /**
     * The platform's own website and the workspaces of gallery templates, for a key that may design them.
     *
     * @return list<array{site: Tenant, kind: string, template: ?SiteTemplate}>
     */
    public function platformSites(): array
    {
        if (! $this->can(McpKeys::PLATFORM)) {
            return [];
        }
        $found = [];
        if ($own = app(OwnSite::class)->site()) {
            $found[] = ['site' => $own, 'kind' => 'studio_website', 'template' => null];
        }
        $templates = SiteTemplate::query()->whereNotNull('workspace_tenant_id')->orderBy('name')->limit(300)->get()->keyBy('workspace_tenant_id');
        foreach (Tenant::query()->whereIn('id', $templates->keys())->get() as $site) {
            $found[] = ['site' => $site, 'kind' => 'gallery_template', 'template' => $templates[$site->getKey()]];
        }

        return $found;
    }

    /** The key was limited to some sites, so it cannot add new ones. */
    public function isLimited(): bool
    {
        return $this->siteIds !== null;
    }

    /** The site, or a ToolProblem that does not tell whether it exists. */
    public function site(string $id): Tenant
    {
        $site = Str::isUuid($id) ? Tenant::query()->find($id) : null;
        if ($site && $this->can(McpKeys::PLATFORM) && self::platformKind($site) !== null) {
            return $site;
        }
        if (! $site || ($this->siteIds !== null && ! in_array($id, $this->siteIds, true)) || ! self::reaches($this->user, $site)) {
            throw new ToolProblem('There is no site with this id that you can use. Call list_sites to see them.');
        }

        return $site;
    }

    /** @return list<Tenant> newest first, also sites still being set up */
    public function sites(): array
    {
        return Tenant::query()->whereIn('id', SiteMembers::siteIds((int) $this->user->getKey(), SiteMembers::MANAGERS))
            ->when($this->siteIds !== null, fn ($q) => $q->whereIn('id', $this->siteIds))
            ->whereNotIn('id', SiteTemplate::query()->whereNotNull('workspace_tenant_id')->select('workspace_tenant_id'))
            ->when(app(OwnSite::class)->site(), fn ($q, Tenant $own) => $q->whereKeyNot($own->getKey()))
            ->orderByDesc('created_at')->limit(200)->get()->all();
    }

    /** Sites a key or app of this person can be limited to. @return list<Tenant> */
    public static function sitesOf(User $user): array
    {
        return array_values(array_filter((new self($user, 0, [], null))->sites(), static fn (Tenant $site): bool => self::reaches($user, $site)));
    }

    /** Products in stock this key may read: of the accounts this person manages, and for a limited key only what its sites sell. */
    public function stock(): Builder
    {
        return Item::query()->whereIn('inv_items.workspace_id', $this->managedWorkspaces())
            ->when($this->siteIds !== null, fn (Builder $q) => $q->whereHas('listings', fn (Builder $l) => $l->whereHas('channel',
                fn (Builder $c) => $c->whereNull('removed_at')->whereIn('tenant_id', array_map(static fn (Tenant $site): string => (string) $site->getKey(), $this->sites())))));
    }

    /** Active, managed by this person as its owner or admin, and neither the platform's own website nor a template workspace. */
    public static function reaches(User $user, Tenant $site): bool
    {
        return $user->can('manage', $site) && self::platformKind($site) === null;
    }

    /** Memberships only: being a super admin opens nothing here. */
    private function managedWorkspaces(): \Illuminate\Database\Query\Builder
    {
        return DB::connection(config('tenancy.database.central_connection'))->table('workspace_memberships')
            ->where('user_id', $this->user->getKey())->whereIn('role', ['owner', 'admin'])->select('workspace_id');
    }
}
