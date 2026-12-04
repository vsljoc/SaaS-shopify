@extends('layouts.storefront')
@use('App\Support\Money')
@use('App\Support\Stock')
@use('Illuminate\Support\Str')

@php
    $units = (int) $lines->sum(fn ($line) => $line->item->quantity);
    $total = (int) $lines->sum(fn ($line) => $line->totalMinor());
    $checkoutPath = route('storefront.checkout', [], false);
    $lineErrors = collect($errors->getMessages())->filter(fn ($messages, $key) => str_starts_with((string) $key, 'items.'));
    $otherErrors = collect($errors->getMessages())->reject(fn ($messages, $key) => str_starts_with((string) $key, 'items.'))->flatten();
@endphp

@section('title', 'Cart')

@section('content')
<div class="sf-page">
    <div class="wrap">
        @if ($lines->isEmpty())
            <div class="sf-empty sfc-empty sfc-empty--center">
                <h1 class="display">Your cart is empty</h1>
                <p>Have a look around the shop and add what you like.</p>
                <div class="sfc-actions" style="margin-top:8px">
                    <a class="sf-btn" href="{{ url('/') }}#shop">Continue shopping</a>
                    @if (auth('storefront')->check())<a class="sf-link" href="{{ route('storefront.orders') }}">See your past orders</a>@endif
                </div>
            </div>
        @else
            <h1 class="sf-page__title display">Your cart</h1>

            @if (session('success'))
                <p class="sf-alert sf-alert--ok sfc-flash" role="status">{{ session('success') }}</p>
            @endif
            @if (session('error') || $lineErrors->isNotEmpty() || $otherErrors->isNotEmpty())
                <div class="sf-alert sf-alert--bad sfc-flash" role="alert">
                    <p>{{ session('error') ?? 'Some items in your cart need attention.' }}</p>
                    @foreach ($otherErrors as $message)<p>{{ $message }}</p>@endforeach
                </div>
            @endif

            <div class="sf-two">
                <section aria-labelledby="lines-title">
                    <h2 class="sr-only" id="lines-title">Items in your cart</h2>
                    <ul class="sf-lines" role="list">
                        @foreach ($lines as $line)
                            @php
                                $item = $line->item;
                                $product = $line->product;
                                $variantTitle = $line->variantTitle();
                                $image = $line->imageUrl();
                                $warning = $errors->first('items.'.$item->id) ?: $line->problemMessage();
                                $lowStock = ! $warning && $product && Stock::state($line->stock()) === 'low';
                                $canChange = $product && in_array($line->problem, [null, 'over_stock'], true);
                                $warnId = 'line-'.$item->id.'-note';
                                $link = $product && $line->problem !== 'unavailable'
                                    ? route('tenant.products.show', array_filter([$product->slug, 'variant' => $variantTitle !== null ? $line->variant?->id : null]))
                                    : null;
                                $fullName = $line->name().($variantTitle !== null ? ', '.$variantTitle : '');
                            @endphp
                            <li class="sf-line">
                                <div class="sf-line__img">
                                    @if ($image)<img src="{{ $image }}" alt="" width="176" height="176" loading="lazy">@else<div class="sf-card__ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($line->name(), 0, 1)) }}</div>@endif
                                </div>
                                <div>
                                    <div class="sf-line__top">
                                        <h3>@if ($link)<a href="{{ $link }}">{{ $line->name() }}</a>@else{{ $line->name() }}@endif</h3>
                                        <span class="num">{{ Money::format($line->totalMinor()) }}</span>
                                    </div>
                                    @if ($variantTitle !== null)<p class="sf-line__meta sfc-variant">{{ $variantTitle }}</p>@endif
                                    <p class="sf-line__meta">{{ Money::format($item->unit_price_minor) }} each</p>
                                    @if ($warning)
                                        <p class="sfc-line-warn sfc-line-warn--bad" id="{{ $warnId }}">{{ $warning }}</p>
                                    @elseif ($lowStock)
                                        <p class="sfc-line-warn" id="{{ $warnId }}">{{ Stock::label($line->stock()) }}</p>
                                    @endif
                                    <div class="sf-line__actions">
                                        @if ($canChange)
                                            <form method="POST" action="{{ route('storefront.cart.update', $item->id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <div class="sf-qty sfc-qty">
                                                    <button type="button" data-step="-1" aria-label="One fewer {{ $fullName }}" aria-controls="q{{ $item->id }}" @disabled($item->quantity <= 1)>−</button>
                                                    <label class="sr-only" for="q{{ $item->id }}">Quantity of {{ $fullName }}</label>
                                                    <input id="q{{ $item->id }}" name="quantity" type="number" inputmode="numeric" min="1" max="{{ max($line->maxQuantity(), $item->quantity) }}" value="{{ $item->quantity }}" data-autosubmit @if ($warning) aria-invalid="true" @endif @if ($warning || $lowStock) aria-describedby="{{ $warnId }}" @endif>
                                                    <button type="button" data-step="1" aria-label="One more {{ $fullName }}" aria-controls="q{{ $item->id }}" @disabled($item->quantity >= $line->maxQuantity())>+</button>
                                                </div>
                                                <noscript><button class="sf-remove" type="submit">Update</button></noscript>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('storefront.cart.remove', $item->id) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="sf-remove" type="submit">Remove<span class="sr-only"> {{ $fullName }}</span></button>
                                        </form>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <a class="sf-link sfc-continue" href="{{ url('/') }}#shop">Continue shopping</a>
                </section>

                <aside class="sf-panel sf-summary" aria-labelledby="sum-title">
                    <h2 id="sum-title">Order summary</h2>
                    <dl class="sf-totals">
                        <div><dt>Subtotal, {{ $units }} {{ Str::plural('item', $units) }}</dt><dd>{{ Money::format($total) }}</dd></div>
                        <div class="total"><dt>Total</dt><dd>{{ Money::format($total) }}</dd></div>
                    </dl>
                    <div class="sfc-summary-actions">
                        @if ($hasProblems)
                            <button class="sf-btn sf-btn--block" type="button" disabled>Check out</button>
                            <p>Fix the items marked above to check out.</p>
                        @elseif (auth('storefront')->check())
                            <a class="sf-btn sf-btn--block" href="{{ route('storefront.checkout') }}">Check out</a>
                        @else
                            <a class="sf-btn sf-btn--block" href="{{ route('storefront.login', ['redirect' => $checkoutPath]) }}">Sign in to check out</a>
                            <p>New here? <a href="{{ route('storefront.register', ['redirect' => $checkoutPath]) }}">Create an account</a>. You need one to place an order and follow it.</p>
                        @endif
                    </div>
                </aside>
            </div>
        @endif
    </div>
</div>
@endsection
