{{--
    Site footer (site-wide): name and text, the footer menu, email, phone and social links, the
    small print and "Made with {platform}". One markup; each template arranges it in CSS
    (modern: columns; editorial: a centred masthead; business: three columns and a base line;
    creative: the name as a signature across the page).
--}}
@php
    use App\Site\Sections\SectionView as V;

    $t = V::tpl($ctx);
    $brand = trim((string) $settings['heading']) !== '' ? trim((string) $settings['heading']) : V::brand($ctx);
    $items = $settings['show_menu'] ? V::menu($ctx, 'footer', $sfCurrentUrl ?? null) : [];
    if ($ctx->isStore() && ! ($ctx->demo || $ctx->editing || $ctx->preview)) {
        $items[] = ['label' => 'Your account', 'href' => $ctx->pageUrl('account'), 'current' => false, 'children' => []];
    }
    $email = V::email($settings['email']);
    $tel = V::tel($settings['phone']);
    $networks = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'x' => 'X', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'whatsapp' => 'WhatsApp', 'behance' => 'Behance', 'dribbble' => 'Dribbble'];
    $social = [];
    foreach ($blocks as $block) {
        $href = $ctx->href($block['settings']['link'] ?? null);
        $network = (string) ($block['settings']['network'] ?? '');
        if ($href && isset($networks[$network])) {
            $social[] = ['label' => $networks[$network], 'href' => $href];
        }
    }
    $fine = trim((string) $settings['fine_print']) !== '' ? trim((string) $settings['fine_print']) : '© '.date('Y').' '.$brand;
@endphp
<footer class="sf-footer sf-sec-footer sf-foot">
    <div class="wrap">
        <div class="sf-foot__id">
            <p class="sf-footer__brand"{!! trim((string) $settings['heading']) !== '' ? $ctx->edit('heading') : '' !!}>{{ $brand }}</p>
            @if (filled($settings['text']))<p class="sf-footer__meta sf-foot__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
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
            <p>Made with {{ config('platform.name') }}</p>
        </div>
    </div>
</footer>
