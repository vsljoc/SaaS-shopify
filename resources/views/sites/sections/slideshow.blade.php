{{--
    Slideshow: edge-to-edge pictures that take turns. storefront.js ([data-sf-slideshow]) shows one
    slide at a time with arrows, swipe, dots that fill as the next slide nears, and a pause button
    whenever it plays by itself. Without script (and in the editor's first paint) the slides sit side
    by side in a strip that scrolls, so every slide stays reachable. data-sf-bleed lets a see-through
    header sit on it. `video`: an https MP4/WebM that storefront.js ([data-sf-bgvideo]) plays muted and
    on repeat behind the first slide (not in the editor, on data saver or with reduced motion); the
    slide's picture stays underneath as its poster.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $count = count($blocks);
    $overlay = max(0, min(80, (int) $settings['overlay'])) / 100;
    $autoplay = $ctx->editing ? 0 : max(0, min(12, (int) $settings['autoplay']));
    $first = trim((string) ($blocks[0]['settings']['heading'] ?? ''));
    $classes = [
        'sf-section', 'sf-sec-slideshow', 'sf-slideshow',
        'sf-slideshow--'.($settings['height'] ?: 'full'),
        'sf-slideshow--'.($settings['transition'] === 'slide' ? 'slide' : 'fade'),
        'sf-slideshow--'.($settings['align'] === 'center' ? 'center' : 'bottom-left'),
        'sf-on-media',
        ($settings['pager'] ?? 'dots') === 'numbers' ? 'sf-slideshow--numbers' : 'sf-slideshow--dots',
    ];
    if ($settings['zoom']) {
        $classes[] = 'sf-zoom';
    }
    $video = \App\Site\Sections\Types\Slideshow::videoUrl($settings['video'] ?? null);
@endphp
<section class="{{ implode(' ', $classes) }}" id="{{ $id }}" aria-roledescription="carousel" aria-label="{{ $first !== '' ? $first : 'Slideshow' }}" data-sf-slideshow data-autoplay="{{ $count > 1 ? $autoplay : 0 }}" data-sf-bleed style="--scrim:{{ $overlay }}">
    <div class="sf-slides" id="{{ $id }}-slides" aria-live="{{ $autoplay > 0 ? 'off' : 'polite' }}">
        @foreach ($blocks as $i => $block)
            @php
                $s = $block['settings'];
                $img = $ctx->image($s['image'] ?? null);
                $heading = trim((string) ($s['heading'] ?? ''));
                $eyebrow = trim((string) ($s['eyebrow'] ?? ''));
                $text = trim((string) ($s['text'] ?? ''));
                $subline = trim((string) ($s['subline'] ?? ''));
                $button = filled($s['button_label'] ?? '') ? $ctx->href($s['button_link'] ?? null) : null;
                $tag = $i === 0 ? V::headingTag($index) : 'h2';
            @endphp
            <div class="sf-slide{{ $i === 0 ? ' is-active' : '' }}" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} of {{ $count }}" data-sf-slide>
                <div class="sf-slide__media">
                    @if ($img)
                        @include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '100vw', 'eager' => $index === 0 && $i === 0, 'style' => 'object-position:'.(int) ($s['focus_x'] ?? 50).'% '.(int) ($s['focus_y'] ?? 50).'%', 'field' => $ctx->edit('image', $i)])
                    @else
                        <span class="sf-ph" aria-hidden="true"{!! $ctx->edit('image', $i) !!}></span>
                    @endif
                    @if ($i === 0 && $video && ! $ctx->editing)<video class="sf-slide__video" muted loop playsinline preload="none" aria-hidden="true" tabindex="-1" data-sf-bgvideo="{{ $video }}"></video>@endif
                </div>
                <div class="wrap sf-slide__text">
                    @if ($eyebrow !== '')<p class="sf-eyebrow"{!! $ctx->edit('eyebrow', $i) !!}>{{ $eyebrow }}</p>@endif
                    @if ($heading !== '')<{{ $tag }} class="display"{!! $ctx->edit('heading', $i) !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if ($subline !== '')<p class="sf-slide__subline"{!! $ctx->edit('subline', $i) !!}>{{ $subline }}</p>@endif
                    @if ($text !== '')<p class="sf-slide__lede sf-pre"{!! $ctx->edit('text', $i) !!}>{{ $text }}</p>@endif
                    @if ($button)<a class="sf-btn sf-btn--invert" href="{{ $button }}"><span{!! $ctx->edit('button_label', $i) !!}>{{ $s['button_label'] }}</span></a>@endif
                </div>
            </div>
        @endforeach
    </div>
    @if ($count > 1)
        <div class="wrap sf-slideshow__controls" hidden>
            <ol class="sf-slideshow__dots" role="list">
                @foreach ($blocks as $i => $block)
                    <li><button type="button" data-sf-go="{{ $i }}" aria-controls="{{ $id }}-slides" aria-label="Show slide {{ $i + 1 }}"@if ($i === 0) aria-current="true"@endif><span class="sf-slideshow__fill" aria-hidden="true"></span><span class="sf-slideshow__num" aria-hidden="true">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span></button></li>
                @endforeach
            </ol>
            <div class="sf-slideshow__arrows">
                @if ($autoplay > 0)
                    <button class="sf-round" type="button" data-sf-pause aria-label="Pause the slideshow" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="sf-i-pause" d="M8 5v14M16 5v14"/><path class="sf-i-play" d="M8 5l11 7-11 7z"/></svg></button>
                @endif
                <button class="sf-round" type="button" data-sf-step="-1" aria-controls="{{ $id }}-slides" aria-label="Previous slide"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
                <button class="sf-round" type="button" data-sf-step="1" aria-controls="{{ $id }}-slides" aria-label="Next slide"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
            </div>
        </div>
    @endif
</section>
