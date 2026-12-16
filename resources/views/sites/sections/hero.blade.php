{{--
    Hero. "Template style" keeps each template's own composition:
      modern     text beside the picture (or the brand set large when there is no picture)
      editorial  copy on a rule beside a tall portrait picture
      business   the statement across the top, copy and a framed picture below
      creative   the headline is the picture; copy and links on a rule; picture below
    The other layouts (split, stacked, overlay, text) are the same in every template's voice.
    full_screen (overlay only) makes the picture fill the first screen edge to edge; zoom adds a slow,
    continuous zoom on the picture and float a gentle drift up and down (CSS, off while editing and
    with reduced motion).
--}}
@php
    use App\Site\Sections\SectionView as V;
    use App\Support\SiteContent;

    $t = V::tpl($ctx);
    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $img = $ctx->image($settings['image']);
    $layout = $settings['layout'];
    if ($layout === 'auto') {
        $layout = ['business' => 'statement', 'creative' => 'stacked'][$t] ?? 'split';
    }
    $noPicture = ! $img && $layout !== 'text';
    // The modern template answers a missing picture with its brand set large; the others become text-only.
    $placeholder = $noPicture && $t === 'modern' && $settings['layout'] === 'auto';
    $classes = ['sf-section', 'sf-sec-hero', 'sf-hero', 'sf-hero--'.$layout];
    if ($layout === 'statement') {
        $classes[] = 'tpl-biz-hero';
    }
    if (($noPicture && ! $placeholder) || $layout === 'text') {
        $classes[] = 'tpl-hero--text';
    }
    if ($layout === 'overlay' && $img) {
        $classes[] = 'sf-on-media';
    }
    // Full screen: the overlay picture fills the first screen edge to edge (the header may sit on it).
    $full = $layout === 'overlay' && $img && ($settings['full_screen'] ?? false);
    if ($full) {
        $classes[] = 'sf-hero--full';
    }
    if ($img && $layout !== 'text' && ($settings['zoom'] ?? false)) {
        $classes[] = 'sf-zoom';
    }
    if ($img && $layout !== 'text' && ! $full && ($settings['float'] ?? false)) {
        $classes[] = 'sf-float';
    }
    $len = SiteContent::headlineLength($settings['heading']);
    $fit = $settings['fit'] === 'contain' ? 'contain' : 'cover';
    $fx = (int) $settings['focus_x'];
    $fy = (int) $settings['focus_y'];
    $height = (int) $settings['height'];
    $b1 = filled($settings['button_label']) ? $ctx->href($settings['button_link']) : null;
    $b2 = filled($settings['button2_label']) ? $ctx->href($settings['button2_link']) : null;
    $creativeFoot = $t === 'creative' && $layout === 'stacked';
    // Button styles per template: the first is the one primary action.
    $primary = $creativeFoot ? 'tpl-textlink' : ($layout === 'overlay' && $img ? 'sf-btn sf-btn--invert' : 'sf-btn');
    $secondary = match (true) {
        $creativeFoot, $t === 'editorial', $t === 'creative' => 'tpl-textlink',
        $layout === 'overlay' && (bool) $img => 'sf-btn sf-btn--ghost sf-btn--on-media',
        default => 'sf-btn sf-btn--ghost',
    };
    $text = trim((string) $settings['text']);
@endphp
<section class="{{ implode(' ', $classes) }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title"@if ($layout === 'overlay' && $img) style="--hero-h:{{ $height }}px"@endif @if ($full) data-sf-bleed @endif>
    <div class="wrap"{!! $img || $placeholder ? '' : $ctx->edit('image') !!}>
        @if ($layout === 'statement')
            <{{ $tag }} class="display" id="{{ $id }}-title" data-len="{{ $len }}"{!! $ctx->edit('heading') !!}>{{ $settings['heading'] }}</{{ $tag }}>
        @endif
        @if ($layout === 'stacked' && $t === 'creative')
            <{{ $tag }} class="display" id="{{ $id }}-title" data-len="{{ $len }}"{!! $ctx->edit('heading') !!}>{{ $settings['heading'] }}</{{ $tag }}>
        @endif

        <div class="{{ $layout === 'statement' ? 'tpl-biz-hero__text' : ($creativeFoot ? 'tpl-cr-hero__foot' : ($t === 'editorial' ? 'tpl-ed-hero__text sf-hero__text' : 'sf-hero__text')) }}">
            @unless ($layout === 'statement' || $creativeFoot)
                <{{ $tag }} class="display" id="{{ $id }}-title" data-len="{{ $len }}"{!! $ctx->edit('heading') !!}>{{ $settings['heading'] }}</{{ $tag }}>
            @endunless
            @if ($text !== '')<p class="sf-pre"{!! $ctx->edit('text') !!}>{{ $text }}</p>@endif
            @if ($b1 || $b2)
                <div class="{{ $creativeFoot ? 'tpl-cr-hero__links' : 'tpl-actions' }}">
                    @if ($b1)<a class="{{ $primary }}" href="{{ $b1 }}"><span{!! $ctx->edit('button_label') !!}>{{ $settings['button_label'] }}</span>@if ($t === 'modern' && ! $creativeFoot) <span aria-hidden="true">→</span>@endif</a>@endif
                    @if ($b2)<a class="{{ $secondary }}" href="{{ $b2 }}"><span{!! $ctx->edit('button2_label') !!}>{{ $settings['button2_label'] }}</span></a>@endif
                </div>
            @endif
        </div>

        @if ($img && $layout !== 'text')
            <div class="sf-hero__media" style="--hero-h:{{ $height }}px;--fit:{{ $fit }}"><img src="{{ $img['url'] }}"@if (($img['srcset'] ?? '') !== '') srcset="{{ $img['srcset'] }}" sizes="(min-width: 990px) 55vw, 100vw"@endif alt="{{ $img['alt'] ?? '' }}" width="{{ $img['width'] ?? 1600 }}" height="{{ $img['height'] ?? 1200 }}" fetchpriority="{{ $index === 0 ? 'high' : 'auto' }}"@if ($index !== 0) loading="lazy"@endif style="object-position:{{ $fx }}% {{ $fy }}%"{!! $ctx->edit('image') !!}></div>
        @elseif ($placeholder)
            <div class="sf-hero__placeholder" aria-hidden="true"{!! $ctx->edit('image') !!}>{{ V::brand($ctx) }}</div>
        @endif
    </div>
</section>
