@extends('layouts.storefront')
@use('App\Support\Money')
@use('App\Support\Stock')
@use('Illuminate\Support\Str')

@php
    $stock = (int) $product->stock_quantity;
    $stockState = Stock::state($stock);
    $maxQty = max(1, min(99, $stock));
    $price = Money::format($product->price_minor, $product->currency ?? 'INR');
    $image = $product->image_path ? global_asset('storage/'.$product->image_path) : null;
    $fit = ($content['image_fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
    $reviewCount = $reviews['count'];
    $reviewAverage = $reviews['average'];
    $qtyValue = min($maxQty, max(1, (int) old('quantity', 1)));
    $qtyError = $errors->first('quantity') ?: $errors->first('product_id');
@endphp

@section('title', $product->name)
@section('description', Str::limit($product->description, 150))

@section('content')
<div class="wrap">
    <nav aria-label="Breadcrumb">
        <ol class="sf-crumbs sfc-crumbs">
            <li><a href="{{ url('/') }}#shop">Shop</a></li>
            <li><span aria-current="page">{{ $product->name }}</span></li>
        </ol>
    </nav>

    <div class="sf-pdp sfc-pdp">
        <div class="sf-pdp__media" style="--fit:{{ $fit }}">
            @if ($image)
                <img src="{{ $image }}" alt="{{ $product->name }}" width="800" height="800">
            @else
                <div class="sf-card__ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</div>
            @endif
        </div>

        <div class="sf-buy">
            <div class="sfc-buy-head">
                <h1 class="display">{{ $product->name }}</h1>
                <p class="sf-buy__price">{{ $price }}</p>
                @if ($reviewCount > 0)
                    <a class="sfc-rating-link" href="#reviews"><span class="sfc-rating" style="--r:{{ $reviewAverage }}" aria-hidden="true"></span><span>{{ number_format($reviewAverage, 1) }} out of 5 · {{ $reviewCount }} {{ Str::plural('review', $reviewCount) }}</span></a>
                @endif
            </div>

            <p class="sf-buy__stock {{ $stockState === 'low' ? 'sf-buy__stock--low' : ($stockState === 'out' ? 'sf-buy__stock--out' : '') }}">{{ Stock::label($stock) }}</p>

            @if ($stockState !== 'out')
                <form class="sfc-buy-form" id="buy" method="POST" action="{{ route('storefront.cart.add') }}">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    <div class="sf-qty sfc-qty">
                        <button type="button" data-step="-1" aria-label="One fewer" aria-controls="qty">−</button>
                        <label class="sr-only" for="qty">Quantity</label>
                        <input id="qty" name="quantity" type="number" inputmode="numeric" min="1" max="{{ $maxQty }}" value="{{ $qtyValue }}" @if ($qtyError) aria-invalid="true" aria-describedby="qty-error" @endif>
                        <button type="button" data-step="1" aria-label="One more" aria-controls="qty">+</button>
                    </div>
                    <button class="sf-btn" type="submit">Add to cart</button>
                </form>
                @if ($qtyError)<p class="sf-error" id="qty-error" role="alert">{{ $qtyError }}</p>@endif
            @else
                <form class="sfc-buy-form sfc-buy-form--single" aria-label="Sold out">
                    <button class="sf-btn" type="button" disabled>Sold out</button>
                </form>
                @if (filled($content['contact_email'] ?? null))
                    <p class="sfc-buy-note">This piece has sold out. To ask when it's back, write to <a href="mailto:{{ $content['contact_email'] }}">{{ $content['contact_email'] }}</a>.</p>
                @endif
            @endif

            <p class="sf-buy__desc">{{ $product->description }}</p>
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
                        <p class="sfc-fine">{{ $review->customer->name ?? 'Customer' }} · {{ $review->created_at->format('M Y') }}@if ($review->is_verified_purchase) · Verified purchase @endif</p>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>

@if (($moreProducts ?? collect())->isNotEmpty())
    <section class="sf-section sf-section--surface" aria-labelledby="more-title">
        <div class="wrap">
            <div class="sf-head"><h2 class="sf-h2 display" id="more-title">More from the collection</h2><a class="sf-link" href="{{ url('/') }}#shop">See everything</a></div>
            <ul class="sf-grid" role="list">
                @foreach ($moreProducts as $other)
                    @php
                        $otherImg = \App\Support\SiteContent::imageUrl($other);
                        $otherStock = Stock::state((int) $other->stock_quantity);
                    @endphp
                    <li><article class="sf-card">
                        <div class="sf-card__media" style="--fit:{{ $content['image_fit'] ?? 'cover' }}">
                            @if ($otherImg)<img src="{{ $otherImg }}" alt="{{ $other->name }}" width="800" height="800" loading="lazy">@else<span class="sf-card__ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($other->name, 0, 1)) }}</span>@endif
                            @if ($otherStock !== 'in')<span class="sf-card__flag {{ $otherStock === 'out' ? 'sf-card__flag--out' : '' }}">{{ Stock::label((int) $other->stock_quantity) }}</span>@endif
                        </div>
                        <div class="sf-card__body">
                            <h3><a href="{{ route('tenant.products.show', $other->slug) }}">{{ $other->name }}</a></h3>
                            <p class="sf-card__price"><span>{{ Money::format($other->price_minor) }}</span></p>
                        </div>
                    </article></li>
                @endforeach
            </ul>
        </div>
    </section>
@endif

<div class="sf-sticky-buy sfc-sticky">
    <strong>{{ $price }}</strong>
    @if ($stockState !== 'out')
        <button class="sf-btn" type="submit" form="buy">Add to cart</button>
    @else
        <button class="sf-btn" type="button" disabled>Sold out</button>
    @endif
</div>
@endsection
