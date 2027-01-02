<?php

declare(strict_types=1);

namespace App\Platform;

/**
 * Everything the platform owner can switch on or off under Platform → Sidebar & tools: each item of the account
 * and site menus, and the options that belong to it. This is the whole tool for everybody; what one customer may
 * use is decided by their plan (App\Billing\FeatureCatalog).
 *
 * To add a tool: list it here, hide its links with @tool('key') and its routes are blocked by themselves.
 *
 * Keys of an entry:
 *  group     which menu it is in (GROUPS); options have the group of their parent
 *  parent    the tool this option belongs to; an option is off while its parent is off
 *  label     what the screen and the message call it
 *  about     what the owner should know before switching it off
 *  routes    route names that stop answering (patterns); except: names that keep answering
 *  visitors  the message for people without an account, on the routes in public
 *  needs     works only while at least one of these tools is on
 *  features  plan features not shown to customers while the tool is off
 *  starts_off  off until the platform owner switches it on
 *  at        the page (route) that has this switch instead of Sidebar & tools
 */
final class ToolCatalog
{
    public const GROUPS = [
        'account' => ['label' => 'Account menu', 'about' => 'What every customer sees after signing in.'],
        'store' => ['label' => 'Online stores', 'about' => 'The menu of a store.'],
        'website' => ['label' => 'Websites and hotels', 'about' => 'The menu of a business website or a hotel website.'],
        'site' => ['label' => 'Every site', 'about' => 'In the menu of stores, websites and hotels.'],
    ];

    /** Never switched off: without these nobody could sign in, find their sites or change their password. */
    public const ALWAYS_ON = [
        'account' => ['Your sites', 'Account settings'],
        'site' => ['Your sites', 'Business details', 'Activity', 'Hand over or delete', 'Account settings'],
    ];

    /** @var array<string, array<string, mixed>> in the order of the menus */
    private const TOOLS = [
        // ---- Account menu -------------------------------------------------------------------
        'inventory' => [
            'group' => 'account', 'icon' => 'products', 'label' => 'Inventory', 'starts_off' => true,
            'about' => 'One stock for a customer\'s own stores and marketplaces. While off, nothing is sent and no orders are read. Stores and marketplaces keep the stock they show, and what was sold meanwhile is counted when it is on again.',
            'routes' => ['inventory.*'], 'features' => ['inventory.marketplaces', 'inventory.orders'],
        ],
        'inventory.analytics' => [
            'parent' => 'inventory', 'label' => 'Analytics and reorder', 'routes' => ['inventory.analytics', 'inventory.analytics.*', 'inventory.reorder', 'inventory.reorder.*', 'inventory.items.cost'],
            'about' => 'What sells where, what it earns, and when to order again. While off, the numbers are still kept, so nothing is missing later.',
        ],
        'inventory.purchases' => [
            'parent' => 'inventory', 'label' => 'Purchase orders', 'routes' => ['inventory.purchases.*', 'inventory.suppliers.*'], 'features' => ['inventory.purchases'],
            'about' => 'Orders at suppliers, and booking in what arrives. While off, open orders stay as they are and are not counted as on their way.',
        ],
        'inventory.bundles' => [
            'parent' => 'inventory', 'label' => 'Bundles and packs', 'routes' => ['inventory.bundles.*'],
            'about' => 'Products made of other products. While off, nobody can make or change one. Those that exist go on selling and take their parts off the stock.',
        ],
        'inventory.places' => [
            'parent' => 'inventory', 'label' => 'Several warehouses', 'routes' => ['inventory.places.*', 'inventory.items.carry', 'inventory.channels.place'], 'features' => ['inventory.places'],
            'about' => 'Stock at more than one place. While off, the screens show one number for all places, and the pieces stay counted where they are.',
        ],
        'inventory.prices' => [
            'parent' => 'inventory', 'label' => 'Prices', 'routes' => ['inventory.prices', 'inventory.prices.*'],
            'about' => 'One price for each product, and a rule for each store and marketplace. While off, no price is sent: they keep the prices they show, and the rules stay for later.',
        ],
        'inventory.alerts' => [
            'parent' => 'inventory', 'label' => 'Low-stock emails', 'routes' => ['inventory.low-mail'],
            'about' => 'An email in the morning when products run low, for those who asked for it. While off, none is sent. The warnings inside the tool stay.',
        ],
        // The marketplaces are off for customers only: the platform owner can still try them (ChannelSync::allowed).
        'inventory.amazon' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'starts_off' => true, 'label' => 'Amazon', 'about' => 'Amazon lets sellers connect only to apps it has approved, and forbids tools to ask them for their own keys.'],
        'inventory.flipkart' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'starts_off' => true, 'label' => 'Flipkart', 'about' => 'Flipkart forbids sellers to give their own keys to a tool, and closes accounts for it. Only verified partners may connect them.'],
        'inventory.shopify' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Shopify', 'about' => 'Each seller makes keys in their own Shopify and enters them here.'],
        'inventory.woocommerce' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'WooCommerce', 'about' => 'Each seller makes a key in their own shop and enters it here.'],
        'inventory.meesho' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Meesho', 'about' => 'By stock file and order file.'],
        'inventory.myntra' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Myntra', 'about' => 'By stock file and order file.'],
        'inventory.ajio' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'AJIO', 'about' => 'By stock file and order file.'],
        'inventory.nykaa' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Nykaa', 'about' => 'By stock file and order file.'],
        'inventory.snapdeal' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Snapdeal', 'about' => 'By stock file and order file.'],
        'inventory.jiomart' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'JioMart', 'about' => 'By stock file and order file.'],
        'inventory.tatacliq' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Tata CLiQ', 'about' => 'By stock file and order file.'],
        'inventory.ebay' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'eBay', 'about' => 'By stock file and order file.'],
        'inventory.etsy' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Etsy', 'about' => 'By stock file and order file.'],
        'inventory.walmart' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Walmart', 'about' => 'By stock file and order file.'],
        'inventory.other' => ['parent' => 'inventory', 'at' => 'platform.marketplaces', 'label' => 'Any other marketplace', 'about' => 'Any place we have no name for. By stock file and order file.'],
        'calendar' => [
            'group' => 'account', 'icon' => 'calendar', 'label' => 'Calendar & bookings',
            'about' => 'Booking pages, meeting types, hours and bookings. While off, nobody can make a new booking. Guests can still open, move or cancel a booking they already made, and get its reminders.',
            'routes' => ['calendar.*', 'api.calendar.*', 'book.*', 'sites.connections.update'],
            'except' => ['calendar.payments.webhook', 'calendar.feed'],
            'public' => ['book.*'], 'visitors' => 'Online booking is not available right now. Please contact the business directly.',
            'features' => ['calendar.event_types'],
        ],
        'calendar.video' => [
            'parent' => 'calendar', 'label' => 'Video meetings', 'features' => ['calendar.video'],
            'about' => 'Meetings in the built-in video room. Rooms of bookings already made keep working.',
        ],
        'calendar.meet' => [
            'parent' => 'calendar', 'label' => 'Google Meet',
            'about' => 'A Google Meet link for every booking, made in the Google account of the host. Needs your keys under Google. Meeting types that use it already keep working.',
        ],
        'calendar.payments' => [
            'parent' => 'calendar', 'label' => 'Paid bookings', 'features' => ['calendar.payments'],
            'about' => 'Charging for meetings. While off, meeting types with a price take no new bookings. Refunds still go out.',
            'routes' => ['calendar.payments', 'calendar.payments.*'], 'except' => ['calendar.payments.webhook', 'calendar.payments.retry-refund'],
        ],
        'calendar.sync' => [
            'parent' => 'calendar', 'label' => 'Google and Outlook sync', 'features' => ['calendar.sync'],
            'about' => 'Connecting an outside calendar. Calendars already connected can still be disconnected.',
            // Connecting is not here: Google Meet needs it too, and the controller asks which of the two is on.
            'routes' => ['calendar.connections.*'], 'except' => ['calendar.connections.destroy'],
        ],
        'calendar.contacts' => [
            'parent' => 'calendar', 'label' => 'Contacts', 'routes' => ['calendar.contacts.*'],
            'about' => 'The list of people who booked, with notes and export.',
        ],
        'calendar.insights' => [
            'parent' => 'calendar', 'label' => 'Insights', 'routes' => ['calendar.insights'],
            'about' => 'Booking numbers and charts.',
        ],
        'calendar.api' => [
            'parent' => 'calendar', 'label' => 'API and webhooks', 'features' => ['calendar.api'],
            'about' => 'API keys and webhooks. While off, keys stop answering and no webhooks are sent.',
            'routes' => ['calendar.developers', 'calendar.developers.*', 'api.calendar.*'],
        ],
        'ai' => [
            'group' => 'account', 'icon' => 'design', 'label' => 'AI assistants',
            'about' => 'Creating assistants and everything below. While off, website chatbots disappear from sites.',
            'routes' => ['ai.assistants.*', 'ai.knowledge.*', 'ai.playground.*', 'ai.deployments.*'],
            'features' => ['ai.assistants', 'ai.models.advanced'],
        ],
        'ai.knowledge' => [
            'parent' => 'ai', 'label' => 'Knowledge', 'routes' => ['ai.knowledge.*'], 'features' => ['ai.knowledge_bytes', 'ai.sources'],
            'about' => 'Adding and publishing what an assistant knows. Assistants keep using what is already published.',
        ],
        'ai.playground' => [
            'parent' => 'ai', 'label' => 'Playground', 'routes' => ['ai.playground.*'],
            'about' => 'Trying an assistant before putting it on a website.',
        ],
        'ai.chatbot' => [
            'parent' => 'ai', 'label' => 'Website chatbot', 'routes' => ['ai.deployments.*'], 'features' => ['ai.deployments', 'ai.storefront_chatbot'],
            'about' => 'Putting an assistant on a website. While off, the chat button disappears for visitors within a minute.',
        ],
        'inbox' => [
            'group' => 'account', 'icon' => 'chat', 'label' => 'Chat inbox', 'routes' => ['ai.inbox.*'],
            'about' => 'Where teams answer website chats. While off, chatbots do not offer a person, and chatbots without AI replies stop.',
        ],
        'domains' => [
            'group' => 'account', 'icon' => 'globe', 'label' => 'Domains', 'routes' => ['domains.*'], 'features' => ['domains.custom'],
            'about' => 'Connecting a domain once and using it for sites, stores and booking pages. Domains that are connected keep working while off.',
        ],
        'credits' => [
            'group' => 'account', 'icon' => 'design', 'label' => 'AI credits & usage', 'routes' => ['ai.usage', 'ai.balance', 'ai.purchase'],
            'about' => 'The credit balance in the top bar, usage history and buying credits. AI keeps running on the credits a customer has.',
            'features' => ['ai.monthly_credits'],
        ],
        'billing' => [
            'group' => 'account', 'icon' => 'plans', 'label' => 'Billing & plan', 'routes' => ['billing.*'],
            'about' => 'Seeing and changing the plan, and invoices. Current plans stay as they are and still renew.',
        ],
        'wallet' => [
            'group' => 'account', 'icon' => 'payments', 'label' => 'Wallet', 'routes' => ['wallet.*'],
            'about' => 'The wallet balance and its history. Money already in a wallet stays there and still pays for renewals.',
        ],
        'wallet.deposit' => [
            'parent' => 'wallet', 'label' => 'Adding money', 'routes' => ['wallet.deposit'],
            'about' => 'Payments already started are still added to the wallet.',
        ],
        'wallet.withdraw' => [
            'parent' => 'wallet', 'label' => 'Withdrawals', 'routes' => ['wallet.withdraw'],
            'about' => 'New withdrawal requests. Requests already made stay in Wallet review.',
        ],
        'mcp' => [
            'group' => 'account', 'icon' => 'globe', 'label' => 'Connect AI', 'routes' => ['mcp.*', 'api.mcp', 'api.mcp.*'], 'starts_off' => true, 'features' => ['mcp.connect'],
            'about' => 'Customers connect their own AI app, such as Claude, to build their own sites and templates. Orders, inventory and wallet can only be read. Connected apps and keys stop answering while this is off and work again afterwards.',
        ],
        'new' => [
            'group' => 'account', 'icon' => 'plus', 'label' => 'New site', 'about' => 'Starting another store or website. Sites that exist are not affected.',
            'routes' => ['makecommerce', 'makewebsite', 'buildecommerce', 'buildwebsite'], 'needs' => ['new.store', 'new.website'],
        ],
        'new.store' => [
            'parent' => 'new', 'label' => 'New online store', 'routes' => ['makecommerce', 'buildecommerce'], 'about' => '',
        ],
        'new.website' => [
            'parent' => 'new', 'label' => 'New website', 'routes' => ['makewebsite', 'buildwebsite'], 'about' => '',
        ],

        // ---- Online stores ------------------------------------------------------------------
        'orders' => [
            'group' => 'store', 'icon' => 'orders', 'label' => 'Orders', 'routes' => ['admin.orders.*'],
            'about' => 'The order list of a store. While off, stores also stop taking new orders. Shoppers can still see and pay for orders they placed.',
        ],
        'orders.checkout' => [
            'parent' => 'orders', 'label' => 'Cart and checkout', 'routes' => ['storefront.cart', 'storefront.cart.*', 'storefront.checkout', 'storefront.checkout.*'],
            'about' => 'While off, stores show their products and prices without a cart.',
            'public' => ['storefront.*'], 'visitors' => 'This store is not taking orders online right now. Please contact the store directly.',
        ],
        'customers' => [
            'group' => 'store', 'icon' => 'user', 'label' => 'Customers', 'routes' => ['sites.customers', 'sites.customers.*'],
            'about' => 'The people with an account in a store, and what they bought. While off, shoppers keep their accounts.',
        ],
        'customers.carts' => [
            'parent' => 'customers', 'label' => 'Left carts', 'routes' => ['sites.carts', 'sites.carts.*'],
            'about' => 'Carts that were left without an order, and the one reminder by email. While off, no reminders are sent.',
        ],
        'products' => [
            'group' => 'store', 'icon' => 'products', 'label' => 'Products', 'routes' => ['sites.products', 'sites.products.*'],
            'about' => 'Adding and changing products. Products already published stay in the store.',
        ],
        'categories' => [
            'group' => 'store', 'icon' => 'categories', 'label' => 'Categories', 'routes' => ['sites.categories', 'sites.categories.*'],
            'about' => 'Adding and changing categories. Existing ones stay in the store.',
        ],
        'collections' => [
            'group' => 'store', 'icon' => 'collections', 'label' => 'Collections', 'routes' => ['sites.collections', 'sites.collections.*'],
            'about' => 'Adding and changing collections. Existing ones stay in the store.',
        ],
        'payments' => [
            'group' => 'store', 'icon' => 'payments', 'label' => 'Payments', 'routes' => ['admin.payment-settings', 'admin.payment-settings.*'],
            'about' => 'The payment settings of a store. Checkout keeps the payment methods already set up.',
        ],
        'shipping' => [
            'group' => 'store', 'icon' => 'shipping', 'label' => 'Shipping', 'routes' => ['admin.shipping-settings', 'admin.shipping-settings.*'],
            'about' => 'The shipping settings of a store. Checkout keeps the rates already set up.',
        ],
        'parcels' => [
            'group' => 'store', 'icon' => 'shipping', 'label' => 'Parcels', 'routes' => ['admin.parcels.*', 'admin.couriers.*'],
            'about' => 'Sending orders with the seller\'s own courier accounts. While off, parcels already on their way are still followed, and orders still change by themselves.',
        ],
        'parcels.bulk' => ['parent' => 'parcels', 'label' => 'Send several orders at once', 'routes' => ['admin.parcels.bulk', 'admin.parcels.bulk.*'], 'about' => 'Up to 100 orders go to the courier one after the other.'],
        'parcels.quotes' => ['parent' => 'parcels', 'label' => 'Compare prices before sending', 'routes' => ['admin.parcels.quote'], 'about' => 'Asks the courier what it costs and whether it delivers there.'],
        'parcels.labels' => ['parent' => 'parcels', 'label' => 'Print labels', 'routes' => ['admin.parcels.label'], 'about' => 'The label of the courier, or one made here when it has none.'],
        'parcels.cancel' => ['parent' => 'parcels', 'label' => 'Cancel a parcel', 'routes' => ['admin.parcels.cancel'], 'about' => 'Before it is picked up. The fee goes back to the wallet.'],
        'parcels.refresh' => ['parent' => 'parcels', 'label' => 'Refresh buttons', 'routes' => ['admin.parcels.refresh', 'admin.parcels.refresh-all'], 'about' => 'Asking the courier for news at once. News also comes by itself every few hours.'],
        // Each courier, for everybody. What is off takes nothing new; parcels on their way are still followed.
        'parcels.studio' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'starts_off' => true, 'label' => 'BharatShip', 'about' => 'Your own account, for every store. Sellers see it as Studio Courier and pay you from their wallet.'],
        'parcels.studio-cod' => ['parent' => 'parcels', 'starts_off' => true, 'label' => 'Cash on delivery with BharatShip', 'about' => 'The courier pays the collected cash to you, and you pass it on. Ask your accountant before you switch it on.'],
        'parcels.delhivery' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'label' => 'Delhivery', 'about' => 'With the seller\'s own Delhivery One account.'],
        'parcels.shiprocket' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'label' => 'Shiprocket', 'about' => 'With the seller\'s own account. Prices of many couriers.'],
        'parcels.nimbuspost' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'label' => 'NimbusPost', 'about' => 'With the seller\'s own account. Prices of many couriers.'],
        'parcels.ithink' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'label' => 'iThink Logistics', 'about' => 'With the seller\'s own account. Prices of many couriers.'],
        'parcels.shadowfax' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'label' => 'Shadowfax', 'about' => 'With the seller\'s own account.'],
        'parcels.ekart' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'starts_off' => true, 'label' => 'Ekart', 'about' => 'With the seller\'s own Ekart Elite account.'],
        'parcels.bluedart' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'starts_off' => true, 'label' => 'Blue Dart', 'about' => 'With the seller\'s own contract.'],
        'parcels.dtdc' => ['parent' => 'parcels', 'at' => 'platform.parcels.couriers', 'starts_off' => true, 'label' => 'DTDC', 'about' => 'With the seller\'s own contract.'],

        // ---- Every site ----------------------------------------------------------------------
        'posts' => [
            'group' => 'website', 'icon' => 'templates', 'label' => 'Blog', 'routes' => ['sites.posts', 'sites.posts.*'],
            'about' => 'Writing posts for the blog of a site. Published ones stay on the site.',
        ],
        'visits' => [
            'group' => 'website', 'icon' => 'eye', 'label' => 'Visitors', 'routes' => ['sites.visits'],
            'about' => 'How many people came to a site, from where and to which pages. Visits are counted all the time.',
        ],
        'live' => [
            'group' => 'website', 'icon' => 'globe', 'label' => 'Address and publishing', 'routes' => ['sites.live', 'sites.live.*'], 'features' => ['domains.custom'],
            'about' => 'Own domains, publishing at a later time and moved pages. What is set up keeps working while off.',
        ],
        // ---- Websites and hotels ------------------------------------------------------------
        'projects' => [
            'group' => 'website', 'icon' => 'projects', 'label' => 'Projects', 'routes' => ['sites.projects', 'sites.projects.*'],
            'about' => 'Adding and changing projects. Published ones stay on the site.',
        ],
        'hotels' => [
            'group' => 'website', 'icon' => 'sites', 'label' => 'Hotels & bookings', 'routes' => ['sites.hotels.*'],
            'about' => 'Locations, rooms and booking requests of a hotel. The hotel pages stay online.',
        ],
        'hotels.requests' => [
            'parent' => 'hotels', 'label' => 'Booking requests from visitors', 'routes' => ['hotel.bookings.store'],
            'about' => 'While off, hotel pages show rooms and prices without the request form.',
            'public' => ['hotel.*'], 'visitors' => 'This hotel is not taking booking requests online right now. Please contact the hotel directly.',
        ],

        // ---- Every site ---------------------------------------------------------------------
        'leads' => [
            'group' => 'site', 'icon' => 'mail', 'label' => 'Leads', 'routes' => ['sites.leads', 'sites.leads.*'],
            'about' => 'Messages sent through the forms of a site. Forms keep working and still go out by email.',
        ],
        'email' => [
            'group' => 'site', 'icon' => 'mail', 'label' => 'Email settings', 'routes' => ['sites.email.*'],
            'about' => 'Sending from the owner\'s own email address. Sites keep the address already set up.',
        ],
        'connections' => [
            'group' => 'site', 'icon' => 'calendar', 'label' => 'Booking & chat', 'routes' => ['sites.connections.*', 'connect.*'], 'needs' => ['calendar', 'ai.chatbot'],
            'about' => 'While off, the booking button, the Booking section and the chatbot disappear from sites built here. Booking pages keep their own address.',
        ],
        'coupons' => [
            'group' => 'store', 'icon' => 'plans', 'label' => 'Coupons', 'routes' => ['admin.coupons.*'],
            'about' => 'Discount codes. Codes that exist go on working at the checkout.',
        ],
        'design' => [
            'group' => 'site', 'icon' => 'design', 'label' => 'Design', 'routes' => ['sites.design', 'sites.editor', 'sites.editor.*'],
            'except' => ['sites.editor.products'],
            'about' => 'The page editor and publishing. Live sites stay as they are. You can still edit templates.',
        ],
        'design.code' => [
            'parent' => 'design', 'label' => 'Custom HTML, CSS and JS', 'routes' => ['sites.editor.custom-code', 'sites.editor.custom-code.*'],
            'about' => 'Code already published stays on the site.',
        ],
        'design.ai' => [
            'parent' => 'design', 'label' => 'AI helper in the editor', 'routes' => ['sites.editor.ai.*'], 'about' => 'Suggestions from AI while editing.',
            'features' => ['ai.admin_assistant'],
        ],
        'team' => [
            'group' => 'site', 'icon' => 'team', 'label' => 'Team', 'routes' => ['sites.team', 'sites.team.*', 'sites.invitations.*'],
            'about' => 'Inviting and removing people. The people on a team keep their access.',
        ],
        'live_link' => [
            'group' => 'site', 'icon' => 'external', 'label' => 'View live site', 'about' => 'Only the link. The site itself stays online.',
        ],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::TOOLS;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::TOOLS);
    }

    public static function find(string $key): ?array
    {
        return self::TOOLS[$key] ?? null;
    }

    /** @return array<string, array<string, mixed>> the menu items of a group */
    public static function inGroup(string $group): array
    {
        return array_filter(self::TOOLS, static fn (array $tool): bool => ($tool['group'] ?? null) === $group);
    }

    /** @return array<string, array<string, mixed>> */
    public static function optionsOf(string $key): array
    {
        return array_filter(self::TOOLS, static fn (array $tool): bool => ($tool['parent'] ?? null) === $key);
    }
}
