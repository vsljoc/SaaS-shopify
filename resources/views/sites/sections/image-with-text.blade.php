{{--
    Picture with text: a picture beside a heading, rich text and an optional button.
    Optional: handwritten words after the heading ("Hi, I'm" + "Lindsay", in the chosen script font),
    a small spaced tagline under it, and a very large initial letter beside the text.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $img = $ctx->image($settings['image']);
    $ratio = $settings['ratio'] === 'auto' ? (['editorial' => 'portrait', 'business' => 'landscape', 'creative' => 'landscape'][$t] ?? 'square') : $settings['ratio'];
    $button = filled($settings['button_label']) ? $ctx->hrefAbout($settings['button_link'], $settings['about'] ?? null) : null;
    $buttonClass = in_array($t, ['editorial', 'creative'], true) ? 'tpl-textlink' : 'sf-btn';
    $signature = trim((string) ($settings['signature'] ?? ''));
    $tagline = trim((string) ($settings['tagline'] ?? ''));
    $initial = mb_substr(trim((string) ($settings['initial'] ?? '')), 0, 2);
    $script = in_array($settings['signature_font'] ?? '', ['great-vibes', 'dancing-script'], true) ? $settings['signature_font'] : 'great-vibes';
    if ($signature !== '') {
        \App\Site\Sections\Renderer::useFont($script);
    }
@endphp
<section class="sf-section sf-sec-image-with-text sf-iwt sf-iwt--{{ $settings['image_side'] === 'right' ? 'right' : 'left' }} {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@endif>
    <div class="wrap sf-iwt__grid">
        <div class="sf-iwt__media sf-ratio--{{ $ratio }}" style="--fit:{{ $settings['fit'] === 'contain' ? 'contain' : 'cover' }}">
            @include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '(min-width: 990px) 50vw, 100vw', 'ph' => V::initial($heading ?: V::brand($ctx)), 'field' => $ctx->edit('image')])
        </div>
        <div class="sf-iwt__text{{ $initial !== '' ? ' sf-iwt__text--initial' : '' }}">
            @if ($initial !== '')<span class="sf-iwt__initial" aria-hidden="true"{!! $ctx->edit('initial') !!}>{{ $initial }}</span>@endif
            @if ($heading !== '' || $signature !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title">@if ($heading !== '')<span{!! $ctx->edit('heading') !!}>{{ $heading }}</span>@endif @if ($signature !== '')<span class="sf-signature" style="font-family: {{ \App\Site\Fonts::stack($script) }}"{!! $ctx->edit('signature') !!}>{{ $signature }}</span>@endif</{{ $tag }}>@endif
            @if ($tagline !== '')<p class="sf-iwt__tagline"{!! $ctx->edit('tagline') !!}>{{ $tagline }}</p>@endif
            @if (V::hasText($settings['body']))<div class="sf-prose"{!! $ctx->edit('body') !!}>{!! $settings['body'] !!}</div>@endif
            @if ($button)<div class="tpl-actions"><a class="{{ $buttonClass }}" href="{{ $button }}"><span{!! $ctx->edit('button_label') !!}>{{ $settings['button_label'] }}</span></a></div>@endif
        </div>
    </div>
</section>
