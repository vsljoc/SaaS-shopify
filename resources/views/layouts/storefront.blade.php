{{--
    Shell for every tenant site page (home, product, cart, checkout, account, project).
    Needs: $site (Tenant), $content (published or draft content array), $template (manifest).
    Optional: $preview (private draft preview), $templateDemo (sample content preview).
    $cartCount and $shopper come from App\View\Composers\StorefrontComposer.
--}}
@php
    $preview = $preview ?? false;
    $templateDemo = $templateDemo ?? false;
    $isStore = $site->site_type === 'ecommerce';
    $brand = $content['brand_name'] ?? $site->store_name;
    $home = $preview || $templateDemo ? '' : url('/');
    $blocks = \App\Support\SiteContent::blockOrder($content, $template);
    $isBusiness = $template['key'] === 'dynamic-business-professional';
    $isCreative = $template['key'] === 'dynamic-creative-portfolio';
    $showAnnouncement = in_array('announcement', $template['blocks'] ?? [], true)
        && ($content['show_announcement'] ?? true) && filled($content['announcement_text'] ?? null);
    $showAbout = (bool) ($content['show_about'] ?? true);
    $showContact = (bool) ($content['show_contact'] ?? true);
    $catalogueLabel = $isStore ? 'Shop' : 'Work';
    $aboutLabel = $isBusiness ? 'Approach' : 'About';
    $showCta = $isBusiness && $showContact;
    $catalogueAnchor = $isStore ? '#shop' : '#work';
    $logo = filled($content['logo_path'] ?? null) ? global_asset('storage/'.$content['logo_path']) : null;
    $centered = ($content['header_style'] ?? 'classic') === 'centered';
    $cartCount = $cartCount ?? 0;
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@hasSection('title')@yield('title') · @endif{{ $brand }}</title>
<meta name="description" content="@yield('description', $content['intro'] ?? '')">
@if ($preview || $templateDemo)<meta name="robots" content="noindex,nofollow">@endif
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="{{ $template['fonts'] }}" rel="stylesheet">
@vite(['resources/css/storefront.css', 'resources/js/storefront.js'])
</head>
<body data-template="{{ $template['key'] }}" style="--accent:{{ $template['theme']['accent'] }}">
<a class="skip-link" href="#main">Skip to content</a>

@if ($templateDemo)
    @php($ribbon = $ribbon ?? ['back' => route('dashboard'), 'backLabel' => 'Back', 'use' => route($isStore ? 'makecommerce' : 'makewebsite', ['template' => $template['key']]), 'useLabel' => 'Use this template'])
    <div class="sf-preview tpl-ribbon" role="region" aria-label="Template preview">
        <a class="tpl-ribbon__back" href="{{ $ribbon['back'] }}"><x-icon name="arrow-left" class="tpl-ribbon__icon" /><span class="tpl-ribbon__long">{{ $ribbon['backLabel'] }}</span><span class="tpl-ribbon__short">Back</span></a>
        <p class="tpl-ribbon__text"><strong>{{ $template['name'] }}</strong><span class="tpl-ribbon__long"> · Preview with sample content</span><span class="tpl-ribbon__short"> · Sample</span></p>
        <a class="tpl-ribbon__use" href="{{ $ribbon['use'] }}">{{ $ribbon['useLabel'] }}</a>
    </div>
@elseif ($preview)
    <div class="sf-preview" role="note">
        <span>Private preview of your draft. Visitors still see the published version.</span>
        @isset($editUrl)<a href="{{ $editUrl }}">Back to the editor</a>@endisset
    </div>
@endif

@if ($showAnnouncement)
    <div class="sf-announce">{{ $content['announcement_text'] }}</div>
@endif

<header class="sf-header {{ $centered ? 'sf-header--centered' : '' }}">
    <div class="wrap">
        @if ($isCreative)
            <button class="sf-menu-btn tpl-menu-text" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu">Menu</button>
        @else
            <button class="sf-icon sf-menu-btn" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu" aria-label="Open menu"><x-icon name="menu" class="" /></button>
        @endif
        <a class="sf-brand" href="{{ $home ?: '#main' }}">@if ($logo)<img src="{{ $logo }}" alt="{{ $brand }}" height="40">@else<span>{{ $brand }}</span>@endif</a>
        @if ($content['show_sidebar'] ?? true)
            <nav class="sf-nav" aria-label="Main">
                <a href="{{ $home }}{{ $catalogueAnchor }}">{{ $catalogueLabel }}</a>
                @if ($showAbout)<a href="{{ $home }}#about">{{ $aboutLabel }}</a>@endif
                @if ($showContact)<a href="{{ $home }}#contact">Contact</a>@endif
            </nav>
        @endif
        @if ($isStore || $showCta)
        <div class="sf-tools">
            @if ($isStore)
                <a class="sf-icon" href="{{ $home }}#shop-search" aria-label="Search products"><x-icon name="search" class="" /></a>
                <a class="sf-icon" href="{{ $preview || $templateDemo ? '#' : route('storefront.account') }}" aria-label="{{ $shopper ? 'Your account' : 'Sign in' }}"><x-icon name="user" class="" /></a>
                <a class="sf-icon" href="{{ $preview || $templateDemo ? '#' : route('storefront.cart') }}" aria-label="Cart, {{ $cartCount }} {{ \Illuminate\Support\Str::plural('item', $cartCount) }}"><x-icon name="bag" class="" />@if ($cartCount > 0)<span class="badge">{{ $cartCount }}</span>@endif</a>
            @else
                <a class="sf-btn tpl-cta" href="{{ $home }}#contact"><span class="tpl-cta__long">Start a project</span><span class="tpl-cta__short">Contact</span></a>
            @endif
        </div>
        @endif
    </div>
</header>
<div class="sf-drawer" id="sf-menu" hidden>
    <div class="sf-drawer__scrim" data-sf-close></div>
    <div class="sf-drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
        <div class="sf-drawer__head"><strong>{{ $brand }}</strong><button class="sf-icon" type="button" data-sf-close aria-label="Close menu"><x-icon name="close" class="" /></button></div>
        <nav aria-label="Mobile">
            <a href="{{ $home }}{{ $catalogueAnchor }}">{{ $catalogueLabel }}</a>
            @if ($showAbout)<a href="{{ $home }}#about">{{ $aboutLabel }}</a>@endif
            @if ($showContact)<a href="{{ $home }}#contact">Contact</a>@endif
            @if ($isStore && ! $preview && ! $templateDemo)
                <a href="{{ route('storefront.account') }}">{{ $shopper ? 'Your account' : 'Sign in' }}</a>
                <a href="{{ route('storefront.cart') }}">Cart ({{ $cartCount }})</a>
            @endif
        </nav>
    </div>
</div>

<main id="main">
@yield('content')
</main>

<footer class="sf-footer">
    <div class="wrap">
        <div>
            <p class="sf-footer__brand">{{ $brand }}</p>
            @if (filled($content['footer_text'] ?? null))<p class="sf-footer__meta" style="margin-top:10px">{{ $content['footer_text'] }}</p>@endif
        </div>
        <nav aria-label="Footer">
            <a href="{{ $home }}{{ $catalogueAnchor }}">{{ $catalogueLabel }}</a>
            @if ($showAbout)<a href="{{ $home }}#about">{{ $aboutLabel }}</a>@endif
            @if ($showContact)<a href="{{ $home }}#contact">Contact</a>@endif
            @if ($isStore && ! $preview && ! $templateDemo)<a href="{{ route('storefront.account') }}">Account</a>@endif
            <span class="sf-footer__meta">Made with {{ config('platform.name') }}</span>
        </nav>
    </div>
</footer>
@stack('scripts')
</body>
</html>
