{{-- Dates and timeline: "lines" (date beside the words) or "journey" (a line that fills on scroll, CSS only). --}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $sub = $tag === 'h1' ? 'h2' : 'h3';
    $heading = trim((string) $settings['heading']);
    $journey = $settings['layout'] === 'journey';
    $hasHeadLink = filled($settings['link_label'] ?? '') && $ctx->href($settings['link'] ?? null) !== null;
@endphp
@if ($blocks !== [])
<section class="sf-section sf-sec-dates-list {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Dates"@endif>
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
        <ol class="sf-dates sf-dates--{{ $journey ? 'journey' : 'lines' }}" role="list">
            @foreach ($blocks as $i => $block)
                @php
                    $b = $block['settings'];
                    $url = $ctx->href($b['link'] ?? null);
                    $img = $journey ? $ctx->image($b['image'] ?? null) : null;
                @endphp
                <li class="sf-date{{ $img ? ' sf-date--pic' : '' }}">
                    <p class="sf-date__when"{!! $ctx->edit('date', $i) !!}>{{ $b['date'] }}</p>
                    <div class="sf-date__body">
                        <{{ $sub }}>@if ($url)<a href="{{ $url }}"{!! $ctx->edit('title', $i) !!}>{{ $b['title'] }}</a>@else<span{!! $ctx->edit('title', $i) !!}>{{ $b['title'] }}</span>@endif</{{ $sub }}>
                        @if (filled($b['text'] ?? ''))<p class="sf-pre"{!! $ctx->edit('text', $i) !!}>{{ $b['text'] }}</p>@endif
                        @if (filled($b['tag'] ?? ''))<p class="sf-date__tag"{!! $ctx->edit('tag', $i) !!}>{{ $b['tag'] }}</p>@endif
                    </div>
                    @if ($img)<div class="sf-date__media">@include('sites.sections.partials.img', ['img' => $img, 'alt' => null, 'sizes' => '(min-width: 990px) 45vw, 90vw', 'ph' => '', 'field' => $ctx->edit('image', $i)])</div>@endif
                </li>
            @endforeach
        </ol>
    </div>
</section>
@endif
