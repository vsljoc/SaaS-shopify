{{--
    Category tiles: a picture per category that opens it, with its tagline and optionally its
    sub-categories (design/pages/store-mega-menu.html shows them under the menu).
    $data: tiles (list of {name, url, tagline, image (resolved or null), children: list<{label, url}>}).
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) $settings['heading']);
    $tiles = $data['tiles'];
    $row = $settings['layout'] === 'row';
    $sub = $tag === 'h1' ? 'h2' : 'h3';
@endphp
<section class="sf-section sf-sec-category-tiles {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Categories"@endif>
    <div class="wrap">
        @if ($heading !== '' || filled($settings['text']))
            <div class="sf-head">
                <div>
                    @if ($heading !== '')<{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}>@endif
                    @if (filled($settings['text']))<p class="sf-head__text sf-pre"{!! $ctx->edit('text') !!}>{{ $settings['text'] }}</p>@endif
                </div>
            </div>
        @endif
        <ul class="cat-tiles{{ $row ? ' cat-tiles--row' : '' }}{{ count($tiles) % 4 === 0 ? ' cat-tiles--4' : '' }}" role="list"@if ($row) style="--cols:{{ min(4, max(2, count($tiles))) }}"@endif>
            @foreach ($tiles as $tile)
                <li><article class="cat-tile">
                    <div class="cat-tile__media">@include('sites.sections.partials.img', ['img' => $tile['image'], 'alt' => '', 'sizes' => '(min-width: 990px) 25vw, 45vw', 'ph' => mb_strtoupper(mb_substr($tile['name'], 0, 1))])</div>
                    <{{ $sub }}><a href="{{ $tile['url'] }}">{{ $tile['name'] }}</a></{{ $sub }}>
                    @if ($tile['tagline'] !== '')<p>{{ $tile['tagline'] }}</p>@endif
                    @if ($tile['children'] !== [])
                        <ul class="cat-tile__subs" role="list" aria-label="In {{ $tile['name'] }}">@foreach ($tile['children'] as $child)<li><a href="{{ $child['url'] }}">{{ $child['label'] }}</a></li>@endforeach</ul>
                    @endif
                </article></li>
            @endforeach
        </ul>
    </div>
</section>
