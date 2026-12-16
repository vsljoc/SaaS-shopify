{{--
    Bento grid (Types\Bento): tiles of different sizes in a grid. A figure tile counts up when seen
    ([data-sf-count], storefront.js; the real figure is in the page), a price tile shows "Starts from"
    as a pill and "Up to" beside the title, a picture tile sets its words over the picture, an accent
    tile is filled with the accent colour. Tiles lift a little on hover.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) ($settings['heading'] ?? ''));
    $eyebrow = trim((string) ($settings['eyebrow'] ?? ''));
    $columns = max(2, min(4, (int) ($settings['columns'] ?? 3)));
@endphp
<section class="sf-section sf-sec-bento {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Highlights"@endif>
    <div class="wrap">
        @if ($heading !== '' || $eyebrow !== '' || filled($settings['text'] ?? ''))
            <div class="sf-head">
                <div>
                    @if ($eyebrow !== '')<p class="sf-eyebrow"{!! $ctx->edit('eyebrow') !!}>{{ $eyebrow }}</p>@endif
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text'] ?? ''))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            </div>
        @endif
        <ul class="sf-bento" role="list" style="--cols: {{ $columns }}">
            @foreach ($blocks as $i => $block)
                @php
                    $s = $block['settings'];
                    $kind = array_key_exists($s['kind'] ?? '', \App\Site\Sections\Types\Bento::KINDS) ? $s['kind'] : 'text';
                    $size = array_key_exists($s['size'] ?? '', \App\Site\Sections\Types\Bento::SIZES) ? $s['size'] : 'small';
                    $img = $ctx->image($s['image'] ?? null);
                    $title = trim((string) ($s['title'] ?? ''));
                    $text = trim((string) ($s['text'] ?? ''));
                    $figure = trim((string) ($s['figure'] ?? ''));
                    $from = trim((string) ($s['price_from'] ?? ''));
                    $to = trim((string) ($s['price_to'] ?? ''));
                    $href = filled($s['button_label'] ?? '') ? $ctx->href($s['link'] ?? null) : null;
                    $digits = (bool) preg_match('/\d/', $figure);
                @endphp
                <li class="sf-bento__tile sf-bento__tile--{{ $kind }} sf-bento__tile--{{ $size }}{{ $kind === 'picture' && $img ? ' sf-on-media' : '' }}">
                    @if ($kind === 'picture')
                        <div class="sf-bento__bg">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '(min-width: 990px) 40vw, 100vw', 'ph' => '', 'field' => $ctx->edit('image', $i)])</div>
                    @elseif ($img)
                        <div class="sf-bento__icon">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '72px', 'ph' => '', 'field' => $ctx->edit('image', $i)])</div>
                    @endif
                    <div class="sf-bento__body">
                        @if ($kind === 'number' && $figure !== '')<p class="sf-bento__figure display"><span{!! $ctx->edit('figure', $i) !!}@if ($digits) data-sf-count="{{ $figure }}"@endif>{{ $figure }}</span></p>@endif
                        @if ($title !== '')<h3 class="sf-bento__title"{!! $ctx->edit('title', $i) !!}>{{ $title }}</h3>@endif
                        @if ($text !== '')<p class="sf-bento__text sf-pre"{!! $ctx->edit('text', $i) !!}>{{ $text }}</p>@endif
                        @if ($kind === 'price' && ($from !== '' || $to !== ''))
                            <dl class="sf-bento__prices">
                                @if ($to !== '')<div><dt>Up to</dt><dd{!! $ctx->edit('price_to', $i) !!}>{{ $to }}</dd></div>@endif
                                @if ($from !== '')<div><dt>Starts from</dt><dd class="sf-bento__pill"{!! $ctx->edit('price_from', $i) !!}>{{ $from }}</dd></div>@endif
                            </dl>
                        @endif
                        @if ($href)<a class="sf-btn sf-bento__btn" href="{{ $href }}"><span{!! $ctx->edit('button_label', $i) !!}>{{ $s['button_label'] }}</span></a>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>
