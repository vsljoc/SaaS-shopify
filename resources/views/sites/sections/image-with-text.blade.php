{{-- Picture with text: a picture beside a heading, rich text and an optional button. --}}
@php
    use App\Site\Sections\SectionView as V;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $img = $ctx->image($settings['image']);
    $ratio = $settings['ratio'] === 'auto' ? (['editorial' => 'portrait', 'business' => 'landscape', 'creative' => 'landscape'][$t] ?? 'square') : $settings['ratio'];
    $button = filled($settings['button_label']) ? $ctx->href($settings['button_link']) : null;
    $buttonClass = in_array($t, ['editorial', 'creative'], true) ? 'tpl-textlink' : 'sf-btn';
@endphp
<section class="sf-section sf-sec-image-with-text sf-iwt sf-iwt--{{ $settings['image_side'] === 'right' ? 'right' : 'left' }} {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@endif>
    <div class="wrap sf-iwt__grid">
        <div class="sf-iwt__media sf-ratio--{{ $ratio }}" style="--fit:{{ $settings['fit'] === 'contain' ? 'contain' : 'cover' }}">
            @include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '(min-width: 990px) 50vw, 100vw', 'ph' => V::initial($heading ?: V::brand($ctx)), 'field' => $ctx->edit('image')])
        </div>
        <div class="sf-iwt__text">
            @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
            @if (V::hasText($settings['body']))<div class="sf-prose"{!! $ctx->edit('body') !!}>{!! $settings['body'] !!}</div>@endif
            @if ($button)<div class="tpl-actions"><a class="{{ $buttonClass }}" href="{{ $button }}"><span{!! $ctx->edit('button_label') !!}>{{ $settings['button_label'] }}</span></a></div>@endif
        </div>
    </div>
</section>
