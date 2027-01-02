<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\Tenant;
use App\Models\User;
use App\Services\HotelBookingService;
use App\Services\ToolSwitches;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The screens of the tool: what the left menu, "Find anything", the alerts and the line at the foot of a screen are
 * made from. One list, so a screen is called the same everywhere.
 *
 * To add a screen: list it here. Its tool (ToolCatalog) keeps it out of the menu while it is switched off.
 *
 * Keys of an entry:
 *  area    the group of the menu it stands in (AREAS)
 *  label   its name; the label of its tool when left out
 *  route   where it opens; a screen of a site gets the site's id
 *  of      a screen of one site: 'store', 'website', 'hotel' or 'site' (all three)
 *  on      route names that belong to it, so the menu shows where you are
 *  nav     the 'nav' value of layouts.admin, when it is not the key
 *  can     the gate a person needs
 *  owner   only for the owner of the site
 *  rule    what this screen keeps right by itself. Write only what the code really does.
 *  words   other words people look for in "Find anything"
 *  jobs    what people do there, for "Find anything": words => route name, with "#part" to open a job of that page
 */
final class Screens
{
    public const AREAS = ['home' => 'Home', 'sell' => 'Sell', 'sites' => 'Sites', 'talk' => 'Talk', 'account' => 'Account', 'owner' => 'Platform'];

    /** @var array<string, array<string, mixed>> in the order of the menu */
    private const SCREENS = [
        'home' => ['area' => 'home', 'label' => 'Home', 'icon' => 'home', 'route' => 'dashboard', 'on' => ['dashboard', 'start', 'start.*'],
            'rule' => 'Nothing urgent can hide inside a tool: it is listed here until it is solved', 'words' => 'dashboard overview start alerts',
            'jobs' => ['Make something new' => 'start']],

        'inventory' => ['area' => 'sell', 'icon' => 'products', 'route' => 'inventory.stock', 'tool' => 'inventory', 'on' => ['inventory.*'],
            'rule' => 'Every change of stock is kept with its reason and who made it', 'words' => 'stock sku count warehouse',
            'jobs' => ['Add a product to inventory' => 'inventory.stock#new-item', 'Make a bundle or pack' => 'inventory.bundles.create', 'Order from a supplier' => 'inventory.purchases.create', 'Book in what arrived' => 'inventory.purchases.index',
                'See your warehouses and what is there' => 'inventory.places.index', 'Move stock to another warehouse' => 'inventory.places.index#move', 'See what to order again' => 'inventory.reorder', 'See what sells where' => 'inventory.analytics', 'Change prices everywhere' => 'inventory.prices', 'Charge more at a marketplace' => 'inventory.prices', 'Set how long new stock takes to arrive' => 'inventory.reorder#times',
                'See every change of stock' => 'inventory.history', 'See orders from all channels' => 'inventory.orders']],
        'marketplaces' => ['area' => 'sell', 'label' => 'Marketplaces', 'icon' => 'globe', 'route' => 'inventory.channels.index', 'tool' => 'inventory', 'on' => ['inventory.channels.*'], 'nav' => 'inventory-channels',
            'rule' => 'Nothing is sent to a marketplace before you have checked the numbers and pressed start', 'words' => 'amazon flipkart shopify woocommerce ebay etsy walmart meesho myntra channels',
            'jobs' => ['Connect a marketplace' => 'inventory.channels.index#connect']],
        'orders' => ['area' => 'sell', 'icon' => 'orders', 'route' => 'admin.orders.index', 'tool' => 'orders', 'of' => 'store', 'on' => ['admin.orders.*'],
            'rule' => 'An order that waits for an online payment can’t be shipped before it is paid', 'words' => 'sales ship parcel tracking'],
        'customers' => ['area' => 'sell', 'icon' => 'user', 'route' => 'sites.customers', 'tool' => 'customers', 'of' => 'store', 'on' => ['sites.customers', 'sites.customers.*'],
            'words' => 'shoppers buyers people contacts'],
        'carts' => ['area' => 'sell', 'label' => 'Left carts', 'icon' => 'bag', 'route' => 'sites.carts', 'tool' => 'customers.carts', 'of' => 'store', 'on' => ['sites.carts', 'sites.carts.*'],
            'rule' => 'Only shoppers who want emails get a reminder, once for each cart', 'words' => 'abandoned cart reminder email recover'],
        'products' => ['area' => 'sell', 'icon' => 'bag', 'route' => 'sites.products', 'tool' => 'products', 'of' => 'store', 'on' => ['sites.products', 'sites.products.*'],
            'rule' => 'A sale price has to be lower than the price before it, and no two products share a web address', 'words' => 'price variants photos catalogue', 'jobs' => ['Add a product' => 'sites.products.create', 'Import products from a file' => 'sites.products.import']],
        'categories' => ['area' => 'sell', 'icon' => 'categories', 'route' => 'sites.categories', 'tool' => 'categories', 'of' => 'store', 'on' => ['sites.categories', 'sites.categories.*'], 'jobs' => ['Add a category' => 'sites.categories.create']],
        'collections' => ['area' => 'sell', 'icon' => 'collections', 'route' => 'sites.collections', 'tool' => 'collections', 'of' => 'store', 'on' => ['sites.collections', 'sites.collections.*'], 'jobs' => ['Add a collection' => 'sites.collections.create']],
        'payments' => ['area' => 'sell', 'icon' => 'payments', 'route' => 'admin.payment-settings', 'tool' => 'payments', 'of' => 'store', 'on' => ['admin.payment-settings', 'admin.payment-settings.*'],
            'rule' => 'Secret keys are stored encrypted and never shown again', 'words' => 'razorpay stripe phonepe paytm cash on delivery cod gateway refund'],
        'coupons' => ['area' => 'sell', 'icon' => 'plans', 'route' => 'admin.coupons.index', 'tool' => 'coupons', 'of' => 'store', 'on' => ['admin.coupons.*'],
            'rule' => 'A code can’t be used more often than you allow', 'words' => 'discount code voucher offer sale free delivery', 'jobs' => ['Add a code' => 'admin.coupons.index#new-coupon']],
        'shipping' => ['area' => 'sell', 'icon' => 'shipping', 'route' => 'admin.shipping-settings', 'tool' => 'shipping', 'of' => 'store', 'on' => ['admin.shipping-settings', 'admin.shipping-settings.*'],
            'words' => 'delivery rates pincode courier'],
        'parcels' => ['area' => 'sell', 'icon' => 'shipping', 'route' => 'admin.parcels.index', 'tool' => 'parcels', 'of' => 'store', 'on' => ['admin.parcels.*'],
            'rule' => 'An order can’t be booked twice, and the fee comes back when a parcel is not booked', 'words' => 'courier awb tracking shipment delhivery shiprocket label bulk ship', 'jobs' => ['Send several orders' => 'admin.parcels.bulk']],
        'own-couriers' => ['area' => 'sell', 'label' => 'Courier accounts', 'icon' => 'shipping', 'route' => 'admin.couriers.index', 'tool' => 'parcels', 'of' => 'store', 'on' => ['admin.couriers.*'],
            'rule' => 'Keys are tried before they are saved, stored encrypted and never shown again', 'words' => 'delhivery shiprocket nimbuspost ithink shadowfax ekart blue dart dtdc api key'],

        'sites' => ['area' => 'sites', 'label' => 'Your sites', 'icon' => 'sites', 'route' => 'sites.index', 'on' => ['sites.index', 'makecommerce', 'makewebsite', 'sites.provisioning'], 'words' => 'stores websites',
            'jobs' => ['Start a store' => 'makecommerce', 'Start a website' => 'makewebsite'], 'jobs_can' => 'provision-tenant'],
        'design' => ['area' => 'sites', 'icon' => 'design', 'route' => 'sites.design', 'tool' => 'design', 'of' => 'site', 'on' => ['sites.design', 'sites.editor', 'sites.editor.*'],
            'rule' => 'Visitors see a change only after you publish it', 'words' => 'editor pages theme template publish colours'],
        'posts' => ['area' => 'sites', 'icon' => 'templates', 'route' => 'sites.posts', 'tool' => 'posts', 'of' => 'site', 'on' => ['sites.posts', 'sites.posts.*'],
            'rule' => 'A post with a later day shows itself on that day', 'words' => 'news article write journal', 'jobs' => ['Write a post' => 'sites.posts.create']],
        'visits' => ['area' => 'sites', 'icon' => 'eye', 'route' => 'sites.visits', 'tool' => 'visits', 'of' => 'site', 'on' => ['sites.visits'],
            'rule' => 'Nothing about a single visitor is stored', 'words' => 'analytics traffic statistics views'],
        'live' => ['area' => 'sites', 'icon' => 'globe', 'route' => 'sites.live', 'tool' => 'live', 'of' => 'site', 'on' => ['sites.live', 'sites.live.*'],
            'rule' => 'An address of your own works only after you proved it is yours', 'words' => 'domain dns www redirect schedule publish later moved'],
        'projects' => ['area' => 'sites', 'icon' => 'projects', 'route' => 'sites.projects', 'tool' => 'projects', 'of' => 'website', 'on' => ['sites.projects', 'sites.projects.*'], 'words' => 'portfolio work', 'jobs' => ['Add a project' => 'sites.projects.create']],
        'hotels' => ['area' => 'sites', 'icon' => 'calendar', 'route' => 'sites.hotels.index', 'tool' => 'hotels', 'of' => 'hotel', 'on' => ['sites.hotels.*'],
            'rule' => 'A room can’t be booked beyond the number you have on any night', 'words' => 'rooms stays guests check-in',
            'jobs' => ['Add a location' => 'sites.hotels.index#new-location', 'Add a room type' => 'sites.hotels.index#new-room']],
        'leads' => ['area' => 'sites', 'icon' => 'mail', 'route' => 'sites.leads', 'tool' => 'leads', 'of' => 'site', 'on' => ['sites.leads', 'sites.leads.*'], 'words' => 'messages contact form enquiries'],
        'email' => ['area' => 'sites', 'icon' => 'mail', 'route' => 'sites.email.edit', 'tool' => 'email', 'of' => 'site', 'on' => ['sites.email.*'], 'words' => 'smtp sender'],
        'connections' => ['area' => 'sites', 'icon' => 'chat', 'route' => 'sites.connections.edit', 'tool' => 'connections', 'of' => 'site', 'on' => ['sites.connections.*'], 'words' => 'booking button chatbot'],
        'business' => ['area' => 'sites', 'label' => 'Business details', 'icon' => 'user', 'route' => 'sites.business', 'of' => 'site', 'on' => ['sites.business', 'sites.business.*'],
            'rule' => 'An invoice keeps the number and the seller it was made with', 'words' => 'legal terms privacy refund policy gst gstin tax time zone address'],
        'team' => ['area' => 'sites', 'icon' => 'team', 'route' => 'sites.team', 'tool' => 'team', 'of' => 'site', 'on' => ['sites.team', 'sites.team.*', 'sites.invitations.*'],
            'rule' => 'The owner of a site can’t be removed', 'words' => 'people invite members roles access', 'jobs' => ['Invite someone' => 'sites.team#invite']],

        'ownership' => ['area' => 'sites', 'label' => 'Hand over or delete', 'icon' => 'switches', 'route' => 'sites.ownership', 'of' => 'site', 'on' => ['sites.ownership', 'sites.ownership.*'], 'owner' => true,
            'rule' => 'A deleted site can be brought back for 30 days', 'words' => 'transfer sell remove close owner'],
        'activity' => ['area' => 'sites', 'label' => 'Activity', 'icon' => 'clock', 'route' => 'sites.activity', 'of' => 'site', 'on' => ['sites.activity'],
            'rule' => 'Nobody can change or delete a line', 'words' => 'audit log history who changed'],

        'connect' => ['area' => 'talk', 'label' => 'Connect', 'icon' => 'globe', 'route' => 'connect.index', 'tool' => 'connections', 'on' => ['connect.*'],
            'rule' => 'A site or booking page shows one chatbot, so two never talk to the same visitor', 'words' => 'link join together chatbot site booking page combine'],
        'calendar' => ['area' => 'talk', 'icon' => 'calendar', 'route' => 'calendar.bookings.index', 'tool' => 'calendar', 'on' => ['calendar.*'], 'nav' => 'calendar*',
            'rule' => 'Taken times, closed days and past times can’t be booked', 'words' => 'meetings appointments booking pages meeting types',
            'jobs' => ['Add a booking' => 'calendar.bookings.create', 'Add a meeting type' => 'calendar.event-types.index#new-type', 'Add a booking page' => 'calendar.pages.index#new-page', 'See your contacts' => 'calendar.contacts.index',
                'Take payments for meetings' => 'calendar.payments', 'See bookings in numbers' => 'calendar.insights', 'API keys and webhooks' => 'calendar.developers']],
        'hours' => ['area' => 'talk', 'label' => 'Business hours', 'icon' => 'clock', 'route' => 'calendar.availability', 'tool' => 'calendar', 'on' => ['calendar.availability', 'calendar.availability.*', 'calendar.schedules.*', 'calendar.holidays.*'],
            'rule' => 'Timings can’t overlap or end before they start', 'words' => 'availability timings holidays day off opening',
            'jobs' => ['Add a day off' => 'calendar.availability#new-day-off', 'Add another set of hours' => 'calendar.availability#new-hours']],
        'assistants' => ['area' => 'talk', 'icon' => 'spark', 'route' => 'ai.assistants.index', 'tool' => 'ai', 'on' => ['ai.assistants.*', 'ai.knowledge.*', 'ai.playground.*', 'ai.deployments.*'], 'nav' => 'ai-assistants',
            'rule' => 'Visitors get only knowledge you have reviewed and published', 'words' => 'chatbot bot knowledge playground', 'jobs' => ['Add an assistant' => 'ai.assistants.index#new-assistant']],
        'inbox' => ['area' => 'talk', 'icon' => 'chat', 'route' => 'ai.inbox.index', 'tool' => 'inbox', 'on' => ['ai.inbox.*'], 'nav' => 'ai-inbox',
            'words' => 'chats replies visitors', 'jobs' => ['Chat alerts and teams' => 'ai.inbox.settings']],

        'wallet' => ['area' => 'account', 'icon' => 'payments', 'route' => 'wallet.index', 'tool' => 'wallet', 'on' => ['wallet.*'],
            'rule' => 'You can’t withdraw or spend more than your wallet has free', 'words' => 'money balance deposit withdraw',
            'jobs' => ['Add money' => 'wallet.index#add-money', 'Withdraw money' => 'wallet.index#withdraw']],
        'billing' => ['area' => 'account', 'icon' => 'plans', 'route' => 'billing.index', 'tool' => 'billing', 'on' => ['billing.*'],
            'rule' => 'A plan changes only when your wallet can pay for it, so there is never a half-paid plan', 'words' => 'plan subscription invoice renew upgrade'],
        'credits' => ['area' => 'account', 'icon' => 'spark', 'route' => 'ai.usage', 'tool' => 'credits', 'on' => ['ai.usage', 'ai.purchase'], 'nav' => 'ai-usage', 'words' => 'tokens usage buy', 'jobs' => ['Buy AI credits' => 'ai.usage#buy']],
        'mcp' => ['area' => 'account', 'icon' => 'globe', 'route' => 'mcp.index', 'tool' => 'mcp', 'on' => ['mcp.*'], 'words' => 'claude chatgpt keys connect'],
        'settings' => ['area' => 'account', 'label' => 'Account settings', 'icon' => 'user', 'route' => 'settings.edit', 'on' => ['settings.*'], 'words' => 'password name profile email two-step 2fa authenticator', 'jobs' => ['Set up two-step sign-in' => 'settings.edit#two-step', 'Change your password' => 'settings.edit#password-job']],

        'tools' => ['area' => 'owner', 'label' => 'Sidebar & tools', 'icon' => 'switches', 'route' => 'platform.tools', 'on' => ['platform.tools', 'platform.tools.*'], 'can' => 'manage-billing-catalog',
            'rule' => 'Switching a tool off deletes nothing', 'words' => 'switch on off features'],
        'plans' => ['area' => 'owner', 'icon' => 'plans', 'route' => 'platform.plans.index', 'on' => ['platform.plans.*'], 'can' => 'manage-billing-catalog', 'label' => 'Plans & add-ons', 'words' => 'price limits addons extras', 'jobs' => ['Add a plan' => 'platform.plans.create', 'Add an add-on' => 'platform.plans.addons.create', 'Set your costs and the free trial' => 'platform.plans.costs']],
        'platform-mail' => ['area' => 'owner', 'label' => 'Mail', 'icon' => 'mail', 'route' => 'platform.mail', 'on' => ['platform.mail', 'platform.mail.*'], 'can' => 'manage-billing-catalog',
            'rule' => 'Nobody gets the same reminder twice', 'words' => 'email smtp sender reminders drip trial renewal low wallet minimum balance'],
        'platform-google' => ['area' => 'owner', 'label' => 'Google', 'icon' => 'globe', 'route' => 'platform.google', 'on' => ['platform.google', 'platform.google.*'], 'can' => 'manage-billing-catalog',
            'rule' => 'Nobody can read the saved secret again', 'words' => 'google meet gmeet calendar login sign in signup oauth client keys'],
        'payouts' => ['area' => 'owner', 'label' => 'Wallet review', 'icon' => 'payments', 'route' => 'platform.wallet.index', 'on' => ['platform.wallet.*'], 'nav' => 'wallet', 'can' => 'manage-billing-catalog', 'words' => 'withdrawals payouts approve'],
        'gateways' => ['area' => 'owner', 'label' => 'Payment gateways', 'icon' => 'payments', 'route' => 'platform.gateways', 'on' => ['platform.gateways', 'platform.gateways.*'], 'can' => 'manage-billing-catalog',
            'rule' => 'Nobody can read saved keys again, and test money can’t reach a customer’s wallet on the live site', 'words' => 'razorpay phonepe paytm stripe keys approval company legal terms privacy refund gstin'],
        'people' => ['area' => 'owner', 'label' => 'Customers & sites', 'icon' => 'team', 'route' => 'platform.people', 'on' => ['platform.people', 'platform.people.*'], 'can' => 'manage-billing-catalog',
            'rule' => 'Taking a site offline deletes nothing', 'words' => 'users accounts suspend lock block offline'],
        'platform-activity' => ['area' => 'owner', 'label' => 'Activity', 'icon' => 'clock', 'route' => 'platform.activity', 'on' => ['platform.activity'], 'can' => 'manage-billing-catalog',
            'rule' => 'Nobody can change or delete a line', 'words' => 'audit log history who changed signed in'],
        'templates' => ['area' => 'owner', 'label' => 'Templates', 'icon' => 'templates', 'route' => 'platform.templates.index', 'on' => ['platform.templates.*', 'platform.template-categories.*'], 'can' => 'manage-templates', 'words' => 'gallery looks', 'jobs' => ['Add a template' => 'platform.templates.create']],
        'website' => ['area' => 'owner', 'label' => 'Website', 'icon' => 'globe', 'route' => 'platform.website', 'on' => ['platform.website', 'platform.website.*'], 'can' => 'manage-templates', 'words' => 'sales landing pages home seo marketing drafts approve'],
        'providers' => ['area' => 'owner', 'label' => 'AI providers & credits', 'icon' => 'spark', 'route' => 'platform.ai.index', 'on' => ['platform.ai.*', 'platform.editor-ai.*'], 'nav' => 'editor-ai', 'can' => 'super', 'words' => 'models keys openai'],
        'market-apps' => ['area' => 'owner', 'label' => 'Marketplace access', 'icon' => 'globe', 'route' => 'platform.marketplaces', 'on' => ['platform.marketplaces', 'platform.marketplaces.*'], 'can' => 'super',
            'rule' => 'Switching a marketplace off deletes nothing, and nobody can read saved keys again', 'words' => 'amazon flipkart shopify ebay etsy walmart switch on off keys approval developer app'],
        'platform-parcels' => ['area' => 'owner', 'label' => 'Parcels', 'icon' => 'shipping', 'route' => 'platform.parcels', 'on' => ['platform.parcels', 'platform.parcels.*'], 'can' => 'manage-billing-catalog',
            'rule' => 'A fee is taken once for each parcel, and never more than the wallet and its limit allow', 'words' => 'bharatship cod remittance courier shipments fee per order users couriers switch analytics logs',
            'jobs' => ['Set the fee for each order' => 'platform.parcels.fees', 'Choose which couriers sellers can use' => 'platform.parcels.couriers', 'Set up BharatShip and its prices' => 'platform.parcels.bharatship', 'Pass on collected cash' => 'platform.parcels.cash', 'Set a fee or limit for one person' => 'platform.parcels.people']],
        'couriers' => ['area' => 'owner', 'label' => 'Platform shipping', 'icon' => 'shipping', 'route' => 'platform.shipping', 'on' => ['platform.shipping', 'platform.shipping.*'], 'nav' => 'shipping', 'can' => 'manage-templates', 'words' => 'courier rates'],
    ];

    public function __construct(private readonly ToolSwitches $tools) {}

    public static function label(string $key): string
    {
        $screen = self::SCREENS[$key];

        return $screen['label'] ?? ToolCatalog::find($screen['tool'])['label'];
    }

    public static function rule(?string $key): ?string
    {
        return $key === null ? null : self::SCREENS[$key]['rule'] ?? null;
    }

    public static function icon(string $key): string
    {
        return self::SCREENS[$key]['icon'];
    }

    /** The route a screen opens with. */
    public static function route(string $key): string
    {
        return self::SCREENS[$key]['route'];
    }

    /** The screen a route belongs to; with only a 'nav' value (a page shown without its route) the one that has it. */
    public static function current(?string $route, ?string $nav = null, bool $console = false): ?string
    {
        $found = null;
        $longest = 0;
        foreach (self::SCREENS as $key => $screen) {
            foreach ($route === null ? [] : $screen['on'] as $pattern) {
                if (Str::is($pattern, $route) && strlen($pattern) > $longest) {
                    [$found, $longest] = [$key, strlen($pattern)];
                }
            }
        }
        if ($found !== null || $nav === null) {
            return $found;
        }
        foreach (self::SCREENS as $key => $screen) {
            if (Str::is($screen['nav'] ?? $key, $nav) && ($screen['area'] === 'owner') === $console) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The menu of one person: areas with the screens that are on, in order. $site is the site whose own screens are shown.
     *
     * @return array<string, array{label: string, items: list<array{key: string, label: string, icon: string, url: string, words: string, site: ?string}>}>
     */
    public function menu(?User $user, ?Tenant $site): array
    {
        $menu = [];
        foreach (self::SCREENS as $key => $screen) {
            if (! $this->shows($screen, $user, $site)) {
                continue;
            }
            $menu[$screen['area']] ??= ['label' => self::AREAS[$screen['area']], 'items' => []];
            $menu[$screen['area']]['items'][] = [
                'key' => $key, 'label' => self::label($key), 'icon' => $screen['icon'], 'words' => $screen['words'] ?? '',
                'url' => route($screen['route'], isset($screen['of']) ? $site?->getKey() : []),
                'site' => isset($screen['of']) ? $site?->store_name : null,
            ];
        }

        return $menu;
    }

    /**
     * What "Find anything" knows before it asks the server: the screens of this menu and the jobs done on them.
     *
     * @param  array<string, array{label: string, items: list<array<string, mixed>>}>  $menu
     * @return list<array{t: string, a: string, u: string, w: string}> title, where it is, address, other words
     */
    public function jobs(array $menu, ?Tenant $site): array
    {
        $found = [];
        foreach ($menu as $area) {
            foreach ($area['items'] as $item) {
                $screen = self::SCREENS[$item['key']];
                $found[] = ['t' => $item['label'], 'a' => $item['site'] ?? $area['label'], 'u' => $item['url'], 'w' => $item['words']];
                foreach (isset($screen['jobs_can']) && ! auth()->user()?->can($screen['jobs_can']) ? [] : $screen['jobs'] ?? [] as $title => $target) {
                    [$route, $part] = explode('#', $target) + [1 => null];
                    if ($this->tools->blocking($route) === null && Route::has($route)) {
                        $found[] = ['t' => $title, 'a' => $item['label'], 'u' => route($route, isset($screen['of']) ? $site?->getKey() : []).($part === null ? '' : '#'.$part), 'w' => ''];
                    }
                }
            }
        }

        return $found;
    }

    private function shows(array $screen, ?User $user, ?Tenant $site): bool
    {
        // A screen this version does not have is not in the switches either.
        if (! Route::has($screen['route']) || isset($screen['tool']) && ! $this->tools->on($screen['tool'])) {
            return false;
        }
        if (isset($screen['can']) && ! ($screen['can'] === 'super' ? $user?->isSuperAdmin() : $user?->can($screen['can']))) {
            return false;
        }

        if (($screen['owner'] ?? false) && (int) $site?->owner_id !== (int) $user?->getKey()) {
            return false;
        }

        return ! isset($screen['of']) || self::fits($screen['of'], $site);
    }

    private static function fits(string $kind, ?Tenant $site): bool
    {
        if ($site === null || $site->status !== 'active') {
            return false;
        }
        $is = $site->site_type === 'ecommerce' ? 'store' : (HotelBookingService::isHotelSite($site) ? 'hotel' : 'website');

        return $kind === 'site' || $kind === $is;
    }
}
