{{-- Features: titled points side by side (columns), as ruled rows, or as a spotlight (the first item
     large, the others as a compact list with small pictures beside it). No numbering, no icon tiles.
     An item with a link becomes one link (its title carries an arrow), e.g. a row of quick links;
     with a button label it shows that button instead of the arrow.
     overlap: pictures with the words on a card over their lower edge; slider: those cards in one row
     that storefront.js scrolls with arrows ([data-sf-strip]); carousel: one card in the middle with its
     words, the neighbours dimmed ([data-sf-carousel], as in Projects and Gallery); cards: white rounded
     cards in a row with arrows ([data-sf-strip]), the picture on top or (picture_below) under the words.
     An item's price line sits bold at its foot. --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $layout = in_array($settings['layout'], ['rows', 'spotlight', 'overlap', 'slider', 'carousel', 'cards'], true) ? $settings['layout'] : 'columns';
    $carousel = $layout === 'carousel';
    $deals = $layout === 'cards';
    $strip = $layout === 'slider' || $deals;
    $rows = $layout === 'rows';
    $ratio = in_array($settings['ratio'] ?? 'auto', ['portrait', 'tall', 'square', 'landscape', 'wide'], true) ? ' sf-ratio--'.$settings['ratio'] : '';
    $hasHeadLink = filled($settings['link_label'] ?? '') && $ctx->href($settings['link'] ?? null) !== null;
    $columns = max(2, min(4, (int) $settings['columns']));
@endphp
<section class="sf-section sf-sec-features sf-features sf-features--{{ $layout }} {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Features"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']) || $hasHeadLink)
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
                @include('sites.sections.partials.head-link')
            </div>
        @endif
        @if ($carousel)<div class="sf-carousel sf-carousel--center sf-carousel--cards" data-sf-carousel>@elseif ($strip)<div class="sf-strip {{ $deals ? 'sf-strip--deals'.(($settings['picture_below'] ?? false) ? ' sf-deals--below' : '') : 'sf-strip--cards' }}" data-sf-strip>@endif
        <ul class="sf-features__list {{ $layout === 'columns' || $layout === 'overlap' ? 'sf-cols-'.$columns : '' }}{{ $carousel ? ' sf-carousel__track' : '' }}{{ $strip ? ' sf-strip__track' : '' }}" role="list"@if ($carousel || $strip) id="{{ $id }}-track" tabindex="0" aria-label="{{ $heading !== '' ? $heading : 'Features' }}"@endif>
            @foreach ($blocks as $i => $block)
                @php
                    $img = $ctx->image($block['settings']['image'] ?? null);
                    $href = $ctx->href($block['settings']['link'] ?? null);
                    $button = $href && filled($block['settings']['button_label'] ?? '') ? trim((string) $block['settings']['button_label']) : null;
                    $card = in_array($layout, ['overlap', 'slider', 'carousel'], true);
                @endphp
                <li class="sf-feature{{ $img ? ' sf-feature--media' : '' }}{{ $href && ! $button ? ' sf-feature--link' : '' }}{{ $card ? ' sf-feature--card' : '' }}{{ $deals ? ' sf-feature--deal' : '' }}{{ $carousel ? ' sf-carousel__slide'.($i === 0 ? ' is-active' : '') : '' }}"{!! $img ? '' : $ctx->edit('image', $i) !!}>
                    @if ($img || $card || ($deals && $ctx->editing))<div class="sf-feature__media{{ $layout === 'spotlight' && $i > 0 ? '' : $ratio }}{{ $carousel ? ' sf-carousel__media' : '' }}">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => $carousel ? '(min-width: 990px) 60vw, 86vw' : '(min-width: 990px) 30vw, 100vw', 'ph' => '', 'field' => $ctx->edit('image', $i)])</div>@endif
                    @if ($card)<div class="sf-feature__card">@elseif ($deals)<div class="sf-feature__body">@endif
                    @if ($href && ! $button)
                        <h3 class="sf-feature__title"><a href="{{ $href }}"><span{!! $ctx->edit('title', $i) !!}>{{ $block['settings']['title'] ?? '' }}</span> <span class="sf-feature__arrow" aria-hidden="true">→</span></a></h3>
                    @else
                        <h3 class="sf-feature__title"{!! $ctx->edit('title', $i) !!}>{{ $block['settings']['title'] ?? '' }}</h3>
                    @endif
                    @if (filled($block['settings']['text'] ?? ''))<p class="sf-feature__text sf-pre"{!! $ctx->edit('text', $i) !!}>{{ $block['settings']['text'] }}</p>@endif
                    @if (filled($block['settings']['price'] ?? ''))<p class="sf-feature__price"{!! $ctx->edit('price', $i) !!}>{{ $block['settings']['price'] }}</p>@endif
                    @if ($button)<a class="sf-btn sf-feature__btn" href="{{ $href }}"><span{!! $ctx->edit('button_label', $i) !!}>{{ $button }}</span><span class="sr-only">: {{ $block['settings']['title'] ?? '' }}</span></a>@endif
                    @if ($card || $deals)</div>@endif
                </li>
            @endforeach
        </ul>
        @if ($carousel || $strip)@include('sites.sections.partials.carousel-nav', ['track' => $id.'-track'])</div>@endif
    </div>
</section>
