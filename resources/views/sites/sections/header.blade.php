{{--
    Site header (site-wide): logo or name, the header menu (one level of children as a disclosure
    dropdown on desktop, nested in the drawer on phones), store icons, an optional button.
    On stores, a menu item that links to a category with sub-categories opens a mega menu on
    desktop (its sub-categories as columns, their own sub-categories as links, the category
    picture) and an accordion in the phone drawer (design/pages/store-mega-menu.html); both are
    disclosures that open with Enter or Space and close with Escape.
    Shared by the layout before this renders: $sfCart ['count', 'shopper'] and $sfCurrentUrl.
    data-sf-autohide: storefront.js slides the header away while scrolling down and back on the way up.
    data-sf-over: when the page starts with a full-bleed picture (a section marked data-sf-bleed),
    storefront.js lays the header over it in white until the visitor scrolls past the top.
    Layout storebar (stores): a search box between the logo and the icons, then a coloured bar with
    "All categories" ($data['categories'], a disclosure like the menu dropdowns), the menu and a
    support phone. data-sf-shrink: storefront.js tightens the top row once the visitor scrolls.
    Layout split: on a computer the menu is cut in two, the first half before the logo and the rest
    after it (the phone drawer keeps the whole menu).
--}}
@php
    use App\Site\Catalogue\StoreMenu;
    use App\Site\Sections\SectionView as V;
    use Illuminate\Support\Str;

    $t = V::tpl($ctx);
    $isStore = $ctx->isStore();
    $brand = trim((string) $settings['brand']) !== '' ? trim((string) $settings['brand']) : (string) $ctx->site->store_name;
    $logo = $ctx->image($settings['logo']);
    $home = $ctx->theme['_home'] ?? $ctx->pageUrl('');
    $items = $settings['show_menu'] ? StoreMenu::header($ctx, $sfCurrentUrl ?? null) : [];
    $cart = $sfCart ?? ['count' => 0, 'shopper' => null];
    $count = (int) ($cart['count'] ?? 0);
    $signedIn = ! empty($cart['shopper']);
    $inert = $ctx->demo || $ctx->editing || $ctx->preview;
    $canBuy = app(\App\Services\ToolSwitches::class)->on('orders.checkout'); // Platform → Sidebar & tools
    $cartUrl = $inert ? '#' : $ctx->pageUrl('cart');
    $accountUrl = $inert ? '#' : $ctx->pageUrl('account');
    $search = $isStore ? $ctx->href($settings['search_link']) : null;
    $ctaHref = filled($settings['cta_label']) ? $ctx->href($settings['cta_link']) : null;
    $ctaShort = $ctaHref && mb_strlen((string) $settings['cta_label']) <= 12;
    $hasDrawer = $items !== [] || $isStore || $ctaHref;
    $storebar = $isStore && $settings['layout'] === 'storebar';
    $categories = $storebar ? ($data['categories'] ?? []) : [];
    $searchAction = $inert ? '#' : $ctx->pageUrl('search');
    $hint = trim((string) ($settings['search_hint'] ?? '')) !== '' ? trim((string) $settings['search_hint']) : 'Search products';
    $supportTel = $storebar ? V::tel($settings['support_phone'] ?? '') : null;
    $location = trim((string) ($settings['location_label'] ?? ''));
    $barClass = V::background(($settings['bar_color'] ?? '') !== '' ? $settings['bar_color'] : 'accent');
    $split = ! $storebar && $settings['layout'] === 'split' && count($items) > 1;
    $allItems = $items;
    $half = (int) ceil(count($items) / 2);
@endphp
<header class="sf-header sf-sec-header{{ $settings['layout'] === 'centered' ? ' sf-header--centered' : '' }}{{ $split ? ' sf-header--split' : '' }}{{ ! $storebar && ! empty($settings['floating']) ? ' sf-header--pill' : '' }}{{ $storebar ? ' sf-header--storebar' : '' }}{{ $settings['sticky'] ? '' : ' sf-header--static' }}"@if ($storebar && $settings['sticky']) data-sf-shrink @endif @if ($settings['sticky'] && ($settings['hide_on_scroll'] ?? false)) data-sf-autohide @endif @if ($settings['transparent'] ?? false) data-sf-over @endif>
    <div class="wrap">
        @if ($hasDrawer)
            @if ($t === 'creative')
                <button class="sf-menu-btn tpl-menu-text" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu">Menu</button>
            @else
                <button class="sf-icon sf-menu-btn" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu" aria-label="Open menu"><x-icon name="menu" class="" /></button>
            @endif
        @endif
        @if ($split)
            @include('sites.sections.partials.header-nav', ['items' => array_slice($allItems, 0, $half, true), 'navClass' => 'sf-nav--start', 'navLabel' => 'Main'])
        @endif
        <a class="sf-brand" href="{{ $home }}"{!! $logo ? '' : $ctx->edit('logo') !!}>@if ($logo)<img src="{{ $logo['url'] }}"@if (($logo['srcset'] ?? '') !== '') srcset="{{ $logo['srcset'] }}" sizes="240px"@endif alt="{{ $brand }}" width="{{ $logo['width'] ?? 160 }}" height="{{ $logo['height'] ?? 40 }}" style="--logo-h:{{ (int) $settings['logo_height'] }}px"{!! $ctx->edit('logo') !!}>@else<span{!! $ctx->edit('brand') !!}>{{ $brand }}</span>@endif</a>
        @if ($location !== '')
            @php($locHref = $ctx->href($settings['location_link'] ?? null))
            <{{ $locHref ? 'a' : 'p' }} class="sf-header__loc"@if ($locHref) href="{{ $locHref }}"@endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.1-7-11.5a7 7 0 0 1 14 0C19 14.9 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg><span><small>Location</small><span{!! $ctx->edit('location_label') !!}>{{ $location }}</span></span></{{ $locHref ? 'a' : 'p' }}>
        @endif
        @if ($split)
            @include('sites.sections.partials.header-nav', ['items' => array_slice($allItems, $half, null, true), 'navClass' => 'sf-nav--end', 'navLabel' => 'More'])
        @elseif (! $storebar)
            @include('sites.sections.partials.header-nav')
        @endif
        @if ($storebar)
            <form class="sf-header__search" role="search" method="get" action="{{ $searchAction }}">
                <label class="sr-only" for="sf-header-q">Search products</label>
                <input id="sf-header-q" type="search" name="q" placeholder="{{ $hint }}" autocomplete="off" maxlength="100"{!! $ctx->edit('search_hint') !!}>
                <button class="sf-btn" type="submit"><x-icon name="search" class="" /><span class="sf-header__search-label">Search</span></button>
            </form>
        @endif
        @if ($isStore || $ctaHref)
            <div class="sf-tools">
                @if ($isStore)
                    @if ($search && ! $storebar)<a class="sf-icon" href="{{ $search }}" aria-label="Search products"><x-icon name="search" class="" /></a>@endif
                    <a class="sf-icon" href="{{ $accountUrl }}" aria-label="{{ $signedIn ? 'Your account' : 'Sign in' }}"><x-icon name="user" class="" /></a>
                    @if ($canBuy)
                    <a class="sf-icon" href="{{ $cartUrl }}" aria-label="Cart, {{ $count }} {{ Str::plural('item', $count) }}"><x-icon name="bag" class="" />@if ($count > 0)<span class="badge">{{ $count }}</span>@endif</a>
                    @endif
                @endif
                @if ($ctaHref)
                    <a class="sf-btn tpl-cta{{ $ctaShort ? '' : ' sf-cta--wide' }}" href="{{ $ctaHref }}"><span{!! $ctx->edit('cta_label') !!}>{{ $settings['cta_label'] }}</span></a>
                @endif
            </div>
        @endif
    </div>
    @if ($storebar)
        <div class="sf-header__bar {{ $barClass }}">
            <div class="wrap">
                @if ($categories !== [])
                    <div class="sf-menu__item sf-catmenu">
                        <button class="sf-catmenu__btn" type="button" aria-expanded="false" aria-controls="sf-catmenu" data-sf-sub><x-icon name="menu" class="" /><span>All categories</span><x-icon name="chevron-down" class="" /></button>
                        <ul class="sf-sub sf-catmenu__list" id="sf-catmenu" role="list">
                            @foreach ($categories as $cat)
                                <li><a href="{{ $cat['url'] }}">@if ($cat['image'])<img src="{{ $cat['image']['url'] }}" alt="" width="32" height="32" loading="lazy">@else<span class="sf-catmenu__dot" aria-hidden="true">{{ mb_strtoupper(mb_substr($cat['label'], 0, 1)) }}</span>@endif<span>{{ $cat['label'] }}</span></a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @include('sites.sections.partials.header-nav')
                @if (filled($settings['support_label'] ?? '') || $supportTel)
                    <p class="sf-header__support">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 13v-1a8 8 0 0 1 16 0v1"/><path d="M4 13h3v6H5a1 1 0 0 1-1-1v-5zM20 13h-3v6h2a1 1 0 0 0 1-1v-5z"/><path d="M17 19c0 1.5-2 2-5 2"/></svg>
                        <span>@if (filled($settings['support_label'] ?? ''))<span class="sf-header__support-label"{!! $ctx->edit('support_label') !!}>{{ $settings['support_label'] }}</span>@endif @if ($supportTel)<a href="{{ $supportTel }}"{!! $ctx->edit('support_phone') !!}>{{ $settings['support_phone'] }}</a>@endif</span>
                    </p>
                @endif
            </div>
        </div>
    @endif
</header>
@if ($hasDrawer)
    <div class="sf-drawer" id="sf-menu" hidden>
        <div class="sf-drawer__scrim" data-sf-close></div>
        <div class="sf-drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
            <div class="sf-drawer__head"><strong>{{ $brand }}</strong><button class="sf-icon" type="button" data-sf-close aria-label="Close menu"><x-icon name="close" class="" /></button></div>
            <nav aria-label="Mobile">
                @foreach ($items as $item)
                    @if ($item['mega'])
                        <details class="cat-acc"@if ($item['current']) open @endif>
                            <summary>{{ $item['label'] }}</summary>
                            <div class="cat-acc__body">
                                <a class="cat-acc__all" href="{{ $item['href'] }}"@if (rtrim((string) $item['href'], '/') === rtrim((string) ($sfCurrentUrl ?? ''), '/')) aria-current="page"@endif>{{ $item['mega']['all'] }}</a>
                                @foreach ($item['mega']['columns'] as $column)
                                    @if ($column['links'] !== [])
                                        <details class="cat-acc cat-acc--sub"@if ($column['current'] || in_array(true, array_column($column['links'], 'current'), true)) open @endif>
                                            <summary>{{ $column['label'] }}</summary>
                                            <div class="cat-acc__body">
                                                <a class="cat-acc__all" href="{{ $column['href'] }}"@if ($column['current']) aria-current="page"@endif>All {{ mb_strtolower($column['label']) }}</a>
                                                @foreach ($column['links'] as $link)<a href="{{ $link['href'] }}"@if ($link['current']) aria-current="page"@endif>{{ $link['label'] }}</a>@endforeach
                                            </div>
                                        </details>
                                    @else
                                        <a href="{{ $column['href'] }}"@if ($column['current']) aria-current="page"@endif>{{ $column['label'] }}</a>
                                    @endif
                                @endforeach
                            </div>
                        </details>
                        @continue
                    @endif
                    @if ($item['href'])
                        <a href="{{ $item['href'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a>
                    @else
                        <p class="sf-drawer__group">{{ $item['label'] }}</p>
                    @endif
                    @if ($item['children'])
                        <div class="sf-drawer__sub">
                            @foreach ($item['children'] as $child)
                                <a href="{{ $child['href'] }}"@if ($child['current']) aria-current="page"@endif>{{ $child['label'] }}</a>
                            @endforeach
                        </div>
                    @endif
                @endforeach
                @if ($categories !== [])
                    <p class="sf-drawer__group">All categories</p>
                    <div class="sf-drawer__sub">
                        @foreach ($categories as $cat)<a href="{{ $cat['url'] }}">{{ $cat['label'] }}</a>@endforeach
                    </div>
                @endif
                @if ($isStore && ! $inert)
                    <a href="{{ $accountUrl }}">{{ $signedIn ? 'Your account' : 'Sign in' }}</a>
                    @if ($canBuy)<a href="{{ $cartUrl }}">Cart ({{ $count }})</a>@endif
                @endif
            </nav>
            @if ($ctaHref)<a class="sf-btn sf-btn--block sf-drawer__cta" href="{{ $ctaHref }}">{{ $settings['cta_label'] }}</a>@endif
        </div>
    </div>
@endif
