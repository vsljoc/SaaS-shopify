{{--
    Picture banner: a wide picture, darkened with a flat tint, with a heading and a button on it.
    full_width drops the page margins and the rounded frame; parallax lets storefront.js move the
    picture a little slower than the page ([data-sf-parallax]).
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $img = $ctx->image($settings['image']);
    $button = filled($settings['button_label']) ? $ctx->href($settings['button_link']) : null;
    $overlay = max(20, min(80, (int) $settings['overlay'])) / 100;
@endphp
<section class="sf-section sf-sec-image-banner sf-banner sf-banner--{{ $settings['height'] }} sf-banner--{{ $settings['align'] === 'left' ? 'left' : 'center' }}{{ ($settings['full_width'] ?? false) ? ' sf-banner--bleed' : '' }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@endif @if (($settings['full_width'] ?? false) && $img) data-sf-bleed @endif>
    <div class="wrap">
        <div class="sf-banner__frame{{ $img ? ' sf-on-media' : ' sf-banner__frame--plain' }}">
            @if ($img)
                <div class="sf-banner__media" style="--scrim:{{ $overlay }}"@if ($settings['parallax'] ?? false) data-sf-parallax @endif>@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '100vw', 'style' => 'object-position:'.(int) $settings['focus_x'].'% '.(int) $settings['focus_y'].'%', 'field' => $ctx->edit('image')])</div>
            @elseif ($ctx->editing)
                <div class="sf-banner__media sf-banner__media--empty" aria-hidden="true"{!! $ctx->edit('image') !!}></div>
            @endif
            <div class="sf-banner__text">
                @if ($heading !== '')<{{ $tag }} class="display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                @if (filled($settings['text']))<p class="sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                @if ($button)<a class="sf-btn sf-btn--invert" href="{{ $button }}"><span{!! $ctx->edit('button_label') !!}>{{ $settings['button_label'] }}</span></a>@endif
            </div>
        </div>
    </div>
</section>
