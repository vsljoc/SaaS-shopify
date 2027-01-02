{{-- The checkout for somebody without an account: who they are, then the payment (billing/checkout). --}}
@extends('layouts.buy')
@use('App\Support\Money')
@section('title', 'Checkout')
@section('step', 'account')
@section('content')
<div class="buy-grid">
    <div class="buy-what">
        <h1>Create your account</h1>
        <p class="sale-lead">You confirm your email next and then pay. Your order waits for you.</p>
        <p class="buy-have">Have an account? <a class="link" href="{{ route('login') }}">Log in and go on with this order</a></p>
        @include('auth.partials.google', ['from' => 'checkout', 'new' => true])
        <form class="buy-box buy-form" method="POST" action="{{ route('auth.register') }}">
            @include('auth.partials.register-fields')
            <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Create account and go on</button></div>
        </form>
    </div>
    <aside class="buy-order" aria-labelledby="the-order"><h2 id="the-order">Your order</h2>
        @include('sales.partials.order')
        <p><a class="link" href="{{ url('/cart') }}">Change the order</a></p>
        <ul class="buy-says">@if ($trial = app(\App\Services\Billing\Trials::class)->days())<li><x-icon name="check" />New here? Try the plan free for {{ $trial }} days first: you choose that on the payment page</li>@endif<li><x-icon name="check" />Nothing is charged on this page</li><li><x-icon name="check" />Renews on {{ $cart['until'] }} for {{ Money::format($cart['renews']) }} from your wallet, unless you stop it</li><li><x-icon name="check" />Your card is never charged by itself</li></ul>
    </aside>
</div>
@endsection
