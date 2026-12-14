{{--
    Trust cards: two to four small cards side by side (stacked on phones). Each shows overlapping round
    pictures or stars, a large figure and a line; a linked card is one link. A figure with digits
    carries [data-sf-count] and counts up when seen (storefront.js), unless "count up" is off.
--}}
@php
    use App\Site\Sections\SectionView as V;

    $id = V::anchor($section, $settings);
    $tag = V::headingTag($index);
    $heading = trim((string) ($settings['heading'] ?? ''));
    $sub = $heading !== '' ? ($tag === 'h1' ? 'h2' : 'h3') : $tag;
    $count = (bool) ($settings['count_up'] ?? true);
@endphp
<section class="sf-section sf-sec-trust {{ V::background($settings['background']) }}" id="{{ $id }}"@if ($heading !== '') aria-labelledby="{{ $id }}-title"@else aria-label="Why guests trust us"@endif>
    <div class="wrap">
        @if ($heading !== '')<div class="sf-head"><div><{{ $tag }} class="sf-h2 display" id="{{ $id }}-title"{!! $ctx->edit('heading') !!}>{{ $heading }}</{{ $tag }}></div></div>@endif
        <ul class="sf-trust sf-trust--{{ count($blocks) }}" role="list">
            @foreach ($blocks as $i => $block)
                @php
                    $b = $block['settings'] ?? [];
                    $pics = array_values(array_filter(array_map(fn ($k) => $ctx->image($b[$k] ?? null), ['image_1', 'image_2', 'image_3', 'image_4'])));
                    $stars = max(0, min(5, (int) ($b['stars'] ?? 0)));
                    $figure = trim((string) ($b['figure'] ?? ''));
                    $digits = $count && preg_match('/\d/', $figure);
                    $href = $ctx->href($b['link'] ?? null);
                @endphp
                <li class="sf-trust__card{{ $href ? ' sf-trust__card--link' : '' }}">
                    @if ($stars > 0)
                        <p class="sf-trust__stars" role="img" aria-label="{{ $stars }} out of 5 stars">@for ($s = 0; $s < 5; $s++)<span class="{{ $s < $stars ? 'is-on' : '' }}" style="--s:{{ $s }}" aria-hidden="true">★</span>@endfor</p>
                    @elseif ($pics)
                        <div class="sf-trust__pics" aria-hidden="true">@foreach ($pics as $p => $img)<span class="sf-trust__pic" style="--p:{{ $p }}">@include('sites.sections.partials.img', ['img' => $img, 'alt' => '', 'sizes' => '56px'])</span>@endforeach</div>
                    @elseif ($ctx->editing)
                        <div class="sf-trust__pics" aria-hidden="true"><span class="sf-trust__pic"{!! $ctx->edit('image_1', $i) !!}><span class="sf-ph"></span></span></div>
                    @endif
                    @if ($figure !== '')
                        <{{ $sub }} class="sf-trust__figure display">@if ($href)<a href="{{ $href }}">@endif<span{!! $ctx->edit('figure', $i) !!}@if ($digits) data-sf-count="{{ $figure }}"@endif>{{ $figure }}</span>@if ($href)</a>@endif</{{ $sub }}>
                    @endif
                    @if (filled($b['text'] ?? ''))<p class="sf-trust__text"{!! $ctx->edit('text', $i) !!}>{{ $b['text'] }}</p>@endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
