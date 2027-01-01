{{--
    Product page (design/pages/store-product-variants.html). From PublicSiteController::product:
    $product (images, options, active variants, categories loaded), $gallery (pictures in order),
    $variantData (App\Site\Catalogue\ProductPage::variantData, also printed as JSON for the
    pickers), $details, $crumbs, $primary (primary category node or null), $related, $reviews,
    $currentUrl, plus the storefront branding.

    The buy form posts product_id, variant_id and quantity to /cart/add. Without script the
    options are a plain list of variants (the <select name="variant_id">); with script the swatches
    and buttons choose the variant and keep that list in step.
--}}
@extends('layouts.storefront')
@use('App\Site\Catalogue\ProductCard')
@use('App\Site\Catalogue\ProductPage')
@use('App\Support\SiteContent')
@use('Illuminate\Support\Str')

@php
    $pick = ProductPage::pickers($variantData);
    $variant = $pick['variant'];
    $hasOptions = $variantData['options'] !== [];
    $soldOut = ! $pick['any_stock'];
    $editorial = \App\Site\Sections\SectionView::tpl($ctx) === 'editorial';
    $words = static fn (array $list): string => count($list) < 2 ? implode('', $list) : implode(', ', array_slice($list, 0, -1)).' and '.end($list);
    $optionWords = $words(array_map(static fn (array $o): string => mb_strtolower($o['name']), $variantData['options']));
    $price = $variant ? $variant['price_label'] : $variantData['price_label'];
    $mrp = $variant ? ($variant['off'] > 0 ? $variant['compare_at_label'] : null) : ($variantData['off'] > 0 ? $variantData['compare_at_label'] : null);
    $off = $variant ? $variant['off'] : $variantData['off'];
    $stockMax = $variant ? $variant['stock'] : max(array_column($variantData['variants'], 'stock'));
    $maxQty = max(1, min(ProductPage::MAX_QUANTITY, $stockMax));
    $qtyValue = min($maxQty, max(1, (int) old('quantity', 1)));
    $buyError = $errors->first('variant_id') ?: ($errors->first('quantity') ?: $errors->first('product_id'));
    if ($variant) {
        $stockText = $variant['stock'] > 0 ? $variant['stock_label'] : ($hasOptions ? 'Sold out in this choice' : 'Sold out');
        $stockClass = $variant['stock'] <= 0 ? 'cat-stock--out' : ($variant['stock_state'] === 'low' ? 'cat-stock--low' : '');
    } else {
        $stockText = $soldOut ? 'Sold out' : 'Choose a '.$words($pick['missing']).' to see availability';
        $stockClass = $soldOut ? 'cat-stock--out' : 'cat-stock--wait';
    }
    $addDisabled = $soldOut || ($variant && $variant['stock'] <= 0);
    $addLabel = $addDisabled ? 'Sold out' : 'Add to cart';
    $canBuy = app(\App\Services\ToolSwitches::class)->on('orders.checkout'); // Platform → Sidebar & tools
    $reviewCount = $reviews['count'];
    $reviewAverage = $reviews['average'];
    $backUrl = count($crumbs) > 1 ? end($crumbs)['url'] : $ctx->pageUrl('shop');
    $backLabel = count($crumbs) > 1 ? end($crumbs)['label'] : 'the shop';
    $description = SiteContent::paragraphs($product->description);
    $json = json_encode($variantData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@endphp

@section('title', filled($product->seo_title) ? $product->seo_title : $product->name)
@section('description', filled($product->seo_description) ? $product->seo_description : Str::limit(filled($product->short_description) ? $product->short_description : (string) $product->description, 155))

@section('content')
<div class="wrap" data-cat-product>
    <script type="application/json" data-cat-json>{!! $json !!}</script>
    <a class="cat-back" href="{{ $backUrl }}">@include('sites.catalogue.glyph', ['name' => 'left'])Back to {{ $backLabel }}</a>
    <nav class="cat-pdp-crumbs" aria-label="Breadcrumb">
        <ol class="sf-crumbs cat-crumbs">
            @foreach ($crumbs as $crumb)<li><a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a></li>@endforeach
            <li><span aria-current="page">{{ $product->name }}</span></li>
        </ol>
    </nav>

    <div class="cat-pdp">
        <div class="cat-gallery{{ count($gallery) > 1 ? ' cat-gallery--thumbs' : '' }}" data-cat-gallery>
            <div class="cat-gallery__track" data-cat-track @if (count($gallery) > 1) tabindex="0" role="region" aria-label="Pictures of {{ $product->name }}. Swipe, or use the arrow keys." @endif>
                @forelse ($gallery as $i => $picture)
                    <figure class="cat-slide" id="g-{{ $i + 1 }}" data-cat-slide><img src="{{ $picture['src'] }}"@if ($picture['srcset'] !== '') srcset="{{ $picture['srcset'] }}" sizes="(min-width: 990px) 56vw, (min-width: 750px) 50vw, 100vw"@endif alt="{{ $picture['alt'] }}" width="{{ $picture['width'] }}" height="{{ $picture['height'] }}"@if ($i === 0) fetchpriority="high"@else loading="lazy"@endif decoding="async"></figure>
                @empty
                    <figure class="cat-slide" data-cat-slide><span class="sf-card__ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span></figure>
                @endforelse
            </div>
            @if (count($gallery) > 1)
                <div class="cat-dots-nav" aria-hidden="true">@foreach ($gallery as $i => $picture)<span data-cat-dot @class(['is-active' => $i === 0])></span>@endforeach</div>
                <ul class="cat-thumbs" role="list" aria-label="Choose a picture">
                    @foreach ($gallery as $i => $picture)
                        <li><a class="cat-thumb" href="#g-{{ $i + 1 }}" data-cat-thumb aria-current="{{ $i === 0 ? 'true' : 'false' }}"><img src="{{ $picture['thumb'] }}" alt="" width="160" height="160" loading="lazy"><span class="sr-only">Picture {{ $i + 1 }} of {{ count($gallery) }}</span></a></li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="cat-buy">
            <div class="cat-buy__head">
                <h1 class="display">{{ $product->name }}</h1>
                @if ($reviewCount > 0)
                    <a class="sfc-rating-link" href="#reviews"><span class="sfc-rating" style="--r:{{ $reviewAverage }}" aria-hidden="true"></span><span>{{ number_format($reviewAverage, 1) }} out of 5 · {{ $reviewCount }} {{ Str::plural('review', $reviewCount) }}</span></a>
                @endif
                @if (filled($product->short_description))<p class="cat-buy__short">{{ $product->short_description }}</p>@endif
            </div>
            <div>
                <p class="cat-pricing"><span class="cat-now" data-cat-price>{{ $price }}</span><s data-cat-mrp @if (! $mrp) hidden @endif>@if ($mrp)MRP {{ $mrp }}@endif</s><span class="cat-off" data-cat-off @if (! $off) hidden @endif>@if ($off){{ $off }}% off @endif</span></p>
                <p class="cat-tax">Prices include GST</p>
            </div>

            @if ($hasOptions)
                <div class="cat-opts">
                    @foreach ($pick['options'] as $i => $option)
                        <fieldset class="cat-opt" data-cat-opt="{{ $i }}">
                            <legend>{{ $option['name'] }}: <span data-cat-chosen>{{ $option['chosen'] ?? 'choose one' }}</span></legend>
                            <div class="cat-opt__list">
                                @foreach ($option['values'] as $value)
                                    @if ($option['swatch'])
                                        <label class="cat-sw" title="{{ $value['label'] }}{{ $value['disabled'] ? ', sold out' : '' }}"><input type="radio" name="cat-opt-{{ $i }}" value="{{ $value['label'] }}" @checked($value['checked']) @disabled($value['disabled'])><span class="cat-sw__dot"@if ($value['swatch']) style="--sw:{{ $value['swatch'] }}"@endif aria-hidden="true"></span><span class="sr-only">{{ $value['label'] }}</span></label>
                                    @else
                                        <label class="cat-ob" title="{{ $value['label'] }}{{ $value['disabled'] ? ', sold out' : '' }}"><input type="radio" name="cat-opt-{{ $i }}" value="{{ $value['label'] }}" @checked($value['checked']) @disabled($value['disabled'])><span>{{ $value['label'] }}</span></label>
                                    @endif
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            @endif

            <p class="cat-stock {{ $stockClass }}" data-cat-stock role="status">{{ $stockText }}</p>

            @if (! $canBuy)
                <p class="sfc-buy-note">This store is not taking orders online right now.@if (filled($content['contact_email'] ?? null)) To order, write to <a href="mailto:{{ $content['contact_email'] }}">{{ $content['contact_email'] }}</a>.@endif</p>
            @else
            <form class="cat-buyform{{ $soldOut && ! $hasOptions ? ' cat-buyform--single' : '' }}" id="buy" method="POST" action="{{ route('storefront.cart.add') }}">
                @csrf
                <input type="hidden" name="product_id" value="{{ $product->id }}">
                @if ($hasOptions)
                    <div class="cat-fallback">
                        <label class="sf-label" for="variant">{{ Str::ucfirst($optionWords) }}</label>
                        <select class="sf-select" id="variant" name="variant_id" data-cat-variant @if ($buyError) aria-invalid="true" aria-describedby="buy-error" @endif>
                            <option value="">Choose a {{ $optionWords }}</option>
                            @foreach ($variantData['variants'] as $choice)
                                <option value="{{ $choice['id'] }}" @selected($variant && $variant['id'] === $choice['id']) @disabled($choice['stock'] <= 0)>{{ $choice['title'] }} · {{ $choice['price_label'] }} · {{ $choice['stock'] > 0 ? $choice['stock_label'] : 'Sold out' }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($variant && $variant['id'] !== null)
                    <input type="hidden" name="variant_id" value="{{ $variant['id'] }}">
                @endif
                @unless ($soldOut && ! $hasOptions)
                    <div class="sf-qty sfc-qty">
                        <button type="button" data-step="-1" aria-label="One fewer" aria-controls="qty">−</button>
                        <label class="sr-only" for="qty">Quantity</label>
                        <input id="qty" name="quantity" type="number" inputmode="numeric" min="1" max="{{ $maxQty }}" value="{{ $qtyValue }}" data-cat-qty @if ($buyError) aria-invalid="true" aria-describedby="buy-error" @endif>
                        <button type="button" data-step="1" aria-label="One more" aria-controls="qty">+</button>
                    </div>
                @endunless
                <button class="sf-btn" type="submit" data-cat-add @disabled($addDisabled)>{{ $addLabel }}</button>
            </form>
            <form class="cat-save" method="POST" action="{{ route('storefront.wishlist.store') }}">@csrf<input type="hidden" name="product_id" value="{{ $product->id }}"><button class="sf-link" type="submit">Save for later</button></form>
            @if (session('success'))<p class="sf-alert sf-alert--ok" role="status">{{ session('success') }}</p>@endif
            <p class="sf-error cat-buyerr" id="buy-error" data-cat-error role="alert" @if (! $buyError) hidden @endif>{{ $buyError }}</p>
            @endif
            @if ($canBuy && $soldOut && filled($content['contact_email'] ?? null))
                <p class="sfc-buy-note">This piece has sold out. To ask when it's back, write to <a href="mailto:{{ $content['contact_email'] }}">{{ $content['contact_email'] }}</a>.</p>
            @endif
            <p class="cat-sku" @if (! ($variant['sku'] ?? null)) hidden @endif>Product code <span data-cat-sku>{{ $variant['sku'] ?? '' }}</span></p>

            @if ($description !== [] || $details !== [])
                <div class="cat-info">
                    @if ($description !== [])
                        <details open><summary>Description</summary><div class="cat-desc">@foreach ($description as $paragraph)<p>{{ $paragraph }}</p>@endforeach</div></details>
                    @endif
                    @if ($details !== [])
                        <details open><summary>Product details</summary><dl class="cat-details">@foreach ($details as $row)<dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd>@endforeach</dl></details>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($reviewCount > 0)
        <section class="sfc-reviews" id="reviews" aria-labelledby="reviews-title">
            <div>
                <h2 class="display" id="reviews-title">Customer reviews</h2>
                <div class="sfc-score"><strong>{{ number_format($reviewAverage, 1) }}</strong><span class="sfc-rating" style="--r:{{ $reviewAverage }}" aria-hidden="true"></span><span class="muted">out of 5 · {{ $reviewCount }} {{ Str::plural('review', $reviewCount) }}</span></div>
                <p class="sfc-fine">Written by customers after their order arrived.</p>
            </div>
            <ol class="sfc-review-list">
                @foreach ($reviews['reviews'] as $review)
                    <li>
                        <span class="sfc-rating" style="--r:{{ (int) $review->rating }}" role="img" aria-label="Rated {{ (int) $review->rating }} out of 5"></span>
                        @if (filled($review->title))<h3>{{ $review->title }}</h3>@endif
                        @if (filled($review->body))<p>{{ $review->body }}</p>@endif
                        <p class="sfc-fine">{{ $review->customer->name ?? 'Customer' }} · {{ $review->created_at->local()->format('M Y') }}@if ($review->is_verified_purchase) · Verified purchase @endif</p>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>

@if ($related->isNotEmpty())
    <section class="cat-related" aria-labelledby="related-title">
        <div class="wrap">
            <div class="sf-head">
                <h2 class="sf-h2 display" id="related-title">You may also like</h2>
                @if ($primary)<a class="tpl-textlink" href="{{ $ctx->pageUrl('shop/'.$primary['path']) }}">More in {{ $primary['name'] }}</a>@endif
            </div>
            <ul class="cat-row" role="list">
                @foreach ($related as $other)
                    @include('sites.catalogue.card', ['card' => ProductCard::make($other, $ctx), 'excerpt' => $editorial, 'sizes' => '(min-width: 990px) 25vw, 45vw'])
                @endforeach
            </ul>
        </div>
    </section>
@endif

@if ($canBuy)
<div class="sf-sticky-buy cat-sticky" data-cat-sticky>
    <div class="cat-sticky__text"><span>{{ $product->name }}</span><strong data-cat-price>{{ $price }}</strong></div>
    <button class="sf-btn" type="submit" form="buy" data-cat-sticky-add @disabled($addDisabled)>{{ $addLabel }}</button>
</div>
@endif
@endsection
