{{-- The cart, without an account. Data: App\Services\SalesCart::read(). --}}
@extends('layouts.buy')
@use('App\Support\Money')
@section('title', 'Your cart')
@section('step', 'cart')
@section('content')
@if (session('status'))<p class="buy-note" role="status">{{ session('status') }}</p>@endif
@if ($errors->any())<p class="buy-note buy-note--bad" role="alert">{{ $errors->first() }}</p>@endif
@if ($cart === null)
<section class="buy-empty"><div><h1>Your cart is empty</h1><p class="sale-lead">Choose a plan first. You can also start free and choose one later.</p>
    <div class="sale-actions"><a class="btn btn--action btn--lg" href="{{ url(\App\Platform\FunnelPages::PRICING) }}">See plans and prices</a><a class="btn btn--secondary btn--lg" href="{{ route('auth.register.show') }}">Start free</a></div></div>
    @include('sales.partials.shot', ['pic' => ['store', 'A store built on '.config('platform.name')], 'first' => true])</section>
@else
@php($months = isset($cart['intervals']['monthly'], $cart['intervals']['annual']) ? 12 * $cart['intervals']['monthly'] - $cart['intervals']['annual'] : 0)
<form class="buy-grid" method="POST" action="{{ url('/cart') }}" data-cart>
    @csrf
    <input type="hidden" name="plan" value="{{ $cart['plan']->id }}">
    <div class="buy-what">
        <h1>Your cart</h1>
        <section class="buy-box" aria-labelledby="the-plan">
            <div class="buy-plan"><div><h2 id="the-plan">{{ $cart['plan']->name }}</h2>@if ($cart['plan']->summary)<p>{{ $cart['plan']->summary }}</p>@endif</div><a class="link" href="{{ url(\App\Platform\FunnelPages::PRICING) }}">Change plan</a></div>
            <fieldset class="buy-when"><legend>How often you pay</legend>
                @foreach (['monthly' => 'Monthly', 'annual' => 'Yearly'] as $key => $word)@isset($cart['intervals'][$key])
                <label><input type="radio" name="interval" value="{{ $key }}" @checked($cart['interval'] === $key)><span>{{ $word }}<b>{{ Money::format($cart['intervals'][$key]) }}</b>@if ($key === 'annual' && $months > 0)<small>You save {{ Money::format($months) }} a year</small>@endif</span></label>
                @endisset @endforeach
            </fieldset>
        </section>
        @if ($cart['offered']->isNotEmpty())
        <section class="buy-box" aria-labelledby="the-more"><h2 id="the-more">Add more if you need it</h2>
            <ul role="list" class="buy-addons">@foreach ($cart['offered'] as $a)
                <li><label for="a-{{ $a->id }}"><strong>{{ $a->name }}</strong>@if ($a->summary)<span>{{ $a->summary }}</span>@endif</label>
                    <span class="buy-addons__price"><b>{{ Money::format($a->each) }}</b> {{ $a->repeats ? ($cart['interval'] === 'annual' ? 'a year' : 'a month') : 'once' }}</span>
                    @if ((int) $a->most === 1)<input class="buy-tick" type="checkbox" id="a-{{ $a->id }}" name="addons[{{ $a->id }}]" value="1" @checked($a->want > 0)>
                    @else<input class="input buy-many" type="number" inputmode="numeric" id="a-{{ $a->id }}" name="addons[{{ $a->id }}]" min="0" max="{{ $a->most ?? 1000 }}" value="{{ $a->want }}">@endif</li>
            @endforeach</ul></section>
        @endif
        <p class="buy-under"><button class="link" type="submit" name="empty" value="1" formnovalidate>Empty the cart</button></p>
    </div>
    <aside class="buy-order" aria-labelledby="the-order"><h2 id="the-order">Your order</h2>
        @include('sales.partials.order')
        <button class="btn btn--action btn--lg btn--block" type="submit" name="checkout" value="1">Go to checkout</button>
        <button class="btn btn--secondary btn--block" type="submit" data-cart-update>Update the total</button>
        <ul class="buy-says">@if ($trial = app(\App\Services\Billing\Trials::class)->days())<li><x-icon name="check" />New here? Try the plan free for {{ $trial }} days first: you choose that on the payment page</li>@endif<li><x-icon name="check" />Renews on {{ $cart['until'] }} for {{ Money::format($cart['renews']) }} from your wallet, unless you stop it</li><li><x-icon name="check" />Your card is never charged by itself</li><li><x-icon name="check" />No fee on your orders</li></ul>
    </aside>
</form>
@endif
@endsection
