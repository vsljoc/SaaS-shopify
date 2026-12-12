{{--
    Showcase: words (label, heading, line, a list that shows with check marks, button) beside a panel
    of pictures that take turns with dots under them. Runs on the slideshow's script
    ([data-sf-slideshow], [data-sf-slide], [data-sf-go], [data-sf-pause]); without script the
    pictures sit side by side in a strip that scrolls.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $count = count($blocks);
    $autoplay = $ctx->editing ? 0 : max(0, min(12, (int) $settings['autoplay']));
    $button = filled($settings['button_label']) ? $ctx->href($settings['button_link']) : null;
    // Panel behind the pictures: a soft wash of the chosen colour token (default: the template tint).
    $panel = [
        'accent' => 'color-mix(in srgb, var(--accent) 16%, var(--canvas))',
        'ink' => 'color-mix(in srgb, var(--ink) 8%, var(--canvas))',
        'surface' => 'var(--surface)',
        'canvas' => 'var(--canvas)',
    ][(string) $settings['background']] ?? null;
@endphp
<section class="sf-section sf-sec-showcase sf-showcase sf-showcase--{{ $settings['image_side'] === 'left' ? 'left' : 'right' }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Showcase"@endif>
    <div class="wrap sf-showcase__grid">
        <div class="sf-showcase__text">
            @if (filled($settings['eyebrow']))<p class="sf-badge"{!! $ctx->edit('eyebrow') !!}>{{ $settings['eyebrow'] }}</p>@endif
            @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
            @if (filled($settings['subheading']))<p class="sf-showcase__sub"{!! $ctx->edit('subheading') !!}>{{ $settings['subheading'] }}</p>@endif
            @if (V::hasText($settings['body']))<div class="sf-prose sf-checks"{!! $ctx->edit('body') !!}>{!! $settings['body'] !!}</div>@endif
            @if ($button)<a class="sf-btn" href="{{ $button }}"><span{!! $ctx->edit('button_label') !!}>{{ $settings['button_label'] }}</span></a>@endif
        </div>
        <div class="sf-showcase__panel" aria-roledescription="carousel" aria-label="{{ $heading !== '' ? $heading : 'Pictures' }}" data-sf-slideshow data-autoplay="{{ $count > 1 ? $autoplay : 0 }}"@if ($panel) style="--panel:{{ $panel }}"@endif>
            <div class="sf-slides" id="{{ $id }}-slides" aria-live="{{ $autoplay > 0 ? 'off' : 'polite' }}">
                @foreach ($blocks as $i => $block)
                    @php
                        $img = $ctx->image($block['settings']['image'] ?? null);
                        $caption = trim((string) ($block['settings']['caption'] ?? ''));
                    @endphp
                    <figure class="sf-slide{{ $i === 0 ? ' is-active' : '' }}" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} of {{ $count }}" data-sf-slide>
                        <div class="sf-showcase__media">@include('sites.sections.partials.img', ['img' => $img, 'alt' => $caption, 'sizes' => '(min-width: 990px) 45vw, 90vw', 'ph' => '', 'field' => $ctx->edit('image', $i)])</div>
                        @if ($caption !== '')<figcaption{!! $ctx->edit('caption', $i) !!}>{{ $caption }}</figcaption>@endif
                    </figure>
                @endforeach
            </div>
            @if ($count > 1)
                <div class="sf-slideshow__controls sf-showcase__controls" hidden>
                    <ol class="sf-showcase__dots" role="list">
                        @foreach ($blocks as $i => $block)
                            <li><button type="button" data-sf-go="{{ $i }}" aria-controls="{{ $id }}-slides" aria-label="Show picture {{ $i + 1 }}"@if ($i === 0) aria-current="true"@endif></button></li>
                        @endforeach
                    </ol>
                    @if ($autoplay > 0)
                        <button class="sf-round sf-round--small" type="button" data-sf-pause aria-label="Pause the pictures" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="sf-i-pause" d="M8 5v14M16 5v14"/><path class="sf-i-play" d="M8 5l11 7-11 7z"/></svg></button>
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>
