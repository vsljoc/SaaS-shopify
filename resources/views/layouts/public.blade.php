<!doctype html>
<html lang="en">
<head>
@include('partials.head')
</head>
<body class="pub">
<a class="skip-link" href="#main">Skip to content</a>
<header class="pub-header">
    <div class="wrap">
        <a class="wordmark" href="{{ url('/') }}" aria-label="{{ config('platform.name') }} home">{{ config('platform.name') }}<i>.</i></a>
        <nav class="pub-nav" aria-label="Main">
            <a href="{{ url('/') }}#kinds">Stores</a><a href="{{ url('/') }}#kinds">Websites</a><a href="{{ url('/') }}#templates">Templates</a><a href="{{ url('/') }}#pricing">Pricing</a><a href="{{ url('/') }}#questions">Questions</a>
        </nav>
        <div class="pub-header__actions">
            @auth
                <a class="btn btn--action" href="{{ route('sites.index') }}">Your sites</a>
            @else
                <a class="login" href="{{ route('login') }}">Log in</a>
                <a class="btn btn--action" href="{{ route('auth.register.show') }}">Create your site</a>
            @endauth
            <button class="menu-toggle" type="button" data-drawer-open="pub-menu" aria-expanded="false" aria-controls="pub-menu" aria-label="Open menu"><x-icon name="menu" /></button>
        </div>
    </div>
</header>
<div class="drawer" id="pub-menu" hidden>
    <div class="drawer__scrim" data-drawer-close></div>
    <div class="drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
        <div class="drawer__head"><span class="wordmark">{{ config('platform.name') }}<i>.</i></span><button class="menu-toggle" type="button" data-drawer-close aria-label="Close menu"><x-icon name="close" /></button></div>
        <nav aria-label="Mobile">
            <a href="{{ url('/') }}#kinds">Stores</a><a href="{{ url('/') }}#kinds">Websites</a><a href="{{ url('/') }}#templates">Templates</a><a href="{{ url('/') }}#pricing">Pricing</a><a href="{{ url('/') }}#questions">Questions</a>
            @guest<a href="{{ route('login') }}">Log in</a>@endguest
        </nav>
        @auth
            <a class="btn btn--action btn--block" href="{{ route('sites.index') }}" style="margin-top:16px">Your sites</a>
        @else
            <a class="btn btn--action btn--block" href="{{ route('auth.register.show') }}" style="margin-top:16px">Create your site</a>
        @endauth
    </div>
</div>

<main id="main">
@yield('content')
</main>

<footer class="pub-footer">
    <div class="wrap">
        <div class="pub-footer__top">
            <div><h2>Build</h2><a href="{{ route('auth.register.show') }}">Online store</a><a href="{{ route('auth.register.show') }}">Business website</a><a href="{{ url('/') }}#templates">Templates</a></div>
            <div><h2>Learn</h2><a href="{{ url('/') }}#pricing">Pricing</a><a href="{{ url('/') }}#questions">Questions</a></div>
            <div><h2>Account</h2>@auth<a href="{{ route('sites.index') }}">Your sites</a>@else<a href="{{ route('login') }}">Log in</a><a href="{{ route('auth.register.show') }}">Create an account</a>@endauth</div>
            <div><h2>Legal</h2><span style="display:block;padding:4px 0">Terms and privacy pages are being prepared.</span></div>
        </div>
        <p class="pub-footer__name" aria-hidden="true">{{ config('platform.name') }}<i>.</i></p>
        <div class="pub-footer__meta"><span>© {{ now()->year }} {{ config('platform.name') }}</span><span>Stores and websites on your own address</span><a href="#main">Back to top</a></div>
    </div>
</footer>
</body>
</html>
