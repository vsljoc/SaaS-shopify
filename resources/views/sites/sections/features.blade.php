{{-- Features: titled points side by side (columns) or as ruled rows. No numbering, no icon tiles. --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $rows = $settings['layout'] === 'rows';
    $columns = max(2, min(4, (int) $settings['columns']));
@endphp
<section class="sf-section sf-sec-features sf-features sf-features--{{ $rows ? 'rows' : 'columns' }} {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Features"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']))
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            </div>
        @endif
        <ul class="sf-features__list {{ $rows ? '' : 'sf-cols-'.$columns }}" role="list">
            @foreach ($blocks as $i => $block)
                @php $img = $ctx->image($block['settings']['image'] ?? null); @endphp
                <li class="sf-feature{{ $img ? ' sf-feature--media' : '' }}"{!! $img ? '' : $ctx->edit('image', $i) !!}>
                    @if ($img)<div class="sf-feature__media">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '(min-width: 990px) 30vw, 100vw', 'field' => $ctx->edit('image', $i)])</div>@endif
                    <h3 class="sf-feature__title"{!! $ctx->edit('title', $i) !!}>{{ $block['settings']['title'] ?? '' }}</h3>
                    @if (filled($block['settings']['text'] ?? ''))<p class="sf-feature__text sf-pre"{!! $ctx->edit('text', $i) !!}>{{ $block['settings']['text'] }}</p>@endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
