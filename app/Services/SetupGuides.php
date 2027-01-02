<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Inventory\Channel;
use App\Models\Shipping\CourierAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Platform\Guides;
use App\Repositories\SiteThemeRepository;
use App\Shipping\ShippingSettings;
use App\Site\Policies;
use App\Support\TenantScope;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * How far the setup of each feature is. Steps are never ticked by hand: each one names a fact, and the facts are read
 * from what is really saved. A fact that can't be read is left open, never guessed.
 */
final class SetupGuides
{
    private const SECONDS = 60;

    public function __construct(private readonly SiteThemeRepository $themes, private readonly ToolSwitches $tools) {}

    /**
     * The guides of the screens in this menu, in the order of App\Platform\Guides.
     *
     * @param  array<string, array{items: list<array<string, mixed>>}>  $menu
     * @return array<string, array<string, mixed>>
     */
    public function all(User $user, ?Tenant $site, array $menu): array
    {
        $screens = array_merge(...array_values(array_map(static fn (array $area): array => array_column($area['items'], null, 'key'), $menu)) ?: [[]]);
        $found = [];
        foreach (array_intersect_key(Guides::ALL, $screens) as $key => $guide) {
            $found[$key] = $this->fill($guide, $screens[$key], $this->facts($user, $site), $site);
        }

        return $found;
    }

    /** @param array<string, array{items: list<array<string, mixed>>}> $menu @return ?array<string, mixed> */
    public function one(string $screen, User $user, ?Tenant $site, array $menu): ?array
    {
        return Guides::of($screen) === null ? null : ($this->all($user, $site, $menu)[$screen] ?? null);
    }

    /** Forgets what was read for this person, for every site at once. */
    public function forget(User $user): void
    {
        Cache::forever('guides.since:'.$user->getKey(), (string) Str::ulid());
    }

    /** @return array<string, mixed> the guide with the state of each step, how many are done, and the next one */
    private function fill(array $guide, array $item, array $facts, ?Tenant $site): array
    {
        $steps = [];
        foreach ($guide['steps'] as [$title, $text, $target, $fact]) {
            [$route, $part] = explode('#', $target) + [1 => null];
            $open = Route::has($route) && $this->tools->blocking($route) === null;
            $ofSite = $open && in_array('tenantId', Route::getRoutes()->getByName($route)->parameterNames(), true);
            $steps[] = [
                'title' => $title, 'text' => $text,
                'url' => $open && (! $ofSite || $site) ? route($route, $ofSite ? $site->getKey() : []).($part === null ? '' : '#'.$part) : null,
                'state' => $fact === null ? 'try' : (($facts[$fact] ?? false) ? 'done' : 'open'),
            ];
        }
        $states = array_count_values(array_column($steps, 'state'));
        $done = $states['done'] ?? 0;
        $all = $done + ($states['open'] ?? 0);
        $next = array_search('open', array_column($steps, 'state'), true);

        return [
            'key' => $item['key'], 'label' => $item['label'], 'icon' => $item['icon'], 'url' => $item['url'], 'title' => $guide['title'], 'ready' => $guide['ready'],
            'steps' => $steps, 'done' => $done, 'all' => $all, 'next' => $next === false ? null : $steps[$next],
            'works' => $done === $all || ($facts[$guide['enough'] ?? ''] ?? false), 'finished' => $done === $all,
        ];
    }

    /** @return array<string, bool> */
    private function facts(User $user, ?Tenant $site): array
    {
        $key = $this->key($user, $site?->getKey());
        $seen = Cache::get($key);
        if (! is_array($seen)) {
            $seen = $this->ofPerson($user) + ($site === null ? [] : $this->ofSite($site));
            Cache::put($key, $seen, self::SECONDS);
        }

        return $seen;
    }

    /** @return array<string, bool> */
    private function ofSite(Tenant $site): array
    {
        $db = $this->db();
        $inside = $site->status !== 'active' ? [] : $this->ask(fn (): array => TenantScope::run($site, fn (): array => $this->inside($site)), []);
        $domains = $this->ask(fn () => $db->table('site_domains')->where('tenant_id', $site->id)->get(['verified_at', 'secure_at']), collect());
        $mail = $this->ask(fn () => $db->table('site_email_settings')->where('tenant_id', $site->id)->first(['enabled', 'from_address']), null);
        $couriers = $this->ask(fn () => $db->table('ship_accounts')->where('tenant_id', $site->id)->whereNull('removed_at')->pluck('status'), collect());
        $member = $this->ask(fn (): bool => $db->table('site_members')->where('tenant_id', $site->id)->where('user_id', '<>', $site->owner_id)->exists(), false);

        return $inside + [
            'site.domain' => $domains->isNotEmpty(),
            'site.verified' => $domains->contains(fn (object $d): bool => $d->verified_at !== null),
            'site.secure' => $domains->contains(fn (object $d): bool => $d->secure_at !== null),
            'email.sender' => filled($mail?->from_address),
            'email.on' => (bool) $mail?->enabled,
            'couriers.any' => $couriers->isNotEmpty(),
            'couriers.ready' => $couriers->contains(CourierAccount::ACTIVE),
            'couriers.parcel' => $this->ask(fn (): bool => $db->table('ship_parcels')->where('tenant_id', $site->id)->whereNotNull('booked_at')->exists(), false),
            'team.member' => $member,
            'team.invited' => $member || $this->ask(fn (): bool => $db->table('workspace_invitations')->where('tenant_id', $site->id)->exists(), false),
        ];
    }

    /** Read inside the site's own schema. @return array<string, bool> */
    private function inside(Tenant $site): array
    {
        $db = DB::connection('tenant');
        $theme = $this->themes->publishStateForCurrentTenant();
        $saved = $db->table('site_settings')->whereIn('key', [SiteBusiness::KEY, ShippingSettings::KEY, ShippingSettings::COD_KEY])->pluck('value', 'key')
            ->map(static fn (mixed $v): array => is_array($v) ? $v : (array) json_decode((string) $v, true));
        $who = $saved[SiteBusiness::KEY] ?? [];
        $facts = [
            'site.design' => $theme['template'] !== null, 'site.published' => $theme['published'],
            'business.who' => $who !== [] && Policies::missing($who) === [], 'business.saved' => $who !== [],
        ];
        if ($site->site_type !== 'ecommerce') {
            return $facts;
        }
        $products = $db->table('site_products')->selectRaw("count(*) as n, count(image_path) as pictures, count(case when status = 'published' then 1 end) as published")->first();
        $gateways = $db->table('payment_gateway_settings')->get(['is_active', 'is_test_mode', 'api_key', 'api_secret']);
        $cod = ShippingSettings::normaliseCod($saved[ShippingSettings::COD_KEY] ?? null)['enabled'];
        $live = $gateways->contains(static fn (object $g): bool => $g->is_active && ! $g->is_test_mode);
        $ship = $saved[ShippingSettings::KEY] ?? null;

        return $facts + [
            'products.any' => (int) $products->n > 0, 'products.picture' => (int) $products->pictures > 0 || $this->ask(fn (): bool => $db->table('site_product_images')->exists(), false), 'products.published' => (int) $products->published > 0,
            'products.category' => $this->ask(fn (): bool => $db->table('site_category_product')->exists(), false),
            'payments.chosen' => $cod || $gateways->isNotEmpty(), 'payments.keys' => $gateways->contains(static fn (object $g): bool => filled($g->api_key) || filled($g->api_secret)),
            'payments.paid' => $db->table('order_payments')->where('status', 'paid')->exists(), 'payments.live' => $live, 'payments.works' => $cod || $live,
            'shipping.saved' => $ship !== null, 'shipping.origin' => filled($ship['origin_pincode'] ?? null) && filled($ship['origin_state'] ?? null),
        ];
    }

    /** @return array<string, bool> */
    private function ofPerson(User $user): array
    {
        $db = $this->db();
        $mine = $this->ask(fn (): array => $db->table('workspaces')->whereNull('merged_into')->where(fn ($q) => $q->where('owner_id', $user->id)
            ->orWhereIn('id', $db->table('workspace_memberships')->where('user_id', $user->id)->where('role', 'admin')->select('workspace_id')))->pluck('id')->all(), []);
        $any = fn (string $table, ?Closure $more = null): bool => $mine !== [] && $this->ask(function () use ($db, $table, $more, $mine): bool {
            $q = $db->table($table)->whereIn($table.'.workspace_id', $mine);

            return ($more === null ? $q : $more($q))->exists();
        }, false);
        $market = static fn ($q) => $q->where('kind', '<>', Channel::SITE)->whereNull('removed_at');

        return [
            'stock.items' => $any('inv_items'), 'stock.counted' => $any('inv_items', static fn ($q) => $q->where('on_hand', '<>', 0)),
            'channels.any' => $any('inv_channels', $market), 'channels.active' => $any('inv_channels', static fn ($q) => $market($q)->where('status', Channel::ACTIVE)),
            'channels.matched' => $any('inv_channels', static fn ($q) => $q->join('inv_listings', 'inv_listings.channel_id', '=', 'inv_channels.id')->where('inv_channels.kind', '<>', Channel::SITE)
                ->whereNull('inv_channels.removed_at')->whereNotNull('inv_listings.item_id')),
            'domain.any' => $any('workspace_domains'), 'domain.proved' => $any('workspace_domains', static fn ($q) => $q->whereNotNull('verified_at')),
            'domain.used' => $any('workspace_domains', static fn ($q) => $q->join('site_domains', 'site_domains.workspace_domain_id', '=', 'workspace_domains.id')),
            'domain.works' => $any('workspace_domains', static fn ($q) => $q->join('site_domains', 'site_domains.workspace_domain_id', '=', 'workspace_domains.id')->whereNotNull('site_domains.secure_at')),
            'calendar.hours' => $any('cal_schedules'), 'calendar.type' => $any('cal_event_types', static fn ($q) => $q->whereNull('archived_at')), 'calendar.page' => $any('cal_booking_pages'),
            'calendar.connected' => $any('cal_connections', static fn ($q) => $q->where('user_id', $user->id)), 'calendar.booked' => $any('cal_bookings'),
            'bot.any' => $any('ai_assistants'), 'bot.taught' => $any('ai_assistants', static fn ($q) => $q->whereNotNull('active_release_id')),
            'bot.asked' => $any('ai_assistants', static fn ($q) => $q->join('ai_requests', 'ai_requests.assistant_id', '=', 'ai_assistants.id')), 'bot.live' => $any('ai_deployments', static fn ($q) => $q->where('enabled', true)),
        ];
    }

    private function key(User $user, ?string $site): string
    {
        return 'guides:'.$user->getKey().':'.($site ?? '').':'.Cache::get('guides.since:'.$user->getKey(), '');
    }

    /** One thing that can't be read must not take the page down with it. */
    private function ask(Closure $read, mixed $otherwise): mixed
    {
        try {
            return $read();
        } catch (Throwable $failure) {
            Log::debug('Setup guides: one fact could not be read', ['exception_type' => $failure::class]);

            return $otherwise;
        }
    }

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}
