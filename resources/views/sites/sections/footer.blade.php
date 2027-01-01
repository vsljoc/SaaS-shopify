{{--
    Site footer (site-wide): name and text, the footer menu, email, phone and social links, the
    small print and "Made with {platform}". One markup; each template arranges it in CSS
    (modern: columns; editorial: a centred masthead; business: three columns and a base line;
    creative: the name as a signature across the page).
    Layout `columns`: logo (or name) and text, then headed columns: the footer menu, up to three
    link columns (blocks `column`), the store's top categories ($data['categories']) and contact
    with round social icons and the address.
    Every layout: a WhatsApp chat button (`whatsapp`, pulsing gently except in the editor and with
    reduced motion) and a "back to top" button (`back_to_top`) fixed in the bottom corner.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $t = V::tpl($ctx);
    $columns = ($settings['layout'] ?? 'auto') === 'columns';
    $brand = trim((string) $settings['heading']) !== '' ? trim((string) $settings['heading']) : V::brand($ctx);
    $logo = $columns ? $ctx->image($settings['logo'] ?? null) : null;
    $items = $settings['show_menu'] ? V::menu($ctx, 'footer', $sfCurrentUrl ?? null) : [];
    if ($ctx->isStore() && ! ($ctx->demo || $ctx->editing || $ctx->preview)) {
        $items[] = ['label' => 'Your account', 'href' => $ctx->pageUrl('account'), 'current' => false, 'children' => []];
    }
    // Terms, privacy, refunds, delivery and contact, once the owner entered who runs the site.
    if (! ($ctx->demo || $ctx->editing || $ctx->preview)) {
        foreach (app(\App\Services\SiteBusiness::class)->pages() as $slug => $label) {
            if (! in_array($ctx->pageUrl($slug), array_column($items, 'href'), true)) {
                $items[] = ['label' => $label, 'href' => $ctx->pageUrl($slug), 'current' => false, 'children' => []];
            }
        }
    }
    $email = V::email($settings['email']);
    $tel = V::tel($settings['phone']);
    $networks = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'x' => 'X', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'whatsapp' => 'WhatsApp', 'behance' => 'Behance', 'dribbble' => 'Dribbble'];
    $social = [];
    $linkColumns = [];
    foreach ($blocks as $i => $block) {
        $type = $block['type'] ?? 'social';
        $b = $block['settings'] ?? [];
        if ($type === 'column') {
            $links = [];
            for ($n = 1; $n <= 6; $n++) {
                $label = trim((string) ($b['label_'.$n] ?? ''));
                $href = $label !== '' ? $ctx->href($b['link_'.$n] ?? null) : null;
                if ($href) {
                    $links[] = ['label' => $label, 'href' => $href];
                }
            }
            if ($links !== []) {
                $linkColumns[] = ['heading' => trim((string) ($b['heading'] ?? '')), 'links' => $links, 'index' => $i];
            }

            continue;
        }
        $href = $ctx->href($b['link'] ?? null);
        $network = (string) ($b['network'] ?? '');
        if ($href && isset($networks[$network])) {
            $social[] = ['label' => $networks[$network], 'href' => $href, 'network' => $network];
        }
    }
    $categories = $data['categories'] ?? [];
    // A plan or an add-on can take our name off.
    $madeWith = $ctx->demo || ! $ctx->site->workspace_id || ! app(\App\Services\Billing\PlanLimits::class)->grants($ctx->site->workspace_id, 'branding.remove');
    $address = trim((string) ($settings['address'] ?? ''));
    $fine = trim((string) $settings['fine_print']) !== '' ? trim((string) $settings['fine_print']) : '© '.date('Y').' '.$brand;
    $wa = preg_replace('/\D+/', '', (string) ($settings['whatsapp'] ?? ''));
    $waHref = strlen((string) $wa) >= 8 ? 'https://wa.me/'.$wa.(filled($settings['whatsapp_message'] ?? '') ? '?text='.rawurlencode((string) $settings['whatsapp_message']) : '') : null;
    $menuHeading = trim((string) ($settings['menu_heading'] ?? '')) !== '' ? trim((string) $settings['menu_heading']) : 'Pages';
    $catHeading = trim((string) ($settings['categories_heading'] ?? '')) !== '' ? trim((string) $settings['categories_heading']) : 'Shop by category';
    $colCount = max(1, ($items !== [] ? 1 : 0) + ($categories !== [] ? 1 : 0) + count($linkColumns) + ($email || $tel || $social || $address !== '' ? 1 : 0));
@endphp
@if ($columns)
<footer class="sf-footer sf-sec-footer sf-foot sf-foot--columns" style="--foot-cols:{{ $colCount }}">
    <div class="wrap">
        <div class="sf-foot__id">
            @if ($logo)
                <img class="sf-foot__logo" src="{{ $logo['url'] }}"@if (($logo['srcset'] ?? '') !== '') srcset="{{ $logo['srcset'] }}" sizes="240px"@endif alt="{{ $brand }}" width="{{ $logo['width'] ?? 200 }}" height="{{ $logo['height'] ?? 60 }}" loading="lazy"{!! $ctx->edit('logo') !!}>
            @else
                <p class="sf-footer__brand"{!! trim((string) $settings['heading']) !== '' ? $ctx->edit('heading') : '' !!}>{{ $brand }}</p>
            @endif
            @if (filled($settings['text']))<p class="sf-footer__meta sf-foot__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
            @include('sites.sections.partials.app-badges')
        </div>
        @if ($items !== [])
            <nav class="sf-foot__col" aria-labelledby="sf-foot-pages">
                <h2 class="sf-foot__head" id="sf-foot-pages"{!! $ctx->edit('menu_heading') !!}>{{ $menuHeading }}</h2>
                <ul role="list">
                    @foreach ($items as $item)
                        @if ($item['href'])<li><a href="{{ $item['href'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a></li>@endif
                    @endforeach
                </ul>
            </nav>
        @endif
        @if ($categories !== [])
            <nav class="sf-foot__col" aria-labelledby="sf-foot-cats">
                <h2 class="sf-foot__head" id="sf-foot-cats"{!! $ctx->edit('categories_heading') !!}>{{ $catHeading }}</h2>
                <ul role="list">@foreach ($categories as $cat)<li><a href="{{ $cat['url'] }}">{{ $cat['label'] }}</a></li>@endforeach</ul>
            </nav>
        @endif
        @foreach ($linkColumns as $c => $column)
            <nav class="sf-foot__col" @if ($column['heading'] !== '') aria-labelledby="sf-foot-col-{{ $c }}" @else aria-label="Links" @endif>
                @if ($column['heading'] !== '')<h2 class="sf-foot__head" id="sf-foot-col-{{ $c }}"{!! $ctx->edit('heading', $column['index']) !!}>{{ $column['heading'] }}</h2>@endif
                <ul role="list">@foreach ($column['links'] as $link)<li><a href="{{ $link['href'] }}">{{ $link['label'] }}</a></li>@endforeach</ul>
            </nav>
        @endforeach
        @if ($email || $tel || $social || $address !== '')
            <div class="sf-foot__col sf-foot__reach">
                <h2 class="sf-foot__head">Get in touch</h2>
                @if ($social)
                    <ul class="sf-foot__social" role="list">
                        @foreach ($social as $link)<li><a href="{{ $link['href'] }}" rel="noopener me" aria-label="{{ $link['label'] }}">@include('sites.sections.partials.social-icon', ['network' => $link['network']])</a></li>@endforeach
                    </ul>
                @endif
                <ul role="list">
                    @if ($tel)<li><a href="{{ $tel }}"{!! $ctx->edit('phone') !!}>{{ $settings['phone'] }}</a></li>@endif
                    @if ($email)<li><a href="mailto:{{ $email }}"{!! $ctx->edit('email') !!}>{{ $email }}</a></li>@endif
                </ul>
                @if ($address !== '')<address class="sf-foot__address sf-pre"{!! $ctx->edit('address') !!}>{{ $address }}</address>@endif
            </div>
        @endif
        <div class="sf-foot__base sf-footer__meta">
            <p{!! trim((string) $settings['fine_print']) !== '' ? $ctx->edit('fine_print') : '' !!}>{{ $fine }}</p>
            @if ($madeWith)<p>Made with {{ config('platform.name') }}</p>@endif
        </div>
    </div>
</footer>
@else
<footer class="sf-footer sf-sec-footer sf-foot">
    <div class="wrap">
        <div class="sf-foot__id">
            <p class="sf-footer__brand"{!! trim((string) $settings['heading']) !== '' ? $ctx->edit('heading') : '' !!}>{{ $brand }}</p>
            @if (filled($settings['text']))<p class="sf-footer__meta sf-foot__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
            @include('sites.sections.partials.app-badges')
            @if ($address !== '')<address class="sf-footer__meta sf-foot__address sf-pre"{!! $ctx->edit('address') !!}>{{ $address }}</address>@endif
        </div>
        @if ($items !== [])
            <nav class="sf-foot__nav" aria-labelledby="sf-foot-pages">
                <h2 class="sf-foot__label" id="sf-foot-pages">Pages</h2>
                <ul role="list">
                    @foreach ($items as $item)
                        @if ($item['href'])<li><a href="{{ $item['href'] }}"@if ($item['current']) aria-current="page"@endif>{{ $item['label'] }}</a></li>@endif
                    @endforeach
                </ul>
            </nav>
        @endif
        @if ($email || $tel || $social)
            <div class="sf-foot__contact">
                <h2 class="sf-foot__label">Contact</h2>
                <ul role="list">
                    @if ($email)<li><a href="mailto:{{ $email }}"{!! $ctx->edit('email') !!}>{{ $email }}</a></li>@endif
                    @if ($tel)<li><a href="{{ $tel }}"{!! $ctx->edit('phone') !!}>{{ $settings['phone'] }}</a></li>@endif
                    @foreach ($social as $link)
                        <li><a href="{{ $link['href'] }}" rel="noopener me">{{ $link['label'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="sf-foot__base sf-footer__meta">
            <p{!! trim((string) $settings['fine_print']) !== '' ? $ctx->edit('fine_print') : '' !!}>{{ $fine }}</p>
            @if ($madeWith)<p>Made with {{ config('platform.name') }}</p>@endif
        </div>
    </div>
</footer>
@endif
@if ($waHref || ($settings['back_to_top'] ?? false))
    <div class="sf-float-btns">
        @if ($settings['back_to_top'] ?? false)<a class="sf-float-btn sf-float-btn--top" href="#top" data-sf-to-top aria-label="Back to top"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg></a>@endif
        @if ($waHref)<a class="sf-float-btn sf-float-btn--wa" href="{{ $ctx->editing ? '#' : $waHref }}" target="_blank" rel="noopener" aria-label="Chat with us on WhatsApp">@include('sites.sections.partials.whatsapp-glyph')</a>@endif
    </div>
@endif
