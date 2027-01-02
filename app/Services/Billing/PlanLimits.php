<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Billing\FeatureCatalog;
use App\Models\Inventory\Channel;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Accounts;
use App\Services\ToolSwitches;
use App\Support\SiteMembers;
use App\Support\TenantScope;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How many products, people, pictures and marketplaces a plan allows, and whether there is room for one more. (The
 * limits of assistants and the calendar are in AiPlans.) Only adding is stopped: what is there already when a plan
 * gets smaller or ends stays and keeps working.
 *
 * Which number counts: an override by the platform owner, then the current plan, then what is free without a plan
 * (config/platform_billing.php). Add-ons come on top of a plan. A plan version made before a feature existed does not name it, and does not limit it.
 * Sites of the platform owner have no limits.
 *
 * A plan belongs to a person: everything they own counts together, across all their sites. Someone who still has several
 * plans from before gets what all of them include, added up, until they end. Nobody gets less than what is free.
 */
final class PlanLimits
{
    public const KEYS = ['sites.count', 'products.count', 'storage.media_bytes', 'staff.seats', 'inventory.marketplaces', 'inventory.orders', 'inventory.places', 'inventory.purchases', 'mcp.connect', 'domains.custom'];

    /** The first one is always there, so nobody can remove it to make room. */
    public const ALWAYS_ONE = ['staff.seats', 'inventory.places'];

    /** What a limit is called, and what makes room again. */
    private const WORDS = [
        'sites.count' => ['site', 'sites', 'Delete one you do not need'],
        'products.count' => ['product', 'products', 'Delete one you do not need, such as a sample product'],
        'staff.seats' => ['person on the team', 'people on the team', 'Remove someone or withdraw an invitation'],
        'inventory.marketplaces' => ['marketplace', 'marketplaces', 'Disconnect one'],
        'inventory.places' => ['place to keep stock', 'places to keep stock', 'Remove one'],
        'inventory.purchases' => ['purchase order', 'purchase orders', ''],
        'mcp.connect' => ['Connect AI', 'Connect AI', ''],
        'domains.custom' => ['domain of your own', 'domains of your own', 'Remove one'],
        'storage.media_bytes' => ['', 'pictures', 'Delete pictures you do not use'],
    ];

    public function __construct(private readonly ToolSwitches $tools, private readonly Addons $addons, private readonly Accounts $accounts) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** null = no limit, 0 = not included. */
    public function limit(string $workspace, string $key): ?int
    {
        return $this->total($this->group($workspace), $key);
    }

    /** Only when the plan, an add-on or the platform owner says so: a plan version that does not name it does not give it. */
    public function grants(string $workspace, string $key): bool
    {
        $ids = $this->group($workspace);
        $override = $this->db()->table('billing_admin_overrides')->whereIn('workspace_id', $ids)->where('feature_key', $key)->where('expires_at', '>', now())->orderByDesc('id')->first();
        if ($override !== null) {
            return (bool) $override->enabled;
        }
        $plans = $this->subscriptions($ids);

        return $plans !== [] && ($this->addons->extra(array_keys($plans), $key) !== []
            || $this->db()->table('billing_plan_features')->whereIn('plan_id', array_values($plans))->where(['feature_key' => $key, 'enabled' => true])->exists());
    }

    /** For what belongs to a person and not to a site: the plans of the accounts they look after. Null when it is included. */
    public function personRefusal(User $user, string $key): ?string
    {
        $workspaces = $user->isSuperAdmin() ? [] : $this->managed($user);
        if ($user->isSuperAdmin() || $this->total($workspaces, $key) !== 0) {
            return null;
        }

        return $this->notIncluded($key, $this->planned($workspaces));
    }

    /** How many there are now; for storage, in bytes. */
    public function used(string $workspace, string $key): int
    {
        return match ($key) {
            'sites.count' => $this->sites($this->group($workspace))->count(),
            'products.count' => $this->inSites($workspace, 'site_products', static fn ($rows): int => $rows->count(), 'ecommerce'),
            'storage.media_bytes' => $this->inSites($workspace, 'site_media', static fn ($rows): int => (int) $rows->sum('bytes')),
            // An open invitation already has its place, or the person could not come in any more.
            'staff.seats' => $this->people($workspace)->count(),
            'inventory.marketplaces' => $this->marketplaces($workspace)->count(),
            'inventory.orders' => $this->db()->table('inv_orders')->whereIn('channel_id', $this->marketplaces($workspace, removed: true)->select('id'))
                ->where('counted', true)->where('ordered_at', '>=', now()->startOfMonth())->count(),
            // Without any place everything is in one.
            'inventory.places' => max(1, $this->db()->table('inv_places')->whereIn('workspace_id', $this->group($workspace))->whereNull('removed_at')->count()),
            // A connected domain counts once, however many addresses it has.
            'domains.custom' => $this->db()->table('workspace_domains')->whereIn('workspace_id', $this->group($workspace))->count() + $this->db()->table('site_domains')->whereNull('workspace_domain_id')->whereIn('tenant_id', $this->db()->table('tenants')->whereIn('workspace_id', $this->group($workspace))->select('id'))->count(),
            default => 0,
        };
    }

    /** Is this address on a team of this account already, or invited to one? */
    public function hasSeat(string $workspace, string $email): bool
    {
        return $this->people($workspace)->contains(mb_strtolower(trim($email)));
    }

    /** Everybody who can open the account or one of its sites, and who is invited to one: each person once. @return Collection<int, string> */
    private function people(string $workspace): Collection
    {
        $ids = $this->group($workspace);
        $sites = $this->db()->table('tenants')->whereIn('workspace_id', $ids)->select('id');

        return $this->db()->table('users')->where(fn ($q) => $q
            ->whereIn('id', $this->db()->table('workspace_memberships')->whereIn('workspace_id', $ids)->select('user_id'))
            ->orWhereIn('id', $this->db()->table('site_members')->whereIn('tenant_id', $sites)->select('user_id')))->pluck('email')
            ->merge($this->db()->table('workspace_invitations')->whereIn('workspace_id', $ids)->whereNull('accepted_at')->where('expires_at', '>', now())->pluck('email'))
            ->map(static fn ($email): string => mb_strtolower((string) $email))->unique()->values();
    }

    /** Why $adding more is not possible, in words for the person who tries it; null when it is. */
    public function refusal(string $workspace, string $key, int $adding = 1): ?string
    {
        $limit = $this->limit($workspace, $key);
        if ($limit === null) {
            return null;
        }
        $planned = $this->planned($this->group($workspace));
        if ($limit === 0) {
            return $this->notIncluded($key, $planned);
        }
        if (FeatureCatalog::unit($key) === null) {
            return null;
        }
        $used = $this->used($workspace, $key);
        if ($used + $adding <= $limit) {
            return $key === 'inventory.marketplaces' ? $this->tooManyOrders($workspace) : null;
        }
        [$one, $many, $room] = self::WORDS[$key];
        $subject = $planned ? 'The plan includes' : 'Without a plan you can have';
        $instead = $planned ? 'change the plan' : 'choose a plan';
        if ($key === 'storage.media_bytes') {
            return $subject.' '.FeatureCatalog::bytes($limit).' for pictures, and '.($used >= $limit ? 'that is full' : FeatureCatalog::bytes($limit - $used).' is left').'. '.$room.', or '.$instead.'.';
        }

        return $subject.' '.number_format($limit).' '.($limit === 1 ? $one : $many).', and you have '.number_format($used).'. '.($limit === 1 && in_array($key, self::ALWAYS_ONE, true) ? ucfirst($instead) : $room.', or '.$instead).'.';
    }

    private function notIncluded(string $key, bool $planned): string
    {
        [$one, $many] = $key === 'staff.seats' ? ['', 'other people on the team'] : self::WORDS[$key];

        return $planned ? 'The plan does not include '.$many.'. Change the plan to use this.' : ucfirst($many).' '.($one === $many ? 'needs' : 'need').' a plan. Choose one to use this.';
    }

    /** Stops here when there is no room for $adding more. */
    public function need(string $workspace, string $key, string $field, int $adding = 1): void
    {
        if (($why = $this->refusal($workspace, $key, $adding)) !== null) {
            throw ValidationException::withMessages([$field => $why]);
        }
    }

    /**
     * Adds something while nobody else can add to this workspace, so two requests at once cannot both take the last
     * room.
     *
     * @template T
     *
     * @param  callable(): T  $add
     * @return T
     */
    public function adding(string $workspace, string $key, string $field, callable $add, int $adding = 1): mixed
    {
        return $this->db()->transaction(function () use ($workspace, $key, $field, $add, $adding): mixed {
            $this->db()->table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
            $this->need($workspace, $key, $field, $adding);

            return $add();
        });
    }

    /**
     * For <x-needs>: says it before a form is filled in, with the way to the plans for the one who can change them.
     *
     * @return list<array{ok: bool, text: string, fix?: array{0: string, 1: string}}>
     */
    public function missing(?User $viewer, string $workspace, string $key): array
    {
        $why = $this->refusal($workspace, $key);

        return $why === null ? [] : [['ok' => false, 'text' => $why] + $this->plans($viewer, $workspace)];
    }

    /** The same for what belongs to a person. @return list<array{ok: bool, text: string, fix?: array{0: string, 1: string}}> */
    public function missingFor(User $user, string $key): array
    {
        $why = $this->personRefusal($user, $key);

        return $why === null ? [] : [['ok' => false, 'text' => $why] + $this->plans($user, (string) $this->accounts->find((int) $user->getKey())?->id)];
    }

    // ---- Sites --------------------------------------------------------------------------------

    /** Why this person cannot start one more site; null when they can. */
    public function siteRefusal(User $owner): ?string
    {
        // Nobody has less than what is free, so without a free limit there is none.
        if ($owner->isSuperAdmin() || (config('platform_billing.free')['sites.count'] ?? null) === null) {
            return null;
        }
        $ids = $this->db()->table('workspaces')->where('owner_id', $owner->getKey())->pluck('id')->all();
        $limit = $this->total($ids, 'sites.count');
        $have = $this->sites($ids)->count();
        if ($limit === null || $have < $limit) {
            return null;
        }
        $many = number_format($limit).' '.($limit === 1 ? 'site' : 'sites');

        return $this->planned($ids) ? 'Your plan includes '.$many.', and you have '.number_format($have).'. Change the plan, then you can start another one.'
            : 'You can have '.$many.' without a plan. Choose a plan, then you can start another one.';
    }

    /** @return list<array{ok: bool, text: string, fix?: array{0: string, 1: string}}> */
    public function missingForSite(User $owner): array
    {
        $why = $this->siteRefusal($owner);

        return $why === null ? [] : [['ok' => false, 'text' => $why] + $this->plans($owner, (string) $this->accounts->of($owner)->id)];
    }

    /** One that could not be set up, or is deleted, does not count. @param list<string> $workspaces */
    private function sites(array $workspaces): \Illuminate\Database\Query\Builder
    {
        return $this->db()->table('tenants')->whereIn('workspace_id', $workspaces)->whereNotIn('status', ['provisioning_failed', 'closed']);
    }

    // -------------------------------------------------------------------------------------------

    /** @return array{fix?: array{0: string, 1: string}} */
    private function plans(?User $viewer, string $workspace): array
    {
        $owns = $viewer !== null && $workspace !== '' && $this->db()->table('workspaces')->where(['id' => $workspace, 'owner_id' => $viewer->getKey()])->exists();

        return $owns && $this->tools->on('billing') ? ['fix' => ['See plans', route('billing.checkout', ['workspace' => $workspace])]] : [];
    }

    /** More marketplace orders than the plan has, in words; null when not. They are always written down, or the stock would be wrong: too many only stop the next marketplace. */
    public function tooManyOrders(string $workspace): ?string
    {
        $limit = $this->limit($workspace, 'inventory.orders');
        if ($limit === null || $limit === 0 || ($used = $this->used($workspace, 'inventory.orders')) <= $limit) {
            return null;
        }

        return 'The plan includes '.number_format($limit).' marketplace orders a month, and you have '.number_format($used).'. All of them count and your stock stays right, but another marketplace needs a larger plan.';
    }

    /** Everything the owner of this workspace has: it counts together, for what is used and for the plans. @return list<string> */
    public function group(string $workspace): array
    {
        return $this->ofOwner($workspace)->pluck('id')->all();
    }

    /** @return list<string> */
    private function managed(User $user): array
    {
        return $this->db()->table('workspace_memberships')->where('user_id', $user->getKey())->whereIn('role', ['owner', 'admin'])->pluck('workspace_id')
            ->merge(Tenant::query()->whereIn('id', SiteMembers::siteIds((int) $user->getKey(), SiteMembers::MANAGERS))->whereNotNull('workspace_id')->pluck('workspace_id'))->unique()->values()->all();
    }

    private function ofOwner(string $workspace): \Illuminate\Database\Query\Builder
    {
        return $this->db()->table('workspaces')->where('owner_id', $this->db()->table('workspaces')->where('id', $workspace)->value('owner_id'));
    }

    private function marketplaces(string $workspace, bool $removed = false): \Illuminate\Database\Query\Builder
    {
        return $this->db()->table('inv_channels')->whereIn('workspace_id', $this->ofOwner($workspace)->select('id'))->where('kind', '<>', Channel::SITE)
            ->when(! $removed, fn ($q) => $q->whereNull('removed_at'));
    }

    /** @param list<string> $workspaces */
    private function planned(array $workspaces): bool
    {
        return $this->subscriptions($workspaces) !== [];
    }

    /** @param list<string> $workspaces @return array<string, string> workspace => current plan */
    private function subscriptions(array $workspaces): array
    {
        return $this->db()->table('billing_subscriptions')->whereIn('workspace_id', $workspaces)->whereIn('status', ['active', 'trialing'])
            ->where('period_starts_at', '<=', now())->where('period_ends_at', '>', now())->orderBy('period_starts_at')->pluck('plan_id', 'workspace_id')->all();
    }

    /** What the plans and overrides of these workspaces allow together. @param list<string> $workspaces */
    private function total(array $workspaces, string $key): ?int
    {
        $free = config('platform_billing.free')[$key] ?? null;
        if ($workspaces === []) {
            return $free;
        }
        if ($this->db()->table('workspaces')->join('users', 'users.id', '=', 'workspaces.owner_id')->whereIn('workspaces.id', $workspaces)->where('users.role', 'super_admin')->exists()) {
            return null;
        }
        $overrides = $this->db()->table('billing_admin_overrides')->whereIn('workspace_id', $workspaces)->where('feature_key', $key)->where('expires_at', '>', now())->orderBy('id')->get()->keyBy('workspace_id');
        $plans = $this->subscriptions($workspaces);
        $rules = $plans === [] ? collect() : $this->db()->table('billing_plan_features')->whereIn('plan_id', array_values($plans))->where('feature_key', $key)->get()->keyBy('plan_id');
        $extra = $this->addons->extra(array_keys($plans), $key);
        $trials = $plans === [] ? [] : $this->db()->table('billing_subscriptions')->whereIn('workspace_id', array_keys($plans))->where('status', 'trialing')->where('period_ends_at', '>', now())->pluck('workspace_id')->flip()->all();
        if ($plans === [] && $overrides->isEmpty()) {
            return $free;
        }
        $total = 0;
        $floor = FeatureCatalog::unit($key) === null ? 0 : $free;
        foreach ($workspaces as $workspace) {
            $rule = $overrides[$workspace] ?? (isset($plans[$workspace]) ? ($rules[$plans[$workspace]] ?? null) : false);
            if (isset($overrides[$workspace]) && count($overrides) >= max(1, count($plans))) {
                $floor = 0; // The platform owner decided, also when it is less than what is free.
            }
            if ($rule === false) {
                continue;
            }
            $limit = match (true) {
                // A plan from before sites were counted was for one site, next to the free one.
                $rule === null => $key === 'sites.count' ? 1 + (int) $free : null,
                ! $rule->enabled => 0,
                default => $rule->limit_quantity === null ? null : (int) $rule->limit_quantity,
            };
            if (isset($trials[$workspace]) && ! isset($overrides[$workspace])) {
                $limit = app(Trials::class)->capped($key, $limit);
            }
            if ($limit === null) {
                return null;
            }
            $total += $limit + ($extra[$workspace] ?? 0);
        }

        return $floor === null ? null : max($floor, $total);
    }

    /** Counts rows of a table in the schemas of all sites of the owner. */
    private function inSites(string $workspace, string $table, callable $count, ?string $type = null): int
    {
        return (int) Tenant::query()->whereIn('workspace_id', $this->group($workspace))->where('status', 'active')->when($type !== null, fn ($q) => $q->where('site_type', $type))->get()
            ->sum(static fn (Tenant $site): int => TenantScope::run($site, static fn (): int => $count(DB::connection('tenant')->table($table))));
    }
}
