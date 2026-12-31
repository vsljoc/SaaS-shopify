{{--
    Framed-sheet shell for the site admin and the platform console.

    @extends('layouts.admin', [
        'shellSite' => $tenant,         // optional App\Models\Tenant: switches the sidebar to site context
        'nav' => 'orders',              // key of the current sidebar item
        'navCounts' => ['orders' => 3], // optional counts for queues that need action
        'console' => true,              // optional: platform console (super admin) identity
        'shellState' => [...],          // optional: ['published' => bool, 'has_draft' => bool]; filled by the composer
    ])
    Sections: title, top (top-bar title override), content, main_class.
    $shellSites, $shellUser and (in site context) $shellState come from App\View\Composers\AdminShellComposer.
    Site context follows design/pages/site-design.html: site switcher, the site's own navigation,
    "All sites" and "Account settings" at the foot, and Live / Not published with View site in the top bar.
--}}
@php
    $shellSite = $shellSite ?? null;
    $nav = $nav ?? null;
    $navCounts = $navCounts ?? [];
    $console = $console ?? false;
    $shellState = $shellState ?? null;
    $isStore = $shellSite && $shellSite->site_type === 'ecommerce';
    $isHotel = $shellSite && \App\Services\HotelBookingService::isHotelSite($shellSite);
    $isLive = $shellState['published'] ?? null;            // null: state unknown, show no badge
    $hasDraft = (bool) ($shellState['has_draft'] ?? false);
    $initials = collect(explode(' ', trim($shellUser?->name ?? '')))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: '?';
    $siteMark = fn ($s) => mb_strtoupper(mb_substr($s->store_name ?? '?', 0, 1));
    // One quiet colour pair per site, stable across pages: tint ground, ink initial.
    $markPairs = [['#d9ece6', '#075b50'], ['#e3eaf2', '#194c71'], ['#f1e6d6', '#7a4f00'], ['#efe3e8', '#623044'], ['#dff0ef', '#0f6b6b'], ['#ebe8f3', '#493e77']];
    $markStyle = function ($s) use ($markPairs) {
        [$bg, $ink] = $markPairs[abs(crc32((string) $s->id)) % count($markPairs)];
        return 'background:'.$bg.';color:'.$ink;
    };
    // Items the platform owner switched off are left out below with @tool (Platform → Sidebar & tools).
    $siteHome = fn ($s) => app(\App\Services\ToolSwitches::class)->siteHome($s);
    $newSite = route(app(\App\Services\ToolSwitches::class)->on('new.store') ? 'makecommerce' : 'makewebsite');
@endphp
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app {{ $console ? 'app--ops' : '' }}">
    @if ($console)
        <div class="ops-env" role="note"><b>Platform console</b><span>· {{ ucfirst(app()->environment()) }} environment</span></div>
    @endif

    <aside class="app-side" id="app-side" aria-label="Main navigation">
        <div class="app-side__brand">
            <a class="wordmark" href="{{ route('dashboard') }}">{{ config('platform.name') }}<i>.</i></a>
            <button class="menu-toggle" type="button" data-side-toggle aria-label="Close navigation"><x-icon name="close" /></button>
        </div>

        @if ($shellSite)
            <details class="menu site-switch">
                <summary><span class="site-mark" style="{{ $markStyle($shellSite) }}" aria-hidden="true">{{ $siteMark($shellSite) }}</span><span class="site-switch__text"><span class="sr-only">Current site: </span><span class="site-name">{{ $shellSite->store_name }}</span><span class="site-host">{{ $shellSite->platform_host }}</span></span><x-icon name="chevron-down" class="icon site-switch__chev" /><span class="sr-only">Switch site</span></summary>
                <div class="menu__list" role="menu">
                    @foreach ($shellSites as $other)
                        @continue($other->id === $shellSite->id)
                        <a role="menuitem" href="{{ $siteHome($other) }}"><span class="site-mark" style="{{ $markStyle($other) }}" aria-hidden="true">{{ $siteMark($other) }}</span><span class="site-switch__text"><span class="site-name">{{ $other->store_name }}</span><span class="site-host">{{ $other->status === 'active' ? $other->platform_host : 'Setting up' }}</span></span></a>
                    @endforeach
                    @if ($shellSites->count() > 1)<hr>@endif
                    <a role="menuitem" href="{{ route('dashboard') }}"><x-icon name="sites" />All sites</a>
                    @can('provision-tenant')
                        @tool('new')
                            <a role="menuitem" href="{{ $newSite }}"><x-icon name="plus" />New site</a>
                        @endtool
                    @endcan
                </div>
            </details>

            <nav class="nav-group" aria-label="{{ $shellSite->store_name }}">
                @if ($isStore)
                    @tool('orders')
                    <a class="nav-item" href="{{ route('admin.orders.index', $shellSite->id) }}" @if($nav === 'orders') aria-current="page" @endif><x-icon name="orders" />Orders @if(($navCounts['orders'] ?? 0) > 0)<span class="count" aria-label="{{ $navCounts['orders'] }} {{ \Illuminate\Support\Str::plural('order', $navCounts['orders']) }} need action">{{ $navCounts['orders'] }}</span>@endif</a>
                    @endtool
                    @tool('products')
                    <a class="nav-item" href="{{ route('sites.products', $shellSite->id) }}" @if($nav === 'products') aria-current="page" @endif><x-icon name="products" />Products</a>
                    @endtool
                    @tool('categories')
                    <a class="nav-item" href="{{ route('sites.categories', $shellSite->id) }}" @if($nav === 'categories') aria-current="page" @endif><x-catalogue-icon name="categories" />Categories</a>
                    @endtool
                    @tool('collections')
                    <a class="nav-item" href="{{ route('sites.collections', $shellSite->id) }}" @if($nav === 'collections') aria-current="page" @endif><x-catalogue-icon name="collections" />Collections</a>
                    @endtool
                    @tool('payments')
                    <a class="nav-item" href="{{ route('admin.payment-settings', $shellSite->id) }}" @if($nav === 'payments') aria-current="page" @endif><x-icon name="payments" />Payments</a>
                    @endtool
                    @tool('shipping')
                        <a class="nav-item" href="{{ route('admin.shipping-settings', $shellSite->id) }}" @if($nav === 'shipping') aria-current="page" @endif><x-icon name="shipping" />Shipping</a>
                    @endtool
                @elseif ($isHotel)
                    @tool('hotels')
                    <a class="nav-item" href="{{ route('sites.hotels.index', $shellSite->id) }}" @if($nav === 'hotels') aria-current="page" @endif><x-icon name="sites" />Hotels &amp; bookings</a>
                    @endtool
                @else
                    @tool('projects')
                    <a class="nav-item" href="{{ route('sites.projects', $shellSite->id) }}" @if($nav === 'projects') aria-current="page" @endif><x-icon name="projects" />Projects</a>
                    @endtool
                @endif
                @tool('leads')
                <a class="nav-item" href="{{ route('sites.leads', $shellSite->id) }}" @if($nav === 'leads') aria-current="page" @endif><x-icon name="mail" />Leads @if(($navCounts['leads'] ?? 0) > 0)<span class="count" aria-label="{{ $navCounts['leads'] }} new {{ \Illuminate\Support\Str::plural('message', $navCounts['leads']) }}">{{ $navCounts['leads'] }}</span>@endif</a>
                @endtool
                @tool('email')
                <a class="nav-item" href="{{ route('sites.email.edit', $shellSite->id) }}" @if($nav === 'email') aria-current="page" @endif><x-icon name="mail" />Email settings</a>
                @endtool
                @tool('connections')
                <a class="nav-item" href="{{ route('sites.connections.edit', $shellSite->id) }}" @if($nav === 'connections') aria-current="page" @endif><x-icon name="calendar" />Booking &amp; chat</a>
                @endtool
                @tool('design')
                <a class="nav-item" href="{{ route('sites.design', $shellSite->id) }}" @if($nav === 'design') aria-current="page" @endif><x-icon name="design" />Design</a>
                @endtool
                @tool('team')
                <a class="nav-item" href="{{ route('sites.team', $shellSite->id) }}" @if($nav === 'team') aria-current="page" @endif><x-icon name="team" />Team @cannot('invite', $shellSite)<span class="nav-note">Owner only</span>@endcannot</a>
                @endtool
                @if (! app(\App\Services\ToolSwitches::class)->on('live_link'))
                @elseif ($isLive === false)
                    <span class="nav-item nav-item--off" aria-disabled="true"><x-icon name="external" />View live site<span class="nav-note">Not live</span></span>
                @else
                    <a class="nav-item" href="{{ $shellSite->publicUrl() }}" target="_blank" rel="noopener"><x-icon name="external" />View live site<span class="sr-only"> (opens in a new tab)</span></a>
                @endif
            </nav>
        @else
            <nav class="nav-group" aria-label="Account">
                @tool('inventory')
                <a class="nav-item" href="{{ route('inventory.stock') }}" @if($nav === 'inventory') aria-current="page" @endif><x-icon name="products" />Inventory</a>
                @endtool
                @tool('calendar')
                <a class="nav-item" href="{{ route('calendar.bookings.index') }}" @if(str_starts_with((string) $nav, 'calendar')) aria-current="page" @endif><x-icon name="calendar" />Calendar &amp; bookings</a>
                @endtool
                @tool('ai')
                <a class="nav-item" href="{{ route('ai.assistants.index') }}" @if($nav === 'ai-assistants') aria-current="page" @endif><x-icon name="design" />AI assistants</a>
                @endtool
                @tool('inbox')
                <a class="nav-item" href="{{ route('ai.inbox.index') }}" @if($nav === 'ai-inbox') aria-current="page" @endif><x-icon name="chat" />Chat inbox<span class="nav-badge" data-inbox-count="{{ route('ai.inbox.count') }}" hidden></span></a>
                @endtool
                @tool('credits')
                <a class="nav-item" href="{{ route('ai.usage') }}" @if($nav === 'ai-usage') aria-current="page" @endif><x-icon name="design" />AI credits &amp; usage</a>
                @endtool
                <a class="nav-item" href="{{ route('dashboard') }}" @if($nav === 'sites') aria-current="page" @endif><x-icon name="sites" />Your sites</a>
                <a class="nav-item" href="{{ route('settings.edit') }}" @if($nav === 'settings') aria-current="page" @endif><x-icon name="user" />Account settings</a>
                @tool('billing')
                <a class="nav-item" href="{{ route('billing.index') }}" @if($nav === 'billing') aria-current="page" @endif><x-icon name="plans" />Billing &amp; plan</a>
                @endtool
                @tool('wallet')
                <a class="nav-item" href="{{ route('wallet.index') }}" @if($nav === 'wallet') aria-current="page" @endif><x-icon name="payments" />Wallet <span class="nav-note" data-wallet-available="{{ route('wallet.balance') }}" title="Spendable balance after security hold">…</span></a>
                @endtool
                @tool('mcp')
                <a class="nav-item" href="{{ route('mcp.index') }}" @if($nav === 'mcp') aria-current="page" @endif><x-icon name="globe" />Connect AI</a>
                @endtool
            </nav>
            @if ($shellSites->isNotEmpty())
                <div class="nav-group">
                    <p class="nav-group__label">Your sites</p>
                    @foreach ($shellSites->take(8) as $s)
                        <a class="nav-item" href="{{ $siteHome($s) }}"><span class="avatar" style="width:22px;height:22px;font-size:11px;border-radius:6px;{{ $markStyle($s) }}" aria-hidden="true">{{ $siteMark($s) }}</span><span class="nav-item__text">{{ $s->store_name }}</span></a>
                    @endforeach
                </div>
            @endif
        @endif

        @if (auth()->user()?->can('manage-billing-catalog') || auth()->user()?->can('manage-templates'))
            <nav class="nav-group" aria-label="Platform">
                <p class="nav-group__label">Platform</p>
                @can('manage-billing-catalog')
                <a class="nav-item" href="{{ route('platform.tools') }}" @if($nav === 'tools') aria-current="page" @endif><x-icon name="switches" />Sidebar &amp; tools</a>
                <a class="nav-item" href="{{ route('platform.plans.index') }}" @if($nav === 'plans') aria-current="page" @endif><x-icon name="plans" />Plans</a>
                <a class="nav-item" href="{{ route('platform.wallet.index') }}" @if($nav === 'wallet') aria-current="page" @endif><x-icon name="payments" />Wallet review</a>
                @endcan
                @can('manage-templates')
                <a class="nav-item" href="{{ route('platform.templates.index') }}" @if($nav === 'templates') aria-current="page" @endif><x-icon name="templates" />Templates</a>
                @if (auth()->user()?->isSuperAdmin())<a class="nav-item" href="{{ route('platform.ai.index') }}" @if($nav === 'editor-ai') aria-current="page" @endif><x-icon name="design" />AI providers &amp; credits</a>@endif
                <a class="nav-item" href="{{ route('platform.shipping') }}" @if($nav === 'shipping' && ! $shellSite) aria-current="page" @endif><x-icon name="shipping" />Shipping</a>
                @endcan
            </nav>
        @endif

        @if ($shellSite)
            <div class="app-side__foot">
                <nav aria-label="Account">
                    <a class="nav-item" href="{{ route('dashboard') }}"><x-icon name="sites" />All sites</a>
                    <a class="nav-item" href="{{ route('settings.edit') }}" @if($nav === 'settings') aria-current="page" @endif><x-icon name="user" />Account settings</a>
                </nav>
            </div>
        @else
            @can('provision-tenant')
                @tool('new')
                <div class="app-side__foot">
                    <a class="btn btn--secondary btn--block" href="{{ $newSite }}"><x-icon name="plus" />New site</a>
                </div>
                @endtool
            @endcan
        @endif
    </aside>

    <header class="app-top">
        <button class="menu-toggle" type="button" data-side-toggle aria-controls="app-side" aria-expanded="false" aria-label="Open navigation"><x-icon name="menu" /></button>
        <span class="app-top__title">@hasSection('top')@yield('top')@elseif ($shellSite){{ $shellSite->store_name }}@else @yield('title') @endif</span>
        <div class="app-top__right">
            @include('partials.ai-balance')
            @if ($shellSite)
                @if ($isLive === true)
                    <span class="badge badge--ok">Live</span>
                    <a class="top-link" href="{{ $shellSite->publicUrl() }}" target="_blank" rel="noopener"><x-icon name="external" /><span class="top-link__text">View site</span><span class="sr-only"> {{ $shellSite->platform_host }} (opens in a new tab)</span></a>
                @elseif ($isLive === false)
                    <span class="badge badge--warn">Not published</span>
                    @if ($hasDraft)
                        @can('manage', $shellSite)
                            <a class="top-link" href="{{ route('sites.preview', $shellSite->id) }}" target="_blank" rel="noopener"><x-icon name="external" /><span class="top-link__text">Preview draft</span><span class="sr-only"> (opens in a new tab)</span></a>
                        @endcan
                    @endif
                @else
                    <a class="top-link" href="{{ $shellSite->publicUrl() }}" target="_blank" rel="noopener"><x-icon name="external" /><span class="top-link__text">View site</span><span class="sr-only"> (opens in a new tab)</span></a>
                @endif
            @endif
            <details class="menu">
                <summary class="account-btn" aria-label="Account menu"><span class="avatar">{{ $initials }}</span><span class="who">{{ $shellUser?->name }}</span></summary>
                <div class="menu__list" role="menu">
                    <a role="menuitem" href="{{ route('dashboard') }}">Your sites</a>
                    <a role="menuitem" href="{{ route('settings.edit') }}">Account settings</a>
                    <hr>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" role="menuitem">Log out</button></form>
                </div>
            </details>
        </div>
    </header>

    <div class="app-sheet">
        <main class="app-main @yield('main_class')" id="main">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
@include('partials.confirm-dialog')
@stack('scripts')
</body>
</html>
