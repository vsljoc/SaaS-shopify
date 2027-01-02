<?php

declare(strict_types=1);

namespace App\Platform;

/**
 * The setup guides: what to do, in order, until a feature works. One guide for each screen of the menu that needs
 * setting up; the key is the key of that screen (Screens), so a guide disappears with its tool.
 *
 * Keys of a guide:
 *  title   what works when it is finished
 *  ready   what to have at hand before starting
 *  enough  the fact that means "this works already": the reminder on the screen then stays away
 *  steps   [what to do, how, route, fact]. The fact is read by App\Services\SetupGuides; null is a step only a person
 *          can judge, so it is shown but never counted. "#part" opens that page of the screen.
 */
final class Guides
{
    /** @var array<string, array{title: string, ready: list<string>, enough?: string, steps: list<array{0: string, 1: string, 2: string, 3: ?string}>}> */
    public const ALL = [
        'products' => ['title' => 'Put your products in the shop', 'ready' => ['Names and prices', 'One clear picture of each product', 'Or a CSV file with all of them'], 'steps' => [
            ['Add a product or import a file', 'Start with one. A file adds many at once.', 'sites.products', 'products.any'],
            ['Add pictures', 'The first picture is the one shoppers see in lists.', 'sites.products', 'products.picture'],
            ['Put it in a category', 'Shoppers browse by category.', 'sites.categories', 'products.category'],
            ['Publish it', 'Only published products can be bought.', 'sites.products', 'products.published'],
        ]],
        'payments' => ['title' => 'Take payments', 'enough' => 'payments.works', 'ready' => ['An account with Razorpay, PhonePe, Paytm or Stripe', 'Its key and secret', 'Cash on delivery needs nothing'], 'steps' => [
            ['Choose how shoppers pay', 'An online gateway, cash on delivery, or both.', 'admin.payment-settings', 'payments.chosen'],
            ['Paste your gateway keys', 'You find them in the gateway’s own settings. They are stored encrypted.', 'admin.payment-settings', 'payments.keys'],
            ['Make a test payment', 'Place an order in your own shop while the gateway is in test mode.', 'admin.payment-settings', 'payments.paid'],
            ['Switch real payments on', 'Use the live keys and take the gateway out of test mode.', 'admin.payment-settings', 'payments.live'],
        ]],
        'shipping' => ['title' => 'Deliver your orders', 'ready' => ['The PIN code parcels leave from', 'What you charge for delivery', 'Places you do not deliver to'], 'steps' => [
            ['Choose who delivers', 'Studio books the courier, or you use your own.', 'admin.shipping-settings#who', 'shipping.saved'],
            ['Say where parcels start', 'The state and PIN code of your shop or warehouse.', 'admin.shipping-settings#from', 'shipping.origin'],
            ['Set the delivery charge', 'One price, or a price by weight.', 'admin.shipping-settings#charges', 'shipping.saved'],
            ['Choose where you deliver', 'All of India, or only some PIN codes.', 'admin.shipping-settings#area', 'shipping.saved'],
            ['Try it in your shop', 'Put something in the cart and enter a PIN code at the checkout.', 'admin.shipping-settings#area', null],
        ]],
        'own-couriers' => ['title' => 'Book couriers from here', 'ready' => ['An account with a courier', 'Its API key', 'Your pickup address'], 'steps' => [
            ['Connect a courier', 'Paste the key from the courier’s own panel. It is tried before it is saved.', 'admin.couriers.index', 'couriers.any'],
            ['Choose the pickup place', 'The address where the courier collects.', 'admin.couriers.index', 'couriers.ready'],
            ['Book the first parcel', 'Open an order and press Send with a courier.', 'admin.orders.index', 'couriers.parcel'],
        ]],
        'business' => ['title' => 'Say who runs this site', 'ready' => ['The legal name and address', 'A phone number and an email', 'Your GSTIN, if you have one'], 'steps' => [
            ['Enter who you are', 'Name, address, email and phone.', 'sites.business#who', 'business.who'],
            ['Check returns, GST and the time zone', 'They go on invoices and into your legal pages.', 'sites.business#gst', 'business.saved'],
            ['Read your legal pages', 'They are written from these details.', 'sites.business#legal', null],
        ]],
        'domains' => ['title' => 'Use your own domain', 'ready' => ['A domain you bought, such as your-business.com', 'The sign-in of where you bought it'], 'steps' => [
            ['Connect your domain', 'Type it once. It is for all your sites and booking pages.', 'domains.index#connect', 'domain.any'],
            ['Add the records', 'Copy them to the DNS settings where you bought the domain.', 'domains.index', 'domain.proved'],
            ['Choose what it opens', 'For example www for your site and book for your booking page.', 'domains.index', 'domain.used'],
            ['Check that it opens', 'The security certificate is made by itself. That can take an hour.', 'domains.index', 'domain.works'],
        ]],
        'live' => ['title' => 'Bring your site live', 'enough' => 'site.published', 'ready' => ['Your texts and pictures', 'A domain, if you have one', 'Access to where you bought it'], 'steps' => [
            ['Choose a design', 'Pick one and change its texts and pictures.', 'sites.design', 'site.design'],
            ['Publish', 'Until then nobody can see the site.', 'sites.design', 'site.published'],
            ['Add your own domain', 'Optional. Your free address keeps working.', 'domains.index', 'site.domain'],
            ['Copy the records to your domain', 'You do this where you bought the domain.', 'domains.index', 'site.verified'],
            ['Check that it opens', 'It can take a few hours after the records are in.', 'sites.live', 'site.secure'],
        ]],
        'email' => ['title' => 'Send emails from your own address', 'ready' => ['The address emails come from', 'Mail server, user name and password'], 'steps' => [
            ['Enter the sender', 'The name and address shoppers see.', 'sites.email.edit', 'email.sender'],
            ['Switch it on', 'Until then emails come from the platform’s address.', 'sites.email.edit', 'email.on'],
            ['See one arrive', 'Order something in your own shop and look in your inbox.', 'sites.email.edit', null],
        ]],
        'team' => ['title' => 'Let others help you', 'ready' => ['Their email address'], 'steps' => [
            ['Invite someone', 'They get an email with a link.', 'sites.team#invite', 'team.invited'],
            ['Wait until they accept', 'You see them in the list then.', 'sites.team', 'team.member'],
        ]],
        'inventory' => ['title' => 'Keep one stock for all places', 'ready' => ['How many pieces you have of each product'], 'steps' => [
            ['Bring in your products', 'Connect your store, or add them by hand.', 'inventory.stock', 'stock.items'],
            ['Count your stock', 'Enter how many you have now.', 'inventory.stock', 'stock.counted'],
            ['Say when to warn you', 'Open a product and set the number that counts as low.', 'inventory.stock', null],
        ]],
        'marketplaces' => ['title' => 'Sell on marketplaces', 'ready' => ['Your seller account', 'Its sign-in or API keys'], 'steps' => [
            ['Connect a marketplace', 'Amazon, Flipkart, Shopify and others.', 'inventory.channels.index#connect', 'channels.any'],
            ['Match your products', 'Tell which listing is which product.', 'inventory.channels.index', 'channels.matched'],
            ['Check the numbers and start', 'Nothing is sent before you press start.', 'inventory.channels.index', 'channels.active'],
        ]],
        'calendar' => ['title' => 'Let people book you', 'ready' => ['Your working hours', 'How long a meeting takes', 'Your Google or Outlook calendar'], 'steps' => [
            ['Set your working hours', 'People can only book inside them.', 'calendar.availability', 'calendar.hours'],
            ['Add a meeting type', 'What can be booked, and how long it takes.', 'calendar.event-types.index#new-type', 'calendar.type'],
            ['Make a booking page', 'The page you share.', 'calendar.pages.index#new-page', 'calendar.page'],
            ['Connect your calendar', 'So nobody books you twice.', 'calendar.availability#calendars', 'calendar.connected'],
            ['Book yourself once', 'Open your page and take a time.', 'calendar.pages.index', 'calendar.booked'],
        ]],
        'assistants' => ['title' => 'Answer visitors with a chatbot', 'ready' => ['Questions your visitors often ask', 'Your opening hours and rules'], 'steps' => [
            ['Add an assistant', 'Give it a name and say what it is for.', 'ai.assistants.index#new-assistant', 'bot.any'],
            ['Teach it', 'Add what it should know, then publish it.', 'ai.assistants.index', 'bot.taught'],
            ['Ask it some questions', 'Try it before visitors do.', 'ai.assistants.index', 'bot.asked'],
            ['Put it on your site', 'Choose the site and switch the chatbot on.', 'ai.assistants.index', 'bot.live'],
        ]],
    ];

    /** @return ?array<string, mixed> */
    public static function of(?string $screen): ?array
    {
        return self::ALL[$screen ?? ''] ?? null;
    }
}
