{{--
    Shell for every tenant site page (builder pages, product, project, cart, checkout, account, 404).

    New views pass $ctx (App\Site\Sections\RenderContext): the announcement, header and footer are
    the theme's global sections drawn by App\Site\Sections\Renderer::global() with the menus in
    $ctx->theme['menus']. Optional: $page (array: title, slug, kind, seo_title, seo_description),
    $ribbon (template demo actions), $editUrl (draft preview "Back to the editor"), $currentUrl
    (the href that menu links to this page carry, when it is not $ctx->pageUrl($page['slug']),
    e.g. in previews; marks the menu item with aria-current).

    Views that still pass the old $site, $content and $template (and $preview, $templateDemo) keep
    working: LegacyContext builds the same theme from that content.

    $cartCount and $shopper come from App\View\Composers\StorefrontComposer.
--}}
@php
    $legacy = ! isset($ctx);
    if ($legacy) {
        $ctx = \App\Site\Sections\LegacyContext::make($site, $content ?? [], $template, (bool) ($preview ?? false), (bool) ($templateDemo ?? false));
    }
    // Optional $noindex (filtered or sorted listings, search) keeps the page out of search engines.
    $theme = $ctx->theme;
    $manifest = $ctx->template;
    $renderer = app(\App\Site\Sections\Renderer::class);
    $brand = \App\Site\Sections\SectionView::brand($ctx);
    $accent = \App\Site\TemplateRegistry::ACCENTS[$theme['accent_token'] ?? ''] ?? ($manifest['theme']['accent'] ?? '#075b50');
    $page = isset($page) && is_array($page) ? $page : null;

    // Document title: the page's own SEO title, else "Section title · Site", else the site title.
    $seo = is_array($theme['seo'] ?? null) ? $theme['seo'] : [];
    $siteTitle = filled($seo['title'] ?? null) ? $seo['title'] : $brand;
    if (filled($page['seo_title'] ?? null)) {
        $docTitle = $page['seo_title'];
    } elseif ($__env->hasSection('title')) {
        $docTitle = trim($__env->yieldContent('title')).' · '.$brand;
    } elseif ($page && ($page['kind'] ?? 'page') !== 'home' && filled($page['title'] ?? null)) {
        $docTitle = $page['title'].' · '.$brand;
    } else {
        $docTitle = $siteTitle;
    }
    $description = trim($__env->yieldContent('description'));
    if ($description === '') {
        $description = (string) ($page['seo_description'] ?? '') ?: (string) ($seo['description'] ?? '');
    }
    $private = $ctx->preview || $ctx->demo || $ctx->editing;
    $customCodeEnabled = ! $private && request()->routeIs(
        'public.home', 'public.page', 'tenant.shop', 'tenant.shop.category',
        'tenant.collections.show', 'tenant.products.show', 'tenant.projects.show'
    );
    $customCode = $customCodeEnabled
        ? app(\App\Repositories\SiteCustomCodeRepository::class)->published($ctx->site, $page['id'] ?? null)
        : ['html' => '', 'css' => '', 'js' => ''];

    // The site's booking button and chatbot (Booking & chat). Nobody books halfway through paying.
    $widgets = $private ? ['button' => null, 'chat' => null] : app(\App\Services\SiteConnections::class)->widgets($ctx->site);
    if (request()->routeIs('storefront.cart', 'storefront.checkout')) {
        $widgets['button'] = null;
    }

    // Colours and fonts: template palette, then the owner's site style (design/notes/STYLE.md §4).
    $siteStyle = \App\Site\Sections\SectionStyle::siteAttributes(is_array($theme['style'] ?? null) ? $theme['style'] : []);
    $bodyVars = ['--accent' => $accent];
    if ($manifest['palette_custom'] ?? false) {
        $bodyVars += ['--canvas' => $manifest['theme']['canvas'], '--ink' => $manifest['theme']['ink'], '--surface' => $manifest['theme']['surface']];
    }
    $bodyVars = array_merge($bodyVars, $siteStyle['vars']);
    $bodyClasses = array_merge($ctx->editing ? ['is-editing'] : [], $siteStyle['classes'],
        $widgets['button'] ? ['has-book-'.$widgets['button']['side']] : [], $widgets['chat'] ? ['has-chat-'.$widgets['chat']['side']] : []);
    // Fonts chosen in styles: the site style, the page's sections (rendered before this layout)
    // and the header, announcement and footer.
    $fontKeys = array_merge($siteStyle['fonts'], \App\Site\Sections\Renderer::usedFonts());
    foreach (['announcement', 'header', 'footer'] as $globalKey) {
        foreach (['heading_font', 'body_font'] as $fontKey) {
            $font = $theme['sections'][$globalKey]['style']['type'][$fontKey] ?? null;
            if (is_string($font)) {
                $fontKeys[] = $font;
            }
        }
    }
    $styleFontsUrl = \App\Site\Fonts::url($fontKeys);

    // Shared with the header and footer views, which the Renderer draws outside this view's scope.
    view()->share([
        'sfCart' => ['count' => (int) ($cartCount ?? 0), 'shopper' => $shopper ?? null],
        'sfCurrentUrl' => isset($currentUrl) && is_string($currentUrl) ? $currentUrl : ($page ? $ctx->pageUrl((string) ($page['slug'] ?? '')) : null),
    ]);
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $docTitle }}</title>
@if ($description !== '')<meta name="description" content="{{ $description }}">@endif
@if ($private)<meta name="robots" content="noindex,nofollow">@elseif ($noindex ?? false)<meta name="robots" content="noindex,follow">@endif
@if (! $private && ! ($noindex ?? false))
@include('partials.site-seo', ['docTitle' => $docTitle, 'description' => $description, 'brand' => $brand, 'isHome' => ($page['kind'] ?? null) === 'home', 'pageHtml' => $__env->yieldContent('content')])
@endif
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="{{ $manifest['fonts'] }}" rel="stylesheet">
@if ($styleFontsUrl)<link href="{{ $styleFontsUrl }}" rel="stylesheet">
@endif
@vite(['resources/css/storefront.css', 'resources/js/storefront.js'])
@if ($ctx->isStore())
@vite('resources/js/storefront-catalogue.js')
@endif
@if ($ctx->editing)
@vite('resources/js/editor-frame.js')
@endif
@if ($customCode['css'] !== '')<link rel="stylesheet" href="{{ route('public.custom-code', ['kind' => 'css', 'pageId' => $page['id'] ?? null]) }}">@endif
</head>
<body data-template="{{ $manifest['style'] ?? $manifest['key'] }}"@if ($bodyClasses !== []) class="{{ implode(' ', $bodyClasses) }}"@endif style="{{ \App\Site\Sections\SectionStyle::inline($bodyVars) }}">
<a class="skip-link" href="#main">Skip to content</a>

@if ($ctx->demo)
    @php($ribbon = $ribbon ?? ['back' => route('dashboard'), 'backLabel' => 'Back', 'use' => route($ctx->isStore() ? 'makecommerce' : 'makewebsite', ['template' => $manifest['key']]), 'useLabel' => 'Use this template'])
    <div class="sf-preview tpl-ribbon" role="region" aria-label="Template preview">
        <a class="tpl-ribbon__back" href="{{ $ribbon['back'] }}"><x-icon name="arrow-left" class="tpl-ribbon__icon" /><span class="tpl-ribbon__long">{{ $ribbon['backLabel'] }}</span><span class="tpl-ribbon__short">Back</span></a>
        <p class="tpl-ribbon__text"><strong>{{ $ribbon['name'] ?? $manifest['name'] }}</strong><span class="tpl-ribbon__long"> · Preview with sample content</span><span class="tpl-ribbon__short"> · Sample</span></p>
        @if ($ribbon['use'])<a class="tpl-ribbon__use" href="{{ $ribbon['use'] }}">{{ $ribbon['useLabel'] }}</a>@endif
    </div>
@elseif ($ctx->preview && ! $ctx->editing)
    <div class="sf-preview" role="note">
        <span>Private preview of your draft. Visitors still see the published version.</span>
        @isset($editUrl)<a href="{{ $editUrl }}">Back to the editor</a>@endisset
    </div>
@endif

{!! $renderer->global('announcement', is_array($theme['sections']['announcement'] ?? null) ? $theme['sections']['announcement'] : [], $ctx) !!}
{!! $renderer->global('header', is_array($theme['sections']['header'] ?? null) ? $theme['sections']['header'] : [], $ctx) !!}

<main id="main">
@yield('content')
</main>

{!! $renderer->global('footer', is_array($theme['sections']['footer'] ?? null) ? $theme['sections']['footer'] : [], $ctx) !!}
@if ($widgets['button'])
<a class="sf-book-btn sf-book-btn--{{ $widgets['button']['side'] }}" href="{{ $widgets['button']['url'] }}"><x-icon name="calendar" class="sf-book-btn__icon" />{{ $widgets['button']['label'] }}</a>
@endif
@if ($widgets['chat'])
<script async src="{{ $widgets['chat']['src'] }}" data-chatbot="{{ $widgets['chat']['id'] }}" data-position="{{ $widgets['chat']['side'] }}"></script>
@endif
{!! $customCode['html'] !!}
@if ($customCode['js'] !== '')<script defer src="{{ route('public.custom-code', ['kind' => 'js', 'pageId' => $page['id'] ?? null]) }}"></script>@endif
@stack('scripts')
</body>
</html>
