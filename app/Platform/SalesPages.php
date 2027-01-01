<?php

declare(strict_types=1);

namespace App\Platform;

/**
 * The words of the platform's own hand-written pages: one sales page for each tool, and About. App\Services\SalesSite
 * shows them and adds what can change: the plans on sale, the marketplaces that are open and the tools that are on.
 *
 * Nothing here names a price or a plan limit. Both are set under Platform → Plans & add-ons and come from there.
 *
 * A row is [heading, text, points, picture, tools that must be on]. A picture is [file in public/images/marketing without .jpg, what it shows].
 */
final class SalesPages
{
    /**
     * Addresses of these pages. They are not routes: a route would take the word away from every customer's site
     * (App\Site\PageSlugs), and a page the platform owner publishes at the same address comes first.
     */
    public const ABOUT = 'about';

    /** @return array<string, array<string, mixed>> address => page, in the order of the menu */
    public static function tools(): array
    {
        $name = (string) config('platform.name');
        $address = '.'.config('tenancy.platform_domain');

        return [
            'online-store' => [
                'nav' => 'Online store', 'title' => 'Online store', 'tint' => 'sand', 'categories' => ['ecommerce'],
                'about' => 'Products, checkout, orders, payments and shipping',
                'card' => ['store', 'A shop on its own address with products, cart, checkout and an orders desk. Buyers pay into your own payment account.'],
                'cta' => 'Start your store', 'h1' => 'An online store at your own address.',
                'lead' => 'Pick a template, add your products, connect your payment account and take orders. The money goes straight to you.',
                'hero' => ['store', 'Varnam Handlooms, a store built on the Editorial Boutique template'], 'phone' => ['store-phone', 'The same store on a phone'],
                'facts' => [['5 ways to pay', 'Razorpay, Stripe, PhonePe, Paytm and cash on delivery'], ['3 steps', 'to confirm, to pack, to ship: every order has its place'], ['Your account', 'receives the money your buyers pay']],
                'rows' => [
                    ['Products with variants, stock and drafts', 'Published products show in your shop. Drafts stay private until you publish them.', ['Sizes and colours, each with its own SKU, price and stock', 'Categories, collections and a search your shoppers can use', 'A price and a crossed-out price for offers'], ['products', 'The products list of a store: status, price, variants and stock']],
                    ['Orders, from paid to delivered', 'Every order placed on your store, newest first, sorted into what to confirm, what to pack and what to ship.', ['Mark as shipped with the courier and a tracking link', 'Cash on delivery orders wait for your confirmation', 'An order that waits for an online payment can’t be shipped by mistake'], ['orders', 'The orders desk: to confirm, to pack and to ship']],
                    ['A design you change yourself', 'Change words, pictures, colours and the order of sections in the editor, and preview on desktop, tablet and phone.', ['Save a draft, publish when it looks right', 'Your own logo, colours and fonts', 'Switch template later without losing products'], ['editor', 'The page editor with a store’s home page open']],
                ],
                'also_title' => 'Everything a shop needs is included',
                'also' => [
                    ['Payments', 'Razorpay, Stripe, PhonePe and Paytm with your own account, and cash on delivery with a fee and a highest amount.'],
                    ['Shipping', 'Your own rates by weight, with extras by state and a delivery area by PIN code, or '.$name.'’s rate card.'],
                    ['Shopper accounts', 'Order history, saved addresses and a password reset for your buyers.'],
                    ['Team', 'Invite an admin or staff by email. Remove access in one step.'],
                    ['Leads', 'Messages from the forms on your store arrive in one list and by email.'],
                    ['Search engines', 'A title and description for each page, and a sitemap that keeps itself up to date.'],
                ],
                'plans_title' => 'Store plans', 'focus' => ['products.count', 'staff.seats', 'storage.media_bytes', 'inventory.marketplaces', 'inventory.orders', 'inventory.places', 'inventory.purchases', 'branding.remove'],
                'faq' => [
                    ['How do buyers pay my store?', 'You connect your own payment account in the store’s payment settings, so payments go to you, separate from your '.$name.' plan.'],
                    ['What address will my store have?', 'A name of your choosing on our domain, such as kora-ceramics'.$address.'.'],
                    ['Can I take cash on delivery?', 'Yes. You can add a fee for it and set the highest order amount you accept in cash.'],
                    ['Can I change the template later?', 'Yes. Switch in the editor and preview the result in private. Your products stay where they are.'],
                ],
                'close' => ['Open your shop this week', 'An account, a template and your first products. Publish when it looks right.'],
            ],
            'website-builder' => [
                'nav' => 'Websites', 'title' => 'Websites', 'tint' => 'lilac', 'categories' => ['dynamic_website'],
                'about' => 'Business, portfolio and hotel sites with a visual editor',
                'card' => ['editor-site', 'A business website, portfolio or hotel site you edit yourself in a visual editor, and publish when it looks right.'],
                'cta' => 'Start your website', 'h1' => 'A business website you edit yourself.',
                'lead' => 'Start from a template, change the words, pictures and sections in a visual editor, and publish when it looks right. No developer, no waiting.',
                'hero' => ['editor-site', 'The visual editor with the home page of a portfolio site'], 'phone' => ['site-creative-phone', 'The same site on a phone'],
                'facts' => [['3 sizes', 'preview every page on desktop, tablet and phone'], ['Private drafts', 'visitors see only what you publish'], ['No code', 'needed, and room for your own when you want it']],
                'rows' => [
                    ['Templates for services, studios and hotels', 'Start from a service company, a creative portfolio or a hotel with rooms and booking requests.', ['Each one is a working site you preview before you choose', 'Your own colours, fonts, corners and buttons', 'Switch to another template later'], ['site-business', 'A site on the Business Professional template']],
                    ['Show your work, project by project', 'Add projects with pictures and a description. Every published project gets its own page, and the newest appear on your home page.', ['Drafts stay private until you publish', 'A search title and description for each page', 'Your own HTML, CSS and JS when you need it'], ['projects', 'The projects list of a portfolio site']],
                    ['A site that answers and takes bookings', 'Put a booking button and a chatbot on your site. Messages from your forms arrive as leads in one list, and in your email.', ['Booking section and button from your calendar', 'AI chatbot that answers from what you taught it', 'Bookings and chat open right from the page'], ['site-creative', 'A site on the Creative Portfolio template'], ['ai', 'calendar']],
                ],
                'also_title' => 'Also in every website',
                'also' => [
                    ['Pages and menus', 'Add pages, choose which ones visitors can open, and arrange the header and footer menus.'],
                    ['Sections', 'Hero, text, gallery, testimonials, questions, contact and more, in the order you want.'],
                    ['Hotels', 'Locations, rooms with prices, and booking requests from visitors.'],
                    ['Leads', 'Every form message in one list, and sent to you by email.'],
                    ['Your own sender', 'Send the site’s email from your own address.'],
                    ['Team', 'Invite an admin or staff by email. Remove access in one step.'],
                ],
                'plans_title' => 'Website plans', 'focus' => ['staff.seats', 'storage.media_bytes', 'ai.assistants', 'ai.monthly_credits', 'ai.admin_assistant', 'calendar.event_types', 'calendar.video', 'branding.remove'],
                'faq' => [
                    ['Do visitors see my unfinished work?', 'No. You edit a draft and preview it in private. Visitors see only the version you publish.'],
                    ['Can I add my own code?', 'Yes. The editor takes your own HTML, CSS and JS, for one page or for all of them.'],
                    ['What address will my website have?', 'A name of your choosing on our domain, such as northline'.$address.'.'],
                    ['Who can help me run the site?', 'Invite people by email as an admin or as staff. They sign in with their own account and you can remove them at any time.'],
                ],
                'close' => ['Have your site live by the weekend', 'An account, a name and a template first. Then an afternoon for your words and pictures.'],
            ],
            'inventory-management' => [
                'nav' => 'Inventory', 'title' => 'Inventory', 'tint' => 'sky', 'tool' => 'inventory', 'categories' => ['ecommerce', 'all'],
                'about' => 'One stock for your stores and marketplaces',
                'card' => ['inventory', 'One stock for your own stores and the marketplaces. A sale in one place lowers the number in all of them.'],
                'cta' => 'Start with Inventory', 'h1' => 'One stock for every place you sell.',
                'lead' => 'Change a number once and it goes out to your own stores and your marketplaces. A sale in one place lowers the number in all of them.',
                'hero' => ['inventory', 'The stock list: products, where they are sold, and how many you have'], 'phone' => ['inventory-phone', 'The stock list on a phone'],
                'facts' => [[':marketplaces', 'by name, and any other by stock file and order file'], ['One queue', 'for the orders of every store and marketplace'], ['Every change', 'to stock is kept in a history you can export']],
                'rows' => [
                    ['Every channel on one list', 'Connect your '.$name.' stores with one click. Marketplaces connect with your own keys, by signing in, or by stock file and order file, whichever each one allows.', ['See when each channel was last checked', 'One price for each product, and a rule for each channel', 'Any other marketplace works by stock file and order file'], ['inv-channels', 'Stores and marketplaces connected to one stock']],
                    ['Orders from all channels in one queue', 'What was sold, from every store and marketplace. Pack and ship an order where it was placed.', ['Search by order number, filter by channel', 'Cancelled orders are marked, so nobody packs them', 'What is sent back or cancelled is counted apart'], ['inv-orders', 'Orders from all channels with their state and total']],
                    ['Know what sells where', 'Sales, pieces sold and profit by day, for all channels or for one. Download the numbers for Excel or as CSV.', ['Enter what a product costs you and see what it earns', 'Choose the period and the store or marketplace', 'Compare with the time before'], ['inv-analytics', 'Sales by day with totals for sales, pieces sold and profit']],
                    ['Order again before you run out', $name.' works out how fast each product sells, when it runs out, and the day you should order by, allowing for delivery time.', ['A low-stock email in the morning, if you want one', 'Purchase orders to your suppliers, booked in when they arrive', 'Warnings on the stock list: running low, sold out'], ['inv-reorder', 'When to order again: sold a day, runs out, order by']],
                ],
                'also_title' => 'Also in Inventory',
                'also' => [
                    ['Bundles and packs', 'Products made of other products. Selling one takes its parts off the stock.'],
                    ['Several warehouses', 'Count stock at each place and choose where a channel ships from.'],
                    ['Prices', 'One price for each product and a rule for each store and marketplace.'],
                    ['Suppliers', 'Keep your suppliers and what is on its way from them.'],
                    ['Excel and CSV', 'Download stock, prices, history and sales for your own sheets.'],
                    ['On the phone', 'Change a count from the shop floor. Every screen works at phone width.'],
                ],
                'plans_title' => 'Inventory in the store plans', 'focus' => ['inventory.marketplaces', 'inventory.orders', 'inventory.places', 'inventory.purchases', 'products.count'],
                'faq' => [
                    ['Which marketplaces can I connect?', ':marketplace_names Any other place works by stock file and order file.'],
                    ['Do I give '.$name.' my marketplace password?', 'No. You make keys in your own shop, sign in on the marketplace’s own site, or work by file.'],
                    ['What happens when two people buy the last one?', 'The first sale takes it off the stock, and the new number goes out to your other channels. A marketplace can take a few minutes to show it.'],
                    ['Can I keep stock in more than one place?', 'Yes, if your plan includes more than one place. Each channel ships from the place you choose.'],
                ],
                'close' => ['Stop counting twice', 'Connect your first channel and let one number do the work.'],
            ],
            'online-booking' => [
                'nav' => 'Bookings', 'title' => 'Calendar and bookings', 'tint' => 'mint', 'tool' => 'calendar', 'categories' => ['booking', 'all', 'dynamic_website', 'ecommerce'],
                'about' => 'Booking pages, reminders and paid bookings',
                'card' => ['cal-types', 'Booking pages, meeting types and your hours. Guests pick a time, you get the meeting and they get the reminders.'],
                'cta' => 'Make your booking page', 'h1' => 'A booking page that fills your calendar.',
                'lead' => 'Share one link. Guests pick what suits them in their own time zone, and the meeting lands in your calendar with the reminders sent.',
                'hero' => ['book-page', 'A public booking page with four meeting types to choose from'], 'phone' => ['book-phone', 'The booking page on a phone'],
                'facts' => [['No sign-in', 'guests book, move and cancel with the link in their email'], ['Any website', 'can show your free times with one line of code'], ['Their time zone', 'every guest sees the times where they are']],
                'rows' => [
                    ['A meeting type for everything you offer', 'One-on-one calls, group sessions with a number of seats, sessions you approve first, and private types only people with the link can book.', ['By phone, by online link or at your place', 'Each type has its own link to copy and share', 'Several lengths on one type, such as 30 and 60 minutes'], ['cal-types', 'Meeting types: intro call, webinar, strategy session, VIP review']],
                    ['Your hours, your rules', 'Set your working hours once. Add more sets, such as evenings or a Saturday clinic, and choose one for each meeting type.', ['A time zone for each set of hours', 'Add a day off in one step', 'Taken times, closed days and past times can’t be booked'], ['cal-availability', 'Working hours for each day of the week']],
                    ['The whole month on one screen', 'Upcoming, waiting for your approval, past and cancelled. Search by guest name, email, phone or meeting.', ['Book for a guest yourself', 'A contact list of everybody who booked, with notes and export', 'A private feed for the calendar app you already use'], ['cal-month', 'The month view of bookings']],
                    ['See which meetings work', 'Booked, took place, cancelled, no-shows and page visitors, for each meeting type and for the period you choose.', ['Booking rate for each meeting type', 'Choose the period you want to look at', 'See who did not turn up'], ['cal-insights', 'Booking insights by meeting type']],
                ],
                'also_title' => 'Also in Calendar and bookings',
                'also' => [
                    ['Paid bookings', 'Charge for a meeting when it is booked. The money goes into your own payment account.'],
                    ['Calendar sync', 'Google and Outlook, so nobody books a time you are busy.'],
                    ['On your website', 'A booking button and a booking section on your '.$name.' site, or your free times on any other website.'],
                    ['Questions', 'Ask guests what you need to know before the meeting.'],
                    ['Booking API', 'Keys and webhooks for your own systems.'],
                    ['From the chat', 'Your team can send a booking link inside a website chat.'],
                ],
                'plans_title' => 'Bookings in the plans', 'focus' => ['calendar.event_types', 'calendar.sync', 'calendar.payments', 'calendar.video', 'calendar.api'],
                'faq' => [
                    ['Do guests need an account?', 'No. They pick a time, enter their details and get an email with a link to move or cancel the booking.'],
                    ['Can I approve a booking before it is fixed?', 'Yes. Switch on approval for a meeting type and each request waits for your answer.'],
                    ['Where does the money from paid bookings go?', 'Into your own payment account, which you connect under Payments in the calendar.'],
                    ['Can I use it with the website I already have?', 'Yes. Copy one line of code, and your free times or a booking button appear there.'],
                ],
                'close' => ['Share one link instead of ten emails', 'Set your hours, add a meeting type and send the link.'],
            ],
            'ai-chatbot' => [
                'nav' => 'AI chat', 'title' => 'AI assistants and chat inbox', 'tint' => 'butter', 'tool' => 'ai', 'categories' => ['chatbot', 'all', 'dynamic_website', 'ecommerce'],
                'about' => 'Answers from your own knowledge, with a person when needed',
                'card' => ['inbox-chat', 'A chatbot that answers from what you taught it, and an inbox where your team takes over when a person is needed.'],
                'cta' => 'Make your assistant', 'h1' => 'An assistant that answers from what you teach it.',
                'lead' => 'Add your own answers, review them and publish. The chatbot on your site answers visitors from that alone, and hands over to your team when a person is needed.',
                'hero' => ['inbox-chat', 'The chat inbox with a visitor waiting for an answer'],
                'facts' => [['Only published', 'knowledge reaches visitors, after you reviewed it'], ['Your budget', 'a daily and a monthly credit limit for each chatbot'], ['AI first', 'and a person for what it cannot answer']],
                'rows' => [
                    ['Teach it, review it, publish it', 'Add sources, check the text, then publish. Visitors keep getting the last published version until you publish again.', ['Every source has versions you can go back to', 'Search everything that is published', 'Try a few questions as a visitor before it goes out'], ['ai-knowledge', 'What the assistant knows: sources and what is published']],
                    ['Try it before your visitors do', 'Ask test questions in the playground and check each answer against its sources. Before you ask, see the most a question can cost in credits.', ['Test as a website visitor with public sources only', 'Each test question stands alone', 'No credits are used for an estimate'], ['ai-playground', 'The playground: ask a test question and read the test answers']],
                    ['On your website in a minute', 'Put the chatbot on a '.$name.' store, website or booking page, or embed it on another website.', ['A credit budget for each chatbot', 'Switch it off and the chat button is gone within a minute', 'See how many credits this month has used'], ['ai-deploy', 'Chatbots of an assistant and the websites they are on']],
                    ['When a person is needed, the inbox takes over', 'The AI answers first. Anything it cannot answer, or where the visitor asks for a person, waits in the inbox for your team.', ['Filters for waiting, mine, my teams and unassigned', 'Hand a chat back to the AI when you are done', 'Send a booking link inside the chat'], ['ai-assistants', 'Your assistants and the websites they are on']],
                ],
                'also_title' => 'Also with AI in '.$name,
                'also' => [
                    ['Teams and alerts', 'Decide who answers which chats and who is told when a visitor waits.'],
                    ['Credits and usage', 'A balance in the top bar, a history of what was used, and more credits to buy.'],
                    ['AI helper in the editor', 'Suggestions while you design a page, in the plans that include it.'],
                    ['Connect your own AI', 'Connect an AI app such as Claude to build your sites.'],
                    ['Visitor details', 'Name, email and the page a visitor wrote from, next to the chat.'],
                    ['Your look', 'The colour, the greeting and the side of the screen are yours to choose.'],
                ],
                'plans_title' => 'AI in the plans', 'focus' => ['ai.assistants', 'ai.deployments', 'ai.monthly_credits', 'ai.sources', 'ai.knowledge_bytes', 'ai.models.advanced', 'ai.admin_assistant'],
                'faq' => [
                    ['What does the assistant know?', 'Only what you added, reviewed and published. It does not answer visitors from drafts.'],
                    ['Can a person take over a chat?', 'Yes. Chats the AI cannot answer, or where the visitor asks for a person, wait in the chat inbox. You can hand a chat back to the AI afterwards.'],
                    ['What happens when I need more credits?', 'Buy more under AI credits and usage. Each chatbot also has its own budget, so one busy site can’t use everything.'],
                    ['Can I use it on a website that is not on '.$name.'?', 'Yes. Each chatbot has a piece of code to embed on another website.'],
                ],
                'close' => ['Answer the same question once', 'Teach your assistant today and let it take the first reply.'],
            ],
        ];
    }
}
