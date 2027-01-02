{{--
    The shell of the tool ("Calm"): one grouped menu on the left, the page on a white sheet, a bar with
    "Find anything" and the alerts, and jobs that slide in from the side (resources/js/tool.js).

    @extends('layouts.admin', [
        'shellSite' => $tenant,         // optional App\Models\Tenant: the site this page belongs to
        'nav' => 'orders',              // key of the menu item, used when the route does not tell it
        'navCounts' => ['orders' => 3], // optional counts for queues that need action
        'console' => true,              // optional: platform console (super admin) identity
        'shellState' => [...],          // optional: ['published' => bool, 'has_draft' => bool]; filled by the composer
    ])
    Sections: title, top (top-bar title override), content, main_class.
    The menu, its order and its words come from App\Platform\Screens; the alerts from App\Services\Attention; both are
    handed over by App\View\Composers\AdminShellComposer. A page without them still gets its menu.
--}}
@php
    use App\Platform\Screens;

    $shellSite = $shellSite ?? null;
    $shellHere = $shellHere ?? $shellSite;                 // whose own screens stand in the menu
    $console = $console ?? false;
    $shellState = $shellState ?? null;
    $shellMenu = $shellMenu ?? app(Screens::class)->menu(auth()->user(), $shellHere);
    $shellAlerts = $shellAlerts ?? [];
    $navCounts = array_merge($shellCounts ?? [], $navCounts ?? []);
    $isLive = $shellState['published'] ?? null;            // null: state unknown, show no badge
    $hasDraft = (bool) ($shellState['has_draft'] ?? false);
    $routeName = \Illuminate\Support\Facades\Route::currentRouteName();
    $screen = Screens::current($routeName, $nav ?? null, $console);
    $isFront = $screen !== null && Screens::route($screen) === $routeName;
    $tools = app(\App\Services\ToolSwitches::class);
    $siteHome = fn ($s) => $tools->siteHome($s);
    $newSite = route($tools->on('new.store') ? 'makecommerce' : 'makewebsite');
    $initials = collect(explode(' ', trim($shellUser?->name ?? '')))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: '?';
    $siteMark = fn ($s) => mb_strtoupper(mb_substr($s->store_name ?? '?', 0, 1));
    // One quiet colour pair per site, stable across pages: tint ground, ink initial.
    $markPairs = [['#d9ece6', '#075b50'], ['#e3eaf2', '#194c71'], ['#f1e6d6', '#7a4f00'], ['#efe3e8', '#623044'], ['#dff0ef', '#0f6b6b'], ['#ebe8f3', '#493e77']];
    $markStyle = function ($s) use ($markPairs) {
        [$bg, $ink] = $markPairs[abs(crc32((string) $s->id)) % count($markPairs)];
        return 'background:'.$bg.';color:'.$ink;
    };

    // The alerts of the page: the menu marks a screen with its worst one, and the page says its own on top.
    $needs = array_values(array_filter($shellAlerts, fn ($a) => $a['level'] !== 'info'));
    $notes = array_values(array_filter($shellAlerts, fn ($a) => $a['level'] === 'info'));
    $marks = [];
    foreach ($shellAlerts as $a) {
        if ($a['site'] === null || $a['site'] === $shellHere?->id) {
            $marks[$a['screen']] ??= $a['level'];          // the list is worst first
        }
    }
    $alertUrl = fn ($a) => route($a['route'], $a['params']);
    $own = $isFront ? array_values(array_filter($shellAlerts, fn ($a) => $a['screen'] === $screen && $a['level'] !== 'info' && ($a['site'] === null || $a['site'] === $shellHere?->id))) : [];
    $say = $own[0] ?? null;
    $countOf = ['leads' => ['new message', 'new messages'], 'orders' => ['open order', 'open orders'], 'hotels' => ['booking request', 'booking requests']];
    $rule = $isFront ? Screens::rule($screen) : null;
    $jobs = app(Screens::class)->jobs($shellMenu, $shellHere);
@endphp
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
{{-- Before the page is drawn: scripts are on (jobs wait closed) and this page may be the inside of a job. --}}
<script>(function(d){d.classList.add('js');try{if(window.frameElement&&window.frameElement.hasAttribute('data-job-frame'))d.classList.add('in-job')}catch(e){}})(document.documentElement)</script>
@vite('resources/js/tool.js')
</head>
<body class="tool">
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

        @if ($shellHere)
            <details class="menu site-switch">
                <summary><span class="site-mark" style="{{ $markStyle($shellHere) }}" aria-hidden="true">{{ $siteMark($shellHere) }}</span><span class="site-switch__text"><span class="sr-only">Current site: </span><span class="site-name">{{ $shellHere->store_name }}</span><span class="site-host">{{ $shellHere->platform_host }}</span></span><x-icon name="chevron-down" class="icon site-switch__chev" /><span class="sr-only">Switch site</span></summary>
                <div class="menu__list" role="menu">
                    @foreach ($shellSites as $other)
                        @continue($other->id === $shellHere->id)
                        <a role="menuitem" href="{{ $siteHome($other) }}"><span class="site-mark" style="{{ $markStyle($other) }}" aria-hidden="true">{{ $siteMark($other) }}</span><span class="site-switch__text"><span class="site-name">{{ $other->store_name }}</span><span class="site-host">{{ match ($other->status) { 'active' => $other->platform_host, 'provisioning_failed' => 'Setup failed', default => 'Setting up' } }}</span></span></a>
                    @endforeach
                    @if ($shellSites->count() > 1)<hr>@endif
                    <a role="menuitem" href="{{ route('sites.index') }}"><x-icon name="sites" />All sites</a>
                    @can('provision-tenant')
                        @tool('new')
                            <a role="menuitem" href="{{ $newSite }}"><x-icon name="plus" />New site</a>
                        @endtool
                    @endcan
                </div>
            </details>
        @endif

        @foreach ($shellMenu as $area => $group)
            {{-- One area is open at a time, the one of this page to begin with. Its mark is the worst of its screens. --}}
            @php
                $keys = array_column($group['items'], 'key');
                $alone = $area === 'home' || count($keys) === 1 && $area !== 'website';
                $worst = collect($keys)->map(fn ($k) => $marks[$k] ?? null)->filter()->sortBy(fn ($l) => ['bad' => 0, 'warn' => 1, 'info' => 2][$l] ?? 3)->first();
            @endphp
            <nav class="nav-group" aria-label="{{ $group['label'] }}">
                @unless ($alone)
                <details class="nav-area" name="menu" @if (in_array($screen, $keys, true)) open @endif>
                <summary class="nav-item"><x-icon :name="Screens::AREA_ICONS[$area]" /><span class="nav-item__text">{{ $group['label'] }}</span>@if ($worst && $worst !== 'info')<i class="nav-mark nav-mark--{{ $worst }}"><span class="sr-only">needs a look</span></i>@endif<x-icon name="chevron-down" class="icon nav-area__chev" /></summary>
                <div class="nav-area__in">
                @endunless
                @foreach ($group['items'] as $item)
                    @php($n = (int) ($navCounts[$item['key']] ?? 0))
                    <a class="nav-item" href="{{ $item['url'] }}" @if ($item['key'] === $screen) aria-current="page" @endif><x-shell-icon :name="$item['icon']" /><span class="nav-item__text">{{ $item['label'] }}</span>
                        @if ($item['key'] === 'inbox')
                            <span class="count {{ isset($marks['inbox']) ? 'count--'.$marks['inbox'] : '' }}" data-inbox-count="{{ route('ai.inbox.count') }}" @if ($n === 0) hidden @endif>{{ $n > 99 ? '99+' : $n }}</span>
                        @elseif ($item['key'] === 'wallet')
                            <span class="nav-note" data-wallet-available="{{ route('wallet.balance') }}" title="Money you can spend">…</span>
                        @elseif ($item['key'] === 'team' && $shellHere && auth()->user()?->cannot('invite', $shellHere))
                            <span class="nav-note">Owner only</span>
                        @elseif ($n > 0)
                            <span class="count {{ isset($marks[$item['key']]) ? 'count--'.$marks[$item['key']] : '' }}">{{ $n > 99 ? '99+' : $n }}<span class="sr-only"> {{ $countOf[$item['key']][$n === 1 ? 0 : 1] ?? 'waiting' }}</span></span>
                        @elseif (isset($marks[$item['key']]))
                            <i class="nav-mark nav-mark--{{ $marks[$item['key']] }}"><span class="sr-only">needs a look</span></i>
                        @endif
                    </a>
                @endforeach
                @if ($area === 'website' && $shellSite && $tools->on('live_link'))
                    @if ($isLive === false)
                        <span class="nav-item nav-item--off" aria-disabled="true"><x-icon name="external" /><span class="nav-item__text">View live site</span><span class="nav-note">Not live</span></span>
                    @else
                        <a class="nav-item" href="{{ $shellSite->publicUrl() }}" target="_blank" rel="noopener"><x-icon name="external" /><span class="nav-item__text">View live site<span class="sr-only"> (opens in a new tab)</span></span></a>
                    @endif
                @endif
                @unless ($alone)</div></details>@endunless
            </nav>
        @endforeach

        @can('provision-tenant')
            @tool('new')
            <div class="app-side__foot">
                <a class="btn btn--secondary btn--block" href="{{ $newSite }}"><x-icon name="plus" />New site</a>
            </div>
            @endtool
        @endcan
    </aside>

    <header class="app-top">
        <button class="menu-toggle" type="button" data-side-toggle aria-controls="app-side" aria-expanded="false" aria-label="Open navigation"><x-icon name="menu" /></button>
        <span class="app-top__title">@hasSection('top')@yield('top')@elseif ($shellSite){{ $shellSite->store_name }}@else @yield('title') @endif</span>
        <div class="app-top__right">
            <button class="find-btn" type="button" data-panel="panel-find" aria-haspopup="dialog"><x-icon name="search" /><span>Find anything</span></button>
            <a class="top-link" href="{{ route('guides.index') }}"><x-icon name="check" /><span class="top-link__text">Setup guide</span></a>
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
            {{-- Without scripts the bell leads to Home, which lists the same. --}}
            <a class="bell" href="{{ route('dashboard') }}" data-panel="panel-bell" aria-label="Alerts, {{ count($needs) }} {{ count($needs) === 1 ? 'needs' : 'need' }} you"><x-icon name="bell" />@if ($needs)<span class="count count--{{ $needs[0]['level'] }}" aria-hidden="true">{{ count($needs) > 99 ? '99+' : count($needs) }}</span>@endif</a>
            <details class="menu">
                <summary class="account-btn" aria-label="Account menu"><span class="avatar">{{ $initials }}</span><span class="who">{{ $shellUser?->name }}</span></summary>
                <div class="menu__list" role="menu">
                    <a role="menuitem" href="{{ route('sites.index') }}">Your sites</a>
                    <a role="menuitem" href="{{ route('settings.edit') }}">Account settings</a>
                    <hr>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" role="menuitem">Log out</button></form>
                </div>
            </details>
        </div>
    </header>

    <div class="app-sheet">
        <main class="app-main @yield('main_class')" id="main">
            @include('partials.flash', ['toast' => true])
            @if ($say)
                <div class="say say--{{ $say['level'] }}" role="{{ $say['level'] === 'bad' ? 'alert' : 'note' }}"><x-icon name="alert" />
                    <p>{{ $say['text'] }}@if ($say['detail'])<span>{{ $say['detail'] }}</span>@endif</p>
                    @if ($alertUrl($say) !== request()->fullUrl())<a class="btn btn--secondary btn--sm" href="{{ $alertUrl($say) }}">{{ $say['fix'] }}</a>@endif
                    @if (count($own) > 1)<button class="btn btn--ghost btn--sm" type="button" data-panel="panel-bell">{{ count($own) - 1 }} more</button>@endif
                </div>
            @endif
            @if (! $say && ($shellGuide ?? null))<x-guide-bar :guide="$shellGuide" />@endif
            @yield('content')
            @if ($rule)<p class="rule-line"><x-icon name="lock" />{{ $rule }}.</p>@endif
        </main>
    </div>
</div>

<dialog class="panel-pop panel-pop--bell" id="panel-bell" aria-labelledby="bell-title">
    <header><h2 id="bell-title" tabindex="-1">Alerts</h2><button class="icon-btn" type="button" data-panel-close aria-label="Close"><x-icon name="close" /></button></header>
    <div class="panel-pop__body">
        <h3>Needs you ({{ count($needs) }})</h3>
        <ul role="list" class="alert-list">
            @forelse ($needs as $a)
                <li class="is-{{ $a['level'] }}"><a href="{{ $alertUrl($a) }}"><x-icon name="alert" /><span><b>{{ $a['text'] }}</b>@if ($a['detail'])<small>{{ $a['detail'] }}</small>@endif<small>{{ Screens::label($a['screen']) }} · {{ $a['fix'] }}</small></span></a></li>
            @empty
                <li class="alert-list__none">Nothing. Well done.</li>
            @endforelse
        </ul>
        @if ($notes)
            <h3>Good to know</h3>
            <ul role="list" class="alert-list">
                @foreach ($notes as $a)
                    <li class="is-info"><a href="{{ $alertUrl($a) }}"><x-icon name="info" /><span><b>{{ $a['text'] }}</b><small>{{ Screens::label($a['screen']) }} · {{ $a['fix'] }}</small></span></a></li>
                @endforeach
            </ul>
        @endif
    </div>
</dialog>

<dialog class="panel-pop panel-pop--find" id="panel-find" aria-label="Find anything" data-find="{{ route('find') }}" data-find-site="{{ $shellHere?->id }}">
    <form class="find-form" method="dialog" role="search"><x-icon name="search" /><label class="sr-only" for="find-words">Find a screen, a job or one of your records</label><input id="find-words" type="text" placeholder="Order number, customer, hours…" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="60"><button class="icon-btn" type="button" data-panel-close aria-label="Close"><x-icon name="close" /></button></form>
    <div class="panel-pop__body"><ul role="list" class="find-list" data-find-list aria-live="polite"></ul></div>
    <script type="application/json" data-find-index>@json($jobs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
</dialog>
@include('partials.confirm-dialog')
@stack('scripts')
</body>
</html>
