{{--
    Promo banners: two or three offer banners side by side (one under the other on phones). A banner
    with a link is one link (its button is the visible cue); its picture leans in on hover.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $sub = $tag === 'h1' ? 'h2' : 'h3';
    $heading = trim((string) $settings['heading']);
    $count = count($blocks);
    $overlay = max(0, min(80, (int) $settings['overlay'])) / 100;
    $height = max(180, min(480, (int) $settings['height']));
@endphp
<section class="sf-section sf-sec-promo {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Offers"@endif>
    <div class="wrap">
        @if ($heading !== '')
            <div class="sf-head"><div><{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}></div></div>
        @endif
        <ul class="sf-promo sf-promo--{{ $count }} sf-promo--{{ $settings['align'] === 'center' ? 'center' : 'left' }}" role="list" style="--promo-h:{{ $height }}px;--promo-shade:{{ $overlay }}">
            @foreach ($blocks as $i => $block)
                @php
                    $b = $block['settings'] ?? [];
                    $img = $ctx->image($b['image'] ?? null);
                    $href = $ctx->href($b['button_link'] ?? null);
                    $title = trim((string) ($b['heading'] ?? ''));
                @endphp
                <li class="sf-promo__item {{ $img ? 'sf-promo__item--pic' : V::background(($b['color'] ?? '') !== '' ? $b['color'] : 'ink') }}">
                    @if ($img)<div class="sf-promo__media">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => $count > 1 ? '(min-width: 750px) 50vw, 100vw' : '100vw', 'field' => $ctx->edit('image', $i)])</div>@endif
                    <div class="sf-promo__body"{!! $img ? '' : $ctx->edit('image', $i) !!}>
                        @if (filled($b['eyebrow'] ?? ''))<p class="sf-promo__eyebrow"{!! $ctx->edit('eyebrow', $i) !!}>{{ $b['eyebrow'] }}</p>@endif
                        @if ($title !== '')<{{ $sub }} class="sf-promo__title display"{!! $ctx->edit('heading', $i) !!}>@if ($href)<a href="{{ $href }}">{{ $title }}</a>@else{{ $title }}@endif</{{ $sub }}>@endif
                        @if (filled($b['text'] ?? ''))<p class="sf-promo__text"{!! $ctx->edit('text', $i) !!}>{{ $b['text'] }}</p>@endif
                        @if (filled($b['button_label'] ?? '') && $href)
                            @if ($title !== '')<span class="sf-btn sf-btn--invert sf-promo__btn" aria-hidden="true"{!! $ctx->edit('button_label', $i) !!}>{{ $b['button_label'] }}</span>
                            @else<a class="sf-btn sf-btn--invert sf-promo__btn" href="{{ $href }}"{!! $ctx->edit('button_label', $i) !!}>{{ $b['button_label'] }}</a>@endif
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>
