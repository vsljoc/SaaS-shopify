{{--
    Testimonials: quotes with the person's name, role or city and optional stars.
      cards    side by side (the first three across)
      slider   one large quote at a time over a darkened picture; storefront.js ([data-sf-slideshow])
               fades between them with arrows, dots, swipe and autoplay (paused on hover and focus).
               Without script every quote shows, one under the other.
      rating   the owner's score ("5.0 ★" and a line like "on Google") beside the first quote, large
      marquee  the cards move sideways in a loop (CSS, paused on hover and focus; still with reduced
               motion, where the strip scrolls by hand). The copy for the loop is hidden from
               screen readers.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $eyebrow = trim((string) ($settings['eyebrow'] ?? ''));
    $layout = (string) ($settings['layout'] ?? 'cards');
    $quotes = [];
    foreach ($blocks as $i => $block) {
        if (trim((string) ($block['settings']['quote'] ?? '')) !== '') {
            $quotes[] = ['i' => $i] + $block['settings'];
        }
    }
    if ($layout === 'slider' && count($quotes) < 2) {
        $layout = count($quotes) === 1 ? 'rating' : 'cards';
    }
    $img = $layout === 'slider' ? $ctx->image($settings['image'] ?? null) : null;
    $overlay = max(0, min(85, (int) ($settings['overlay'] ?? 55))) / 100;
    $autoplay = $ctx->editing ? 0 : max(0, min(12, (int) ($settings['autoplay'] ?? 7)));
    $score = trim((string) ($settings['score'] ?? ''));
    $scoreText = trim((string) ($settings['score_text'] ?? ''));
    $scoreHref = $ctx->href($settings['score_link'] ?? null);
    $stars = function (int $n): string {
        $n = max(0, min(5, $n));
        if ($n === 0) {
            return '';
        }
        $html = '<span class="sf-stars" role="img" aria-label="'.$n.' out of 5 stars">';
        for ($s = 1; $s <= 5; $s++) {
            $html .= '<svg viewBox="0 0 24 24" aria-hidden="true"'.($s <= $n ? ' class="is-on"' : '').'><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z"/></svg>';
        }

        return $html.'</span>';
    };
    $who = function (array $q) use ($ctx): string {
        $html = '';
        if (filled($q['name'] ?? '')) {
            $html .= '<strong'.$ctx->edit('name', $q['i']).'>'.e($q['name']).'</strong>';
        }
        if (filled($q['role'] ?? '')) {
            $html .= '<span'.$ctx->edit('role', $q['i']).'>'.e($q['role']).'</span>';
        }

        return $html === '' ? '' : '<figcaption>'.$html.'</figcaption>';
    };
@endphp
<section class="sf-section sf-sec-testimonials sf-quotes-sec sf-quotes-sec--{{ $layout }} {{ $layout === 'slider' && $img ? 'sf-on-media' : V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Testimonials"@endif @if ($layout === 'slider') data-sf-slideshow data-autoplay="{{ $autoplay }}" aria-roledescription="carousel" @endif @if ($img) style="--scrim: {{ $overlay }}" @endif>
    @if ($img)
        <div class="sf-tslider__bg">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '100vw', 'field' => $ctx->edit('image')])</div>
    @endif
    <div class="wrap">
        @if ($heading !== '' || $eyebrow !== '')
            <div class="sf-head">
                <div>
                    @if ($eyebrow !== '')<p class="sf-eyebrow"{!! $ctx->edit('eyebrow') !!}>{{ $eyebrow }}</p>@endif
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                </div>
            </div>
        @endif

        @if ($layout === 'slider')
            <div class="sf-tslides" id="{{ $id }}-slides" aria-live="{{ $autoplay > 0 ? 'off' : 'polite' }}">
                @foreach ($quotes as $n => $q)
                    <figure class="sf-tslide{{ $n === 0 ? ' is-active' : '' }}" role="group" aria-roledescription="slide" aria-label="{{ $n + 1 }} of {{ count($quotes) }}" data-sf-slide>
                        {!! $stars((int) ($q['stars'] ?? 0)) !!}
                        <blockquote><p class="sf-pre"{!! $ctx->edit('quote', $q['i']) !!}>{{ $q['quote'] }}</p></blockquote>
                        {!! $who($q) !!}
                    </figure>
                @endforeach
            </div>
            <div class="sf-slideshow__controls sf-tslider__controls" hidden>
                <button class="sf-round" type="button" data-sf-step="-1" aria-controls="{{ $id }}-slides" aria-label="Previous quote"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
                <ol class="sf-tslider__dots" role="list">
                    @foreach ($quotes as $n => $q)<li><button type="button" data-sf-go="{{ $n }}" aria-controls="{{ $id }}-slides" aria-label="Show quote {{ $n + 1 }}"@if ($n === 0) aria-current="true"@endif></button></li>@endforeach
                </ol>
                <button class="sf-round" type="button" data-sf-step="1" aria-controls="{{ $id }}-slides" aria-label="Next quote"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
                @if ($autoplay > 0)<button class="sf-round sf-tslider__pause" type="button" data-sf-pause aria-label="Pause the quotes" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="sf-i-pause" d="M8 5v14M16 5v14"/><path class="sf-i-play" d="M8 5l11 7-11 7z"/></svg></button>@endif
            </div>
        @elseif ($layout === 'rating')
            @php($q = $quotes[0] ?? null)
            <div class="sf-trating">
                @if ($score !== '' || $scoreText !== '')
                    <div class="sf-trating__score">
                        @if ($score !== '')<p class="sf-trating__num"><span{!! $ctx->edit('score') !!}>{{ $score }}</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z"/></svg></p>@endif
                        @if ($scoreText !== '')
                            @if ($scoreHref)<a class="sf-trating__text" href="{{ $scoreHref }}"{!! $ctx->edit('score_text') !!}>{{ $scoreText }}</a>@else<p class="sf-trating__text"{!! $ctx->edit('score_text') !!}>{{ $scoreText }}</p>@endif
                        @endif
                    </div>
                @endif
                @if ($q)
                    <figure class="sf-trating__quote">
                        <blockquote><p class="sf-pre"{!! $ctx->edit('quote', $q['i']) !!}>{{ $q['quote'] }}</p></blockquote>
                        {!! $who($q) !!}
                    </figure>
                @endif
            </div>
        @elseif ($layout === 'marquee')
            </div>
            <div class="sf-tmarquee" tabindex="0" aria-label="{{ $heading !== '' ? $heading : 'Testimonials' }}" style="--n: {{ max(1, count($quotes)) }}">
                <div class="sf-tmarquee__track">
                    @foreach ([false, true] as $copy)
                        <ul class="sf-tmarquee__set" role="list" @if ($copy) aria-hidden="true" @endif>
                            @foreach ($quotes as $q)
                                <li><figure class="sf-quote">
                                    {!! $stars((int) ($q['stars'] ?? 0)) !!}
                                    <blockquote><p class="sf-pre"{!! $copy ? '' : $ctx->edit('quote', $q['i']) !!}>{{ $q['quote'] }}</p></blockquote>
                                    @if (filled($q['name'] ?? '') || filled($q['role'] ?? ''))<figcaption>@if (filled($q['name'] ?? ''))<strong>{{ $q['name'] }}</strong>@endif @if (filled($q['role'] ?? ''))<span>{{ $q['role'] }}</span>@endif</figcaption>@endif
                                </figure></li>
                            @endforeach
                        </ul>
                    @endforeach
                </div>
            </div>
            <div>
        @else
            <ul class="sf-quotes sf-quotes--{{ min(count($quotes), 3) }}" role="list">
                @foreach ($quotes as $q)
                    <li>
                        <figure class="sf-quote">
                            {!! $stars((int) ($q['stars'] ?? 0)) !!}
                            <blockquote><p class="sf-pre"{!! $ctx->edit('quote', $q['i']) !!}>{{ $q['quote'] }}</p></blockquote>
                            {!! $who($q) !!}
                        </figure>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
