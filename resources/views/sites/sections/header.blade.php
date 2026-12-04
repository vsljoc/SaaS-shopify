{{--
    Site header (site-wide): logo or name, the header menu (one level of children as a disclosure
    dropdown on desktop, nested in the drawer on phones), store icons, an optional button.
    Shared by the layout before this renders: $sfCart ['count', 'shopper'] and $sfCurrentUrl.
--}}
@php
    use App\Site\Sections\SectionView as V;
    use Illuminate\Support\Str;

    $t = V::tpl($ctx);
    $isStore = $ctx->isStore();
    $brand = trim((string) $settings['brand']) !== '' ? trim((string) $settings['brand']) : (string) $ctx->site->store_name;
    $logo = $ctx->image($settings['logo']);
    $home = $ctx->theme['_home'] ?? $ctx->pageUrl('');
    $items = $settings['show_menu'] ? V::menu($ctx, 'header', $sfCurrentUrl ?? null) : [];
    $cart = $sfCart ?? ['count' => 0, 'shopper' => null];
    $count = (int) ($cart['count'] ?? 0);
    $signedIn = ! empty($cart['shopper']);
    $inert = $ctx->demo || $ctx->editing || $ctx->preview;
    $cartUrl = $inert ? '#' : $ctx->pageUrl('cart');
    $accountUrl = $inert ? '#' : $ctx->pageUrl('account');
    $search = $isStore ? $ctx->href($settings['search_link']) : null;
    $ctaHref = filled($settings['cta_label']) ? $ctx->href($settings['cta_link']) : null;
    $ctaShort = $ctaHref && mb_strlen((string) $settings['cta_label']) <= 12;
    $hasDrawer = $items !== [] || $isStore || $ctaHref;
@endphp
<header class="sf-header sf-sec-header{{ $settings['layout'] === 'centered' ? ' sf-header--centered' : '' }}{{ $settings['sticky'] ? '' : ' sf-header--static' }}">
    <div class="wrap">
        @if ($hasDrawer)
            @if ($t === 'creative')
                <button class="sf-menu-btn tpl-menu-text" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu">Menu</button>
            @else
                <button class="sf-icon sf-menu-btn" type="button" data-sf-open="sf-menu" aria-expanded="false" aria-controls="sf-menu" aria-label="Open menu"><x-icon name="menu" class="" /></button>
            @endif
        @endif
        <a class="sf-brand" href="{{ $home }}"{!! $logo ? '' : $ctx->edit('logo') !!}>@if ($logo)<img src="{{ $logo['url'] }}"@if (($logo['srcset'] ?? '') !== '') srcset="{{ $logo['srcset'] }}" sizes="240px"@endif alt="{{ $brand }}" width="{{ $logo['width'] ?? 160 }}" height="{{ $logo['height'] ?? 40 }}" style="--logo-h:{{ (int) $settings['logo_height'] }}px"{!! $ctx->edit('logo') !!}>@else<span{!! $ctx->edit('brand') !!}>{{ $brand }}</span>@endif</a>
        @if ($items !== [])
            <nav class="sf-nav" aria-label="Main">
                <ul class="sf-menu" role="list">
                    @foreach ($items as $n => $item)
                        <li class="sf-menu__item{{ $item['children'] ? ' sf-menu__item--parent' : '' }}">
                            @if ($item['children'])
                                @if ($item['href'])
                                    <a href="{{ $item['href'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a>
                                    <button class="sf-menu__toggle" type="button" aria-expanded="false" aria-controls="sf-sub-{{ $n }}" data-sf-sub><span class="sr-only">More in {{ $item['label'] }}</span><x-icon name="chevron-down" class="" /></button>
                                @else
                                    <button class="sf-menu__toggle sf-menu__toggle--label" type="button" aria-expanded="false" aria-controls="sf-sub-{{ $n }}" data-sf-sub>{{ $item['label'] }}<x-icon name="chevron-down" class="" /></button>
                                @endif
                                <ul class="sf-sub" id="sf-sub-{{ $n }}" role="list">
                                    @foreach ($item['children'] as $child)
                                        <li><a href="{{ $child['href'] }}"@if ($child['current']) aria-current="page"@endif>{{ $child['label'] }}</a></li>
                                    @endforeach
                                </ul>
                            @else
                                <a href="{{ $item['href'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
        @if ($isStore || $ctaHref)
            <div class="sf-tools">
                @if ($isStore)
                    @if ($search)<a class="sf-icon" href="{{ $search }}" aria-label="Search products"><x-icon name="search" class="" /></a>@endif
                    <a class="sf-icon" href="{{ $accountUrl }}" aria-label="{{ $signedIn ? 'Your account' : 'Sign in' }}"><x-icon name="user" class="" /></a>
                    <a class="sf-icon" href="{{ $cartUrl }}" aria-label="Cart, {{ $count }} {{ Str::plural('item', $count) }}"><x-icon name="bag" class="" />@if ($count > 0)<span class="badge">{{ $count }}</span>@endif</a>
                @endif
                @if ($ctaHref)
                    <a class="sf-btn tpl-cta{{ $ctaShort ? '' : ' sf-cta--wide' }}" href="{{ $ctaHref }}"><span{!! $ctx->edit('cta_label') !!}>{{ $settings['cta_label'] }}</span></a>
                @endif
            </div>
        @endif
    </div>
</header>
@if ($hasDrawer)
    <div class="sf-drawer" id="sf-menu" hidden>
        <div class="sf-drawer__scrim" data-sf-close></div>
        <div class="sf-drawer__panel" role="dialog" aria-modal="true" aria-label="Menu">
            <div class="sf-drawer__head"><strong>{{ $brand }}</strong><button class="sf-icon" type="button" data-sf-close aria-label="Close menu"><x-icon name="close" class="" /></button></div>
            <nav aria-label="Mobile">
                @foreach ($items as $item)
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
                @if ($isStore && ! $inert)
                    <a href="{{ $accountUrl }}">{{ $signedIn ? 'Your account' : 'Sign in' }}</a>
                    <a href="{{ $cartUrl }}">Cart ({{ $count }})</a>
                @endif
            </nav>
            @if ($ctaHref)<a class="sf-btn sf-btn--block sf-drawer__cta" href="{{ $ctaHref }}">{{ $settings['cta_label'] }}</a>@endif
        </div>
    </div>
@endif
