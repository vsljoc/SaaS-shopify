{{--
    The platform's own hand-written pages: home, About and a sales page for each tool (App\Services\SalesSite).
    Sections: title, description, content.
--}}
@php
    $name = config('platform.name');
    $pages = collect(app(\App\Services\SalesSite::class)->tools())->map(fn ($p) => $p['nav']);
    $tools = $pages->all();
    $links = collect([\App\Platform\FunnelPages::SALES => 'All in one', \App\Platform\FunnelPages::SERVICES => 'Services', \App\Platform\FunnelPages::PRICING => 'Prices', \App\Platform\SalesPages::ABOUT => 'About']);
    $inCart = app(\App\Services\SalesCart::class)->count(request());
    $legal = app(\App\Services\Company::class)->pages();
    $here = trim(request()->path(), '/');
@endphp
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
<link rel="canonical" href="{{ url()->current() }}">
</head>
<body class="pub sale">
<a class="skip-link" href="#main">Skip to content</a>
<header class="pub-header">
    <div class="wrap">
        <a class="wordmark" href="{{ url('/') }}" aria-label="{{ $name }} home">{{ $name }}<i>.</i></a>
        <nav class="pub-nav" aria-label="Main">
            <details class="pub-tools" data-menu><summary @if (isset($tools[$here])) aria-current="true" @endif>Tools<x-icon name="chevron-down" /></summary>
                <div>@foreach ($tools as $slug => $label)<a href="{{ url($slug) }}" @if ($here === $slug) aria-current="page" @endif>{{ $label }}</a>@endforeach</div></details>
            @foreach ($links as $slug => $label)<a href="{{ url($slug) }}" @if ($here === $slug) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
        <div class="pub-header__actions">
            @auth
                <a class="btn btn--action" href="{{ route('sites.index') }}">Your sites</a>
            @else
                <a class="login" href="{{ route('login') }}">Log in</a>
                <a class="btn btn--action" href="{{ route('auth.register.show') }}">Create your site</a>
            @endauth
            <a class="pub-cart" href="{{ url('/cart') }}" aria-label="Cart, {{ $inCart === 1 ? '1 thing' : $inCart.' things' }} in it"><x-icon name="bag" />@if ($inCart)<b>{{ $inCart }}</b>@endif</a>
            <button class="menu-toggle" type="button" data-drawer-open="pub-menu" aria-expanded="false" aria-controls="pub-menu" aria-label="Open menu"><x-icon name="menu" /></button>
        </div>
    </div>
</header>
<div class="drawer" id="pub-menu" hidden>
    <div class="drawer__scrim" data-drawer-close></div>
    <div class="drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
        <div class="drawer__head"><span class="wordmark">{{ $name }}<i>.</i></span><button class="menu-toggle" type="button" data-drawer-close aria-label="Close menu"><x-icon name="close" /></button></div>
        <nav aria-label="Mobile">
            @foreach ($links as $slug => $label)<a href="{{ url($slug) }}">{{ $label }}</a>@endforeach
            @foreach ($tools as $slug => $label)<a href="{{ url($slug) }}">{{ $label }}</a>@endforeach
            @guest<a href="{{ route('login') }}">Log in</a>@endguest
        </nav>
    </div>
</div>

<main id="main">
@yield('content')
</main>

<footer class="sale-footer">
    <div class="wrap">
        <div class="sale-footer__top">
            <div class="sale-footer__name"><a class="wordmark wordmark--light" href="{{ url('/') }}" aria-label="{{ $name }} home">{{ $name }}<i>.</i></a><p>Stores, websites, stock, bookings and chat on your own address.</p></div>
            <div><h2>Tools</h2>@foreach ($tools as $slug => $label)<a href="{{ url($slug) }}">{{ $label }}</a>@endforeach</div>
            <div><h2>Company</h2><a href="{{ url(\App\Platform\SalesPages::ABOUT) }}">About</a><a href="{{ url(\App\Platform\FunnelPages::SERVICES) }}">Services</a><a href="{{ url(\App\Platform\FunnelPages::PRICING) }}">Plans and prices</a>@foreach ($legal as $slug => $label)<a href="{{ url($slug) }}">{{ $label }}</a>@endforeach</div>
            <div><h2>Account</h2>@auth<a href="{{ route('sites.index') }}">Your sites</a>@else<a href="{{ route('login') }}">Log in</a><a href="{{ route('auth.register.show') }}">Create an account</a>@endauth</div>
        </div>
        <p class="sale-footer__meta">© {{ now()->year }} {{ $name }} · Prices in rupees</p>
    </div>
</footer>
</body>
</html>
