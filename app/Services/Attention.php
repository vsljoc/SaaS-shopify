<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Models\Inventory\Purchase;
use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Platform\ToolCatalog;
use App\Repositories\SiteThemeRepository;
use App\Services\Ai\AiCredits;
use App\Services\Ai\ChatTeams;
use App\Services\Billing\PlanLimits;
use App\Services\Calendar\Video\VideoMinutes;
use App\Services\Inventory\Days;
use App\Services\Inventory\PriceBook;
use App\Services\Inventory\ReorderReport;
use App\Shipping\ShippingSettings;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Everything of one person's tools that needs a look now, worst first: it fills the bell, the marks in the menu, the
 * list on Home and the line on top of a screen. Read only. Each tool is read on its own, so one that cannot be read
 * leaves out its own lines and nothing else; tools that are switched off are not read at all.
 *
 * An item: level (bad: stopped or losing money, warn: waits for you, info: good to know), screen (App\Platform\Screens),
 * text, detail, fix (label of the button), route + params (where the button leads), site (id, for screens of one site).
 */
final class Attention
{
    private const SECONDS = 60;

    private const MAX_SITES = 12;

    private const ORDER = ['bad' => 0, 'warn' => 1, 'info' => 2];

    /** Below this many credits a chatbot may stop within a day. */
    private const LOW_CREDITS = 5;

    public function __construct(
        private readonly ToolSwitches $tools,
        private readonly SiteThemeRepository $themes,
        private readonly ChatTeams $chats,
        private readonly PlanLimits $limits,
        private readonly VideoMinutes $video,
    ) {}

    /**
     * @param  Collection<int, Tenant>  $sites  the sites this person can open
     * @return array{items: list<array<string, mixed>>, counts: array<string, int>, sites: array<string, array<string, mixed>>, today: int, chats: int}
     */
    public function for(User $user, Collection $sites, bool $fresh = false): array
    {
        $key = 'attention:'.$user->getKey();
        if ($fresh) {
            Cache::forget($key);
        }

        // An alert must never lead to a tool that was switched off in the meantime.
        $on = implode(',', array_filter(ToolCatalog::keys(), fn (string $tool): bool => $this->tools->switchedOn($tool)));
        $seen = Cache::get($key);
        if (! is_array($seen) || ($seen['on'] ?? null) !== $on) {
            $seen = $this->read($user, $sites) + ['on' => $on];
            Cache::put($key, $seen, self::SECONDS);
        }

        return $seen;
    }

    public function forget(User $user): void
    {
        Cache::forget('attention:'.$user->getKey());
    }

    private function read(User $user, Collection $sites): array
    {
        $workspaces = $this->ask(fn () => $this->workspaces($user), collect());
        $managed = $workspaces->where('manages', true)->pluck('id')->all();
        $all = $workspaces->pluck('id')->all();
        [$siteItems, $facts] = $this->sites($sites);
        $chats = $this->tools->on('inbox') ? $this->ask(fn () => $this->chats->needsMe($user), 0) : 0;
        $items = array_merge(
            $siteItems,
            $this->tools->on('inventory') ? $this->ask(fn () => $this->inventory($managed), []) : [],
            $this->tools->on('calendar') ? $this->ask(fn () => $this->calendar($user, $all, $managed), []) : [],
            $chats > 0 ? [$this->item('warn', 'inbox', $chats === 1 ? 'A visitor waits for an answer' : $chats.' chats wait for an answer', 'Answer', 'ai.inbox.index', ['filter' => 'waiting'])] : [],
            $this->tools->on('ai') ? $this->ask(fn () => $this->assistants($managed), []) : [],
            $this->tools->on('billing') ? $this->ask(fn () => $this->billing($workspaces->where('owns', true)), []) : [],
            $user->isSuperAdmin() ? $this->ask(fn () => $this->platform(), []) : [],
        );
        usort($items, static fn (array $a, array $b): int => self::ORDER[$a['level']] <=> self::ORDER[$b['level']]);

        return [
            'items' => $items,
            'counts' => ['inbox' => $chats],
            'sites' => $facts,
            'today' => $this->tools->on('calendar') ? $this->ask(fn () => $this->bookingsToday($user, $managed), 0) : 0,
            'chats' => $chats,
        ];
    }

    // ---- Sites ------------------------------------------------------------------------------------

    /** @return array{0: list<array<string, mixed>>, 1: array<string, array<string, mixed>>} */
    private function sites(Collection $sites): array
    {
        $items = [];
        $facts = [];
        foreach ($sites->where('status', 'provisioning_failed') as $site) {
            $items[] = $this->item('bad', 'sites', $site->store_name.' could not be set up', 'See what happened', 'sites.provisioning', [$site->id], $site->id);
        }
        if (tenancy()->initialized) {
            return [$items, $facts];
        }
        // The list has a few columns only; opening a site needs the whole record.
        foreach (Tenant::query()->whereKey($sites->where('status', 'active')->take(self::MAX_SITES)->pluck('id'))->get() as $site) {
            $fact = $this->ask(function () use ($site): array {
                tenancy()->initialize($site);
                try {
                    return $this->facts($site);
                } finally {
                    tenancy()->end();
                }
            }, null);
            if ($fact === null) {
                continue;
            }
            $facts[$site->id] = $fact;
            $items = array_merge($items, $this->siteItems($site, $fact));
        }

        return [$items, $facts];
    }

    /** What one site has waiting, read inside its own schema. @return array<string, mixed> */
    private function facts(Tenant $site): array
    {
        $db = DB::connection('tenant');
        $state = $this->themes->publishStateForCurrentTenant();
        $facts = ['published' => $state['published'], 'has_draft' => $state['has_draft'], 'leads' => $db->table('site_leads')->where('status', 'new')->count()];
        if ($site->site_type === 'ecommerce') {
            $open = $db->table('orders')->whereIn('status', Order::openStatuses())
                ->selectRaw("count(*) as n, count(case when payment_status = 'paid' or payment_method = 'cod' then 1 end) as ready, min(case when payment_status = 'paid' or payment_method = 'cod' then created_at end) as oldest")->first();
            $facts += [
                'orders' => (int) $open->n, 'to_ship' => (int) $open->ready, 'oldest' => $open->oldest,
                'products' => $db->table('site_products')->where('status', 'published')->count(),
                'sold_out' => $db->table('site_products')->where('status', 'published')->where('stock_quantity', '<=', 0)->count(),
                'can_pay' => $db->table('payment_gateway_settings')->where('is_active', true)->exists()
                    || ShippingSettings::normaliseCod(json_decode((string) $db->table('site_settings')->where('key', ShippingSettings::COD_KEY)->value('value'), true))['enabled'],
            ];
            if ($this->tools->on('parcels')) {
                $facts['parcels'] = \App\Models\Shipping\Parcel::query()->toBase()->where('tenant_id', $site->id)
                    ->selectRaw("count(case when state = 'checking' and next_at is null and courier <> 'bharatship' then 1 end) as unclear, count(case when state = 'undelivered' then 1 end) as undelivered, count(case when state = 'failed' and created_at > ? and not exists (select 1 from ship_parcels p where p.tenant_id = ship_parcels.tenant_id and p.order_id = ship_parcels.order_id and p.id > ship_parcels.id) then 1 end) as failed", [now()->subDays(7)])->first();
                $facts['couriers'] = \App\Models\Shipping\CourierAccount::query()->connected()->where(['tenant_id' => $site->id, 'status' => 'problem'])->get(['id', 'name', 'last_error']);
            }
        } elseif (HotelBookingService::isHotelSite($site)) {
            $facts['requests'] = $db->table('hotel_bookings')->where('status', 'pending')->count();
        }

        return $facts;
    }

    /** @return list<array<string, mixed>> */
    private function siteItems(Tenant $site, array $f): array
    {
        $items = [];
        $id = $site->id;
        $name = $site->store_name;
        if (($f['to_ship'] ?? 0) > 0 && $this->tools->on('orders')) {
            $late = Carbon::parse($f['oldest'])->lt(now()->subDays(2));
            $items[] = $this->item($late ? 'bad' : 'warn', 'orders', $f['to_ship'].' '.Str::plural('order', $f['to_ship']).' to send at '.$name, 'Open orders', 'admin.orders.index', [$id], $id,
                $late ? 'The oldest has waited since '.Carbon::parse($f['oldest'])->format('j M').'.' : null);
        }
        foreach ($f['couriers'] ?? [] as $account) {
            $items[] = $this->item('bad', 'own-couriers', $account->name.' does not accept your keys at '.$name, 'Enter them again', 'admin.couriers.edit', [$id, $account->id], $id, $account->last_error);
        }
        if ($p = $f['parcels'] ?? null) {
            foreach (['unclear' => ['bad', 'may be booked or not: please look', 'Settle it', 'attention'], 'failed' => ['bad', 'could not be booked', 'See why', 'failed'], 'undelivered' => ['warn', 'not delivered at the first try', 'See them', 'undelivered']] as $kind => [$level, $words, $fix, $show]) {
                if ($p->$kind > 0) {
                    $items[] = $this->item($level, 'parcels', $p->$kind.' '.Str::plural('parcel', (int) $p->$kind).' of '.$name.' '.$words, $fix, 'admin.parcels.index', [$id, 'show' => $show], $id);
                }
            }
        }
        if (($f['can_pay'] ?? true) === false && $f['published'] && $this->tools->on('payments')) {
            $items[] = $this->item('bad', 'payments', 'Nobody can pay at '.$name.' yet', 'Set up payments', 'admin.payment-settings', [$id], $id, 'Online payment and cash on delivery are both off.');
        }
        if (($f['requests'] ?? 0) > 0 && $this->tools->on('hotels')) {
            $items[] = $this->item('warn', 'hotels', $f['requests'].' booking '.Str::plural('request', $f['requests']).' for '.$name, 'Answer', 'sites.hotels.index', [$id], $id);
        }
        if ($f['leads'] > 0 && $this->tools->on('leads')) {
            $items[] = $this->item('warn', 'leads', $f['leads'].' new '.Str::plural('message', $f['leads']).' at '.$name, 'Read', 'sites.leads', [$id], $id);
        }
        if (($f['sold_out'] ?? 0) > 0 && $this->tools->on('products')) {
            $items[] = $this->item('warn', 'products', $f['sold_out'].' '.Str::plural('product', $f['sold_out']).' sold out at '.$name, 'Add stock', 'sites.products', [$id, 'stock' => 'out'], $id);
        }
        if (! $f['published'] && $this->tools->on('design')) {
            $items[] = $this->item('warn', 'design', $name.' is not published, so nobody can see it', 'Finish design', 'sites.design', [$id], $id);
        }

        return $items;
    }

    // ---- Inventory --------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function inventory(array $workspaces): array
    {
        $items = [];
        $db = $this->db();
        foreach ($db->table('inv_channels')->whereIn('workspace_id', $workspaces)->whereNull('removed_at')->whereIn('status', [Channel::PROBLEM, Channel::REVIEW])->orderBy('name')->get(['id', 'name', 'status', 'last_error', 'listings_read_at']) as $c) {
            if ($c->status === Channel::PROBLEM) {
                $items[] = $this->item('bad', 'marketplaces', $c->name.' stopped: its stock is not updated', 'Fix it', 'inventory.channels.show', [$c->id], null, $c->last_error);
            } elseif ($c->listings_read_at !== null) {
                $items[] = $this->item('warn', 'marketplaces', $c->name.' is ready: check its numbers, then start', 'Check', 'inventory.channels.show', [$c->id]);
            }
        }
        $failed = $db->table('inv_listings as l')->join('inv_channels as c', 'c.id', '=', 'l.channel_id')->whereIn('c.workspace_id', $workspaces)->whereNull('c.removed_at')->whereNull('l.gone_at')->whereNotNull('l.error')->where('c.status', Channel::ACTIVE)
            ->groupBy('c.id', 'c.name')->orderBy('c.name')->selectRaw('c.id, c.name, count(*) as n')->get();
        foreach ($failed as $c) {
            $items[] = $this->item('warn', 'marketplaces', $c->n.' '.Str::plural('listing', (int) $c->n).' not updated at '.$c->name, 'See why', 'inventory.channels.show', [$c->id, 'show' => 'errors']);
        }
        if ($this->tools->on('inventory.prices')) {
            $sending = $db->table('inv_channels as c')->whereIn('c.workspace_id', $workspaces)->whereNull('c.removed_at')->where('c.status', Channel::ACTIVE)->whereNotNull('c.prices_on_at');
            foreach ((clone $sending)->whereNotNull('c.price_error')->where('c.price_failures', '>', 1)->orderBy('c.name')->get(['c.id', 'c.name', 'c.price_error']) as $c) {
                $items[] = $this->item('warn', 'marketplaces', 'Your prices do not reach '.$c->name, 'See why', 'inventory.prices.show', [$c->id], null, $c->price_error);
            }
            $waiting = $sending->join('inv_listings as l', 'l.channel_id', '=', 'c.id')->whereNull('l.gone_at')->where(fn ($q) => $q->whereIn('l.price_hold', PriceBook::TO_CHECK)->orWhereNotNull('l.price_error'))->groupBy('c.id', 'c.name')->orderBy('c.name')
                ->selectRaw('c.id, c.name, count(l.id) as n, count(l.price_error) as refused')->get();
            foreach ($waiting as $c) {
                [$n, $refused] = [(int) $c->n, (int) $c->refused];
                $items[] = $refused > 0 ? $this->item('warn', 'marketplaces', $refused.' '.Str::plural('price', $refused).' not accepted by '.$c->name, 'See why', 'inventory.prices.show', [$c->id, 'show' => 'refused'])
                    : $this->item('warn', 'marketplaces', $n.' '.Str::plural('price', $n).' for '.$c->name.' '.($n === 1 ? 'needs' : 'need').' a look', 'Check', 'inventory.prices.show', [$c->id, 'show' => 'check']);
            }
        }
        if ($this->tools->on('billing')) {
            // The plan of the owner counts for all their workspaces, so the same words once.
            $selling = $db->table('inv_channels')->whereIn('workspace_id', $workspaces)->where('kind', '<>', Channel::SITE)->whereNull('removed_at')->distinct()->pluck('workspace_id');
            foreach ($selling->mapWithKeys(fn (string $id): array => [$this->limits->tooManyOrders($id) ?? '' => $id])->forget('') as $why => $id) {
                $items[] = $this->item('warn', 'billing', 'More marketplace orders this month than your plan has', 'See plans', 'billing.checkout', ['workspace' => $id], null, $why);
            }
        }
        $mine = $db->table('inv_items')->whereIn('workspace_id', $workspaces)->whereNull('archived_at');
        $below = (clone $mine)->where('on_hand', '<', 0)->orderBy('on_hand')->first(['id', 'name', 'on_hand']);
        if ($below) {
            $items[] = $this->item('bad', 'inventory', $below->name.': '.abs((int) $below->on_hand).' more sold than you have', 'Correct the count', 'inventory.items.show', [$below->id]);
        }
        $counts = (clone $mine)->selectRaw('count(case when '.Item::AVAILABLE_SQL.' <= 0 then 1 end) as gone, count(case when '.Item::AVAILABLE_SQL.' > 0 and '.Item::AVAILABLE_SQL.' <= low_at then 1 end) as low')->first();
        if ((int) $counts->gone > 0) {
            $items[] = $this->item('bad', 'inventory', $counts->gone.' '.Str::plural('product', (int) $counts->gone).' sold out everywhere', 'Add stock', 'inventory.stock', ['show' => 'out']);
        }
        if ((int) $counts->low > 0) {
            $items[] = $this->item('warn', 'inventory', $counts->low.' '.Str::plural('product', (int) $counts->low).' running low', 'See them', 'inventory.stock', ['show' => 'low']);
        }
        if ($this->tools->on('inventory.purchases')) {
            $late = $db->table('inv_purchases')->whereIn('workspace_id', $workspaces)->where('status', Purchase::ORDERED)->where('expected_on', '<', Days::today()->format('Y-m-d'))->orderBy('expected_on')->limit(2)->get(['id', 'seq', 'workspace_id']);
            if ($late->isNotEmpty()) {
                $first = $late->first();
                $items[] = $late->count() === 1 ? $this->item('warn', 'inventory', 'Purchase order PO-'.str_pad((string) $first->seq, 4, '0', STR_PAD_LEFT).' should have arrived', 'Book it in', 'inventory.purchases.show', [$first->id])
                    : $this->item('warn', 'inventory', 'Several purchase orders should have arrived', 'See them', 'inventory.purchases.index', ['workspace' => $first->workspace_id]);
            }
        }
        if ($this->tools->on('inventory.analytics')) {
            foreach ($workspaces as $workspace) {
                $due = app(ReorderReport::class)->due($workspace);
                if ($due > 0) {
                    $items[] = $this->item('warn', 'inventory', $due.' '.Str::plural('product', $due).' '.($due === 1 ? 'runs' : 'run').' out before new stock can arrive', 'See what to order', 'inventory.reorder', ['workspace' => $workspace]);
                }
            }
        }

        return $items;
    }

    // ---- Calendar ---------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function calendar(User $user, array $all, array $managed): array
    {
        $items = [];
        $db = $this->db();
        $asked = $this->meetings($user, $managed)->whereIn('workspace_id', $all)->where('status', 'pending')->where('starts_at', '>', now())->count();
        if ($asked > 0) {
            $items[] = $this->item('warn', 'calendar', $asked.' '.Str::plural('booking', $asked).' '.($asked === 1 ? 'waits' : 'wait').' for your yes', 'Answer', 'calendar.bookings.index', ['view' => 'pending']);
        }
        foreach ($db->table('cal_connections')->where('user_id', $user->id)->where('status', 'needs_reconnect')->get(['workspace_id', 'provider']) as $c) {
            $items[] = $this->item('bad', 'hours', ($c->provider === 'google' ? 'Google Calendar' : 'Outlook').' is disconnected, so its meetings no longer block your times', 'Connect again', 'calendar.availability', ['workspace' => $c->workspace_id]);
        }
        if ($this->tools->on('calendar.payments')) {
            $refunds = $db->table('cal_booking_payments')->whereIn('workspace_id', $managed)->where('status', 'refund_failed')->count();
            if ($refunds > 0) {
                $items[] = $this->item('bad', 'calendar', $refunds.' '.Str::plural('refund', $refunds).' did not go through', 'Try again', 'calendar.payments');
            }
        }
        if ($this->tools->on('calendar.api') && $db->table('cal_webhook_endpoints')->whereIn('workspace_id', $managed)->whereNotNull('disabled_at')->exists()) {
            $items[] = $this->item('warn', 'calendar', 'A webhook was switched off because its address did not answer', 'Look at it', 'calendar.developers');
        }
        if ($this->tools->on('calendar.video') && $this->tools->on('billing')) {
            foreach ($this->video->running($managed) as $workspace => $v) {
                $over = $v['used'] >= $v['limit'];
                $items[] = $this->item($over ? 'bad' : 'warn', 'calendar', match (true) {
                    $v['limit'] === 0 => 'Your plan has no video minutes, so your booked video meetings cannot start',
                    $over => 'Video minutes are used up, so your next video meetings cannot start',
                    default => 'Most video minutes of this month are used',
                }, 'Add minutes', 'billing.checkout', ['workspace' => $workspace], null,
                    $v['limit'] === 0 ? null : number_format($v['used']).' of '.number_format($v['limit']).' used. New ones come on '.now()->startOfMonth()->addMonth()->format('j M').'.');
            }
        }

        return $items;
    }

    private function bookingsToday(User $user, array $managed): int
    {
        return $this->meetings($user, $managed)->whereIn('status', ['confirmed', 'pending'])->whereBetween('starts_at', [now()->startOfDay(), now()->endOfDay()])->count();
    }

    /** Meetings of the workspaces this person runs, and their own in all others. */
    private function meetings(User $user, array $managed): \Illuminate\Database\Query\Builder
    {
        return $this->db()->table('cal_bookings')->where(fn ($q) => $q->whereIn('workspace_id', $managed)->orWhere('host_id', $user->id));
    }

    // ---- Assistants -------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function assistants(array $workspaces): array
    {
        $items = [];
        $db = $this->db();
        foreach ($db->table('ai_assistants')->whereIn('workspace_id', $workspaces)->where('active', true)->where('suspended', true)->get(['name', 'workspace_id']) as $a) {
            $items[] = $this->item('bad', 'assistants', $a->name.' is stopped: your plan has too few assistants', 'See it', 'ai.assistants.index', ['workspace' => $a->workspace_id]);
        }
        if (! $this->tools->on('ai.chatbot')) {
            return $items;
        }
        $bots = $db->table('ai_deployments as d')->join('ai_assistants as a', 'a.id', '=', 'd.assistant_id')->whereIn('d.workspace_id', $workspaces)->get(['d.name', 'd.enabled', 'd.verified_at', 'd.assistant_id', 'd.workspace_id']);
        foreach ($bots->whereNull('verified_at') as $bot) {
            $items[] = $this->item('info', 'assistants', 'Chatbot '.$bot->name.' waits for its website check', 'Finish it', 'ai.deployments.index', [$bot->assistant_id]);
        }
        $live = $bots->where('enabled', true)->pluck('workspace_id')->unique()->values()->all();
        foreach ($db->table('ai_accounts')->whereIn('workspace_id', $live)->get(['workspace_id', 'balance', 'reserved']) as $account) {
            $left = (int) $account->balance - (int) $account->reserved;
            if ($left < self::LOW_CREDITS * 1_000_000) {
                $items[] = $this->item($left <= 0 ? 'bad' : 'warn', $this->tools->on('credits') ? 'credits' : 'assistants',
                    $left <= 0 ? 'AI credits are used up, so chatbots do not answer' : 'Only '.AiCredits::display($left).' AI credits left for your chatbots',
                    ...($this->tools->on('credits') ? ['Add credits', 'ai.usage'] : ['See it', 'ai.assistants.index']), params: ['workspace' => $account->workspace_id]);
            }
        }

        return $items;
    }

    // ---- Plan and platform ------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function billing(Collection $workspaces): array
    {
        $items = [];
        $rows = $this->db()->table('billing_subscriptions')->whereIn('workspace_id', $workspaces->pluck('id'))->whereIn('status', ['active', 'past_due'])->where('price_minor', '>', 0)
            ->get(['workspace_id', 'period_ends_at', 'auto_renew', 'renewal_failed_at']);
        foreach ($rows as $s) {
            $name = $workspaces->firstWhere('id', $s->workspace_id)->name;
            $ends = Carbon::parse($s->period_ends_at);
            if ($s->renewal_failed_at !== null) {
                $items[] = $this->item('bad', 'billing', 'The plan of '.$name.' could not be renewed', 'Look at it', 'billing.index', ['workspace' => $s->workspace_id], null, 'Your wallet needs more money. It ends on '.$ends->format('j M').'.');
            } elseif (! $s->auto_renew && $ends->isFuture() && $ends->lt(now()->addDays(7))) {
                $items[] = $this->item('warn', 'billing', 'The plan of '.$name.' ends on '.$ends->format('j M'), 'Renew', 'billing.index', ['workspace' => $s->workspace_id]);
            }
        }

        return $items;
    }

    /** For the platform owner. @return list<array<string, mixed>> */
    private function platform(): array
    {
        $items = [];
        $asked = $this->db()->table('wallet_withdrawals')->where('status', 'requested')->count();
        if ($asked > 0) {
            $items[] = $this->item('warn', 'payouts', $asked.' '.Str::plural('withdrawal', $asked).' to review', 'Review', 'platform.wallet.index');
        }
        $broken = $this->db()->table('ai_credentials')->where('enabled', true)->whereNotIn('health', ['healthy', 'untested'])->pluck('label');
        foreach ($broken as $label) {
            $items[] = $this->item('bad', 'providers', 'AI provider '.$label.' refuses requests', 'Look at it', 'platform.ai.index');
        }

        return $items;
    }

    // ---- Parts ------------------------------------------------------------------------------------

    /** @return Collection<int, object> workspaces this person belongs to: id, name, owns, manages */
    private function workspaces(User $user): Collection
    {
        $roles = $this->db()->table('workspace_memberships')->where('user_id', $user->id)->pluck('role', 'workspace_id');

        return $this->db()->table('workspaces')->whereNull('merged_into')->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('id', $roles->keys()))->orderBy('name')->get(['id', 'name', 'owner_id'])
            ->each(function (object $w) use ($user, $roles): void {
                $w->owns = (int) $w->owner_id === (int) $user->id;
                $w->manages = $w->owns || ($roles[$w->id] ?? null) === 'admin';
            });
    }

    /** @return array<string, mixed> */
    private function item(string $level, string $screen, string $text, string $fix, string $route, array $params = [], ?string $site = null, ?string $detail = null): array
    {
        return compact('level', 'screen', 'text', 'fix', 'route', 'params', 'site', 'detail');
    }

    /** One tool that cannot be read must not take the page down with it. */
    private function ask(Closure $read, mixed $otherwise): mixed
    {
        try {
            return $read();
        } catch (Throwable $failure) {
            Log::debug('Attention: one tool could not be read', ['exception_type' => $failure::class]);

            return $otherwise;
        }
    }

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}
