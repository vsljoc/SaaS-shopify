<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Billing\FeatureCatalog;
use App\Models\Inventory\Channel;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ToolSwitches;
use App\Support\TenantScope;
use Illuminate\Database\Connection;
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
 * The stock of all stores of one person is kept in one workspace, while a plan belongs to one site. So for everything
 * about inventory the best plan among the owner's workspaces counts.
 */
final class PlanLimits
{
    public const KEYS = ['products.count', 'storage.media_bytes', 'staff.seats', 'inventory.marketplaces', 'inventory.orders', 'inventory.places', 'inventory.purchases', 'mcp.connect', 'domains.custom'];

    /** The first one is always there, so nobody can remove it to make room. */
    public const ALWAYS_ONE = ['staff.seats', 'inventory.places'];

    private const BY_OWNER = ['inventory.marketplaces', 'inventory.orders', 'inventory.places', 'inventory.purchases'];

    /** What a limit is called, and what makes room again. */
    private const WORDS = [
        'products.count' => ['product', 'products', 'Delete one you do not need, such as a sample product'],
        'staff.seats' => ['person on the team', 'people on the team', 'Remove someone or withdraw an invitation'],
        'inventory.marketplaces' => ['marketplace', 'marketplaces', 'Disconnect one'],
        'inventory.places' => ['place to keep stock', 'places to keep stock', 'Remove one'],
        'inventory.purchases' => ['purchase order', 'purchase orders', ''],
        'mcp.connect' => ['Connect AI', 'Connect AI', ''],
        'domains.custom' => ['address of your own', 'addresses of your own', 'Remove one'],
        'storage.media_bytes' => ['', 'pictures', 'Delete pictures you do not use'],
    ];

    public function __construct(private readonly ToolSwitches $tools, private readonly Addons $addons) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** null = no limit, 0 = not included. */
    public function limit(string $workspace, string $key): ?int
    {
        return $this->best($this->counted($workspace, $key), $key);
    }

    /** Only when the plan, an add-on or the platform owner says so: a plan version that does not name it does not give it. */
    public function grants(string $workspace, string $key): bool
    {
        $override = $this->db()->table('billing_admin_overrides')->where(['workspace_id' => $workspace, 'feature_key' => $key])->where('expires_at', '>', now())->orderByDesc('id')->first();
        if ($override !== null) {
            return (bool) $override->enabled;
        }
        $plan = $this->subscriptions([$workspace])[$workspace] ?? null;

        return $plan !== null && ($this->addons->extra([$workspace], $key) !== []
            || $this->db()->table('billing_plan_features')->where(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true])->exists());
    }

    /** For what belongs to a person and not to a site: the best plan of the workspaces they look after. Null when it is included. */
    public function personRefusal(User $user, string $key): ?string
    {
        $workspaces = $user->isSuperAdmin() ? [] : $this->managed($user);
        if ($user->isSuperAdmin() || $this->best($workspaces, $key) !== 0) {
            return null;
        }

        return $this->notIncluded($key, $this->planned($workspaces));
    }

    /** How many there are now; for storage, in bytes. */
    public function used(string $workspace, string $key): int
    {
        return match ($key) {
            'products.count' => $this->inSites($workspace, 'site_products', static fn ($rows): int => $rows->count(), 'ecommerce'),
            'storage.media_bytes' => $this->inSites($workspace, 'site_media', static fn ($rows): int => (int) $rows->sum('bytes')),
            // An open invitation already has its place, or the person could not come in any more.
            'staff.seats' => $this->db()->table('workspace_memberships')->where('workspace_id', $workspace)->count()
                + $this->db()->table('workspace_invitations')->where('workspace_id', $workspace)->whereNull('accepted_at')->where('expires_at', '>', now())->distinct()->count('email'),
            'inventory.marketplaces' => $this->marketplaces($workspace)->count(),
            'inventory.orders' => $this->db()->table('inv_orders')->whereIn('channel_id', $this->marketplaces($workspace, removed: true)->select('id'))
                ->where('counted', true)->where('ordered_at', '>=', now()->startOfMonth())->count(),
            // Without any place everything is in one.
            'inventory.places' => max(1, $this->db()->table('inv_places')->where('workspace_id', $workspace)->whereNull('removed_at')->count()),
            'domains.custom' => $this->db()->table('site_domains')->whereIn('tenant_id', $this->db()->table('tenants')->where('workspace_id', $workspace)->select('id'))->count(),
            default => 0,
        };
    }

    /** Why $adding more is not possible, in words for the person who tries it; null when it is. */
    public function refusal(string $workspace, string $key, int $adding = 1): ?string
    {
        $limit = $this->limit($workspace, $key);
        if ($limit === null) {
            return null;
        }
        $planned = $this->planned($this->counted($workspace, $key));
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

        return $why === null ? [] : [['ok' => false, 'text' => $why] + $this->plans($user, (string) $this->db()->table('workspaces')->where('owner_id', $user->getKey())->orderBy('created_at')->value('id'))];
    }

    // ---- Sites --------------------------------------------------------------------------------

    /**
     * Every site has its own plan, so a person could start any number of free ones. They can have a few without a plan;
     * the next one is possible when one of those gets a plan.
     */
    public function siteRefusal(User $owner): ?string
    {
        $most = config('platform_billing.free')['sites'] ?? null;
        if ($most === null || $owner->isSuperAdmin()) {
            return null;
        }
        $free = $this->freeSites($owner);
        if (count($free) < (int) $most) {
            return null;
        }

        return 'You can have '.number_format((int) $most).' '.((int) $most === 1 ? 'site' : 'sites').' without a plan. Choose a plan for '.(count($free) === 1 ? '“'.$free[0]->store_name.'”' : 'one of your sites').', then you can start another one.';
    }

    /** @return list<array{ok: bool, text: string, fix?: array{0: string, 1: string}}> */
    public function missingForSite(User $owner): array
    {
        $why = $this->siteRefusal($owner);

        return $why === null ? [] : [['ok' => false, 'text' => $why] + $this->plans($owner, (string) $this->freeSites($owner)[0]->workspace_id)];
    }

    /** Sites of this person without a current plan, oldest first. One that could not be set up does not count. @return list<object> */
    private function freeSites(User $owner): array
    {
        $sites = $this->db()->table('tenants')->where('owner_id', $owner->getKey())->whereNotIn('status', ['provisioning_failed', 'closed'])->orderBy('created_at')->orderBy('id')->get(['id', 'store_name', 'workspace_id']);
        $paid = $this->subscriptions($sites->pluck('workspace_id')->filter()->all());

        return $sites->reject(static fn (object $site): bool => isset($paid[$site->workspace_id]))->values()->all();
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

    /** The workspaces whose plans count for this one. @return list<string> */
    private function counted(string $workspace, string $key): array
    {
        return in_array($key, self::BY_OWNER, true) ? $this->ofOwner($workspace)->pluck('id')->all() : [$workspace];
    }

    /** @return list<string> */
    private function managed(User $user): array
    {
        return $this->db()->table('workspace_memberships')->where('user_id', $user->getKey())->whereIn('role', ['owner', 'admin'])->pluck('workspace_id')->all();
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

    /** The highest limit among these workspaces. @param list<string> $workspaces */
    private function best(array $workspaces, string $key): ?int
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
        $best = 0;
        foreach ($workspaces as $workspace) {
            $rule = $overrides[$workspace] ?? (isset($plans[$workspace]) ? ($rules[$plans[$workspace]] ?? null) : false);
            $limit = match (true) {
                $rule === false => $free,
                $rule === null => null,
                ! $rule->enabled => 0,
                default => $rule->limit_quantity === null ? null : (int) $rule->limit_quantity,
            };
            if ($limit === null) {
                return null;
            }
            $best = max($best, $limit + ($extra[$workspace] ?? 0));
        }

        return $best;
    }

    /** Counts rows of a table in the schemas of the workspace's sites. */
    private function inSites(string $workspace, string $table, callable $count, ?string $type = null): int
    {
        return (int) Tenant::query()->where('workspace_id', $workspace)->where('status', 'active')->when($type !== null, fn ($q) => $q->where('site_type', $type))->get()
            ->sum(static fn (Tenant $site): int => TenantScope::run($site, static fn (): int => $count(DB::connection('tenant')->table($table))));
    }
}
