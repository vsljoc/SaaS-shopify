{{--
    One product card (listings, search, related products, catalogue sections).
    $card: App\Site\Catalogue\ProductCard::make(); optional $eager (first card), $excerpt (editorial
    text line), $fit ('cover'|'contain'), $cue (card button character), $sizes (srcset sizes).
    Site style (theme.style): featured_label puts the owner's label ("Top seller") on products marked
    featured (it wins over the sale badge); card_shape (body class) rounds the picture or gives it an
    arch top; card_badge puts "Sale", "20% off" or "Hot pick" in the picture's corner
    of a product with an MRP; quick_add adds "Add to cart" (a product without options posts to the
    cart; one with options opens its page). In the editor, previews and the template gallery the
    button shows but goes nowhere.
--}}
@php
    $img = $card['image'];
    $flag = $card['stock'] !== 'in';
    $siteStyle = is_array($ctx->theme['style'] ?? null) ? $ctx->theme['style'] : [];
    $badge = null;
    if ($card['compare'] && $card['stock'] !== 'out') {
        $badge = match ($siteStyle['card_badge'] ?? null) {
            'sale' => 'Sale',
            'off' => $card['off'].'% off',
            'hot' => 'Hot pick',
            default => null,
        };
    }
    // A product the owner marked featured carries the site style's own label ("Top seller").
    $featuredLabel = is_string($siteStyle['featured_label'] ?? null) && $siteStyle['featured_label'] !== '' && ! empty($card['featured']) ? $siteStyle['featured_label'] : null;
    $quick = ($siteStyle['quick_add'] ?? false) === true && $ctx->isStore() && $card['stock'] !== 'out' && app(\App\Services\ToolSwitches::class)->on('orders.checkout');
    $inertCard = $ctx->demo || $ctx->editing || $ctx->preview;
@endphp
<li><article class="sf-card{{ $quick ? ' sf-card--quick' : '' }}">
    <div class="sf-card__media"@if (($fit ?? 'cover') === 'contain') style="--fit:contain"@endif>
        @if ($img)<img src="{{ $img['src'] }}"@if ($img['srcset'] !== '') srcset="{{ $img['srcset'] }}" sizes="{{ $sizes ?? '(min-width: 1200px) 25vw, (min-width: 750px) 33vw, 50vw' }}"@endif alt="{{ $img['alt'] !== '' ? $img['alt'] : $card['name'] }}" width="{{ $img['width'] }}" height="{{ $img['height'] }}"@if ($eager ?? false) fetchpriority="high"@else loading="lazy"@endif decoding="async">@else<span class="sf-card__ph" aria-hidden="true">{{ $card['initial'] }}</span>@endif
        @if ($featuredLabel)<span class="sf-card__badge sf-card__badge--label">{{ $featuredLabel }}</span>@elseif ($badge)<span class="sf-card__badge">{{ $badge }}</span>@endif
        @if ($flag)<span class="sf-card__flag{{ $card['stock'] === 'out' ? ' sf-card__flag--out' : '' }}">{{ $card['stock_label'] }}</span>@endif
    </div>
    <div class="sf-card__body">
        <h3>@if ($card['url'])<a href="{{ $card['url'] }}">{{ $card['name'] }}</a>@else{{ $card['name'] }}@endif</h3>
        @if (($excerpt ?? false) && $card['excerpt'] !== '')<p class="tpl-excerpt">{{ $card['excerpt'] }}</p>@endif
        <p class="sf-card__price cat-card-price"><span class="cat-now">@if ($card['from'])<span class="cat-from">From </span>@endif{{ $card['price'] }}</span>@if ($card['compare'])<s><span class="sr-only">MRP </span>{{ $card['compare'] }}</s><span class="cat-off">{{ $card['off'] }}% off</span>@endif @if (! empty($cue))<span class="sf-card__cue" aria-hidden="true">{{ $cue }}</span>@endif</p>
        @if ($card['dots'] !== [])
            <p class="cat-dots"><span class="sr-only">{{ $card['dot_count'] }} {{ $card['dot_name'] !== '' ? $card['dot_name'] : 'colour' }} options</span>@foreach ($card['dots'] as $hex)<span class="cat-dot" style="--sw:{{ $hex }}" aria-hidden="true"></span>@endforeach @if ($card['dots_more'] > 0)<span aria-hidden="true">+{{ $card['dots_more'] }}</span>@endif</p>
        @endif
        @if ($quick)
            @if ($inertCard || ! $card['id'])
                <span class="sf-card__add" aria-hidden="true"><span class="sf-card__add-icon">+</span> Add to cart</span>
            @elseif ($card['simple'])
                <form class="sf-card__quick" method="POST" action="{{ route('storefront.cart.add') }}">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $card['id'] }}">
                    <button class="sf-card__add" type="submit"><span class="sf-card__add-icon" aria-hidden="true">+</span> Add to cart<span class="sr-only">: {{ $card['name'] }}</span></button>
                </form>
            @elseif ($card['url'])
                <a class="sf-card__add" href="{{ $card['url'] }}">Choose options<span class="sr-only">: {{ $card['name'] }}</span></a>
            @endif
        @endif
    </div>
</article></li>
