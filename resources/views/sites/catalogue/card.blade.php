{{--
    One product card (listings, search, related products, catalogue sections).
    $card: App\Site\Catalogue\ProductCard::make(); optional $eager (first card), $excerpt (editorial
    text line), $fit ('cover'|'contain'), $cue (card button character), $sizes (srcset sizes).
--}}
@php
    $img = $card['image'];
    $flag = $card['stock'] !== 'in';
@endphp
<li><article class="sf-card">
    <div class="sf-card__media"@if (($fit ?? 'cover') === 'contain') style="--fit:contain"@endif>
        @if ($img)<img src="{{ $img['src'] }}"@if ($img['srcset'] !== '') srcset="{{ $img['srcset'] }}" sizes="{{ $sizes ?? '(min-width: 1200px) 25vw, (min-width: 750px) 33vw, 50vw' }}"@endif alt="{{ $img['alt'] !== '' ? $img['alt'] : $card['name'] }}" width="{{ $img['width'] }}" height="{{ $img['height'] }}"@if ($eager ?? false) fetchpriority="high"@else loading="lazy"@endif decoding="async">@else<span class="sf-card__ph" aria-hidden="true">{{ $card['initial'] }}</span>@endif
        @if ($flag)<span class="sf-card__flag{{ $card['stock'] === 'out' ? ' sf-card__flag--out' : '' }}">{{ $card['stock_label'] }}</span>@endif
    </div>
    <div class="sf-card__body">
        <h3>@if ($card['url'])<a href="{{ $card['url'] }}">{{ $card['name'] }}</a>@else{{ $card['name'] }}@endif</h3>
        @if (($excerpt ?? false) && $card['excerpt'] !== '')<p class="tpl-excerpt">{{ $card['excerpt'] }}</p>@endif
        <p class="sf-card__price cat-card-price"><span class="cat-now">@if ($card['from'])<span class="cat-from">From </span>@endif{{ $card['price'] }}</span>@if ($card['compare'])<s><span class="sr-only">MRP </span>{{ $card['compare'] }}</s><span class="cat-off">{{ $card['off'] }}% off</span>@endif @if (! empty($cue))<span class="sf-card__cue" aria-hidden="true">{{ $cue }}</span>@endif</p>
        @if ($card['dots'] !== [])
            <p class="cat-dots"><span class="sr-only">{{ $card['dot_count'] }} {{ $card['dot_name'] !== '' ? $card['dot_name'] : 'colour' }} options</span>@foreach ($card['dots'] as $hex)<span class="cat-dot" style="--sw:{{ $hex }}" aria-hidden="true"></span>@endforeach @if ($card['dots_more'] > 0)<span aria-hidden="true">+{{ $card['dots_more'] }}</span>@endif</p>
        @endif
    </div>
</article></li>
