{{-- Features: titled points side by side (columns), as ruled rows, or as a spotlight (the first item
     large, the others as a compact list with small pictures beside it). No numbering, no icon tiles.
     An item with a link becomes one link (its title carries an arrow), e.g. a row of quick links. --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $layout = in_array($settings['layout'], ['rows', 'spotlight'], true) ? $settings['layout'] : 'columns';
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
        <ul class="sf-features__list {{ $layout === 'columns' ? 'sf-cols-'.$columns : '' }}" role="list">
            @foreach ($blocks as $i => $block)
                @php
                    $img = $ctx->image($block['settings']['image'] ?? null);
                    $href = $ctx->href($block['settings']['link'] ?? null);
                @endphp
                <li class="sf-feature{{ $img ? ' sf-feature--media' : '' }}{{ $href ? ' sf-feature--link' : '' }}"{!! $img ? '' : $ctx->edit('image', $i) !!}>
                    @if ($img)<div class="sf-feature__media{{ $layout === 'spotlight' && $i > 0 ? '' : $ratio }}">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '(min-width: 990px) 30vw, 100vw', 'field' => $ctx->edit('image', $i)])</div>@endif
                    @if ($href)
                        <h3 class="sf-feature__title"><a href="{{ $href }}"><span{!! $ctx->edit('title', $i) !!}>{{ $block['settings']['title'] ?? '' }}</span> <span class="sf-feature__arrow" aria-hidden="true">→</span></a></h3>
                    @else
                        <h3 class="sf-feature__title"{!! $ctx->edit('title', $i) !!}>{{ $block['settings']['title'] ?? '' }}</h3>
                    @endif
                    @if (filled($block['settings']['text'] ?? ''))<p class="sf-feature__text sf-pre"{!! $ctx->edit('text', $i) !!}>{{ $block['settings']['text'] }}</p>@endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
