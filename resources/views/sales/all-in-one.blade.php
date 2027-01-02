{{-- The sales page for all tools together. Data: App\Services\SalesSite::everything(). --}}
@extends('layouts.public')
@php($name = config('platform.name'))
@php($stock = $markets !== [])
@section('title', $stock ? 'Sell everywhere, count once' : 'Shop, bookings and chat in one place')
@section('description', 'An online store, '.($stock ? 'one stock for your marketplaces, ' : '').'a booking page and a chatbot in one account. Start free, without a card.')
@push('head')@vite('resources/js/sales.js')@endpush
@section('content')
<section class="sale-hero fun-hero"><div class="wrap">
    <div class="sale-hero__say"><h1>{{ $stock ? 'Sell everywhere. Count once.' : 'Your whole shop in one place.' }}</h1>
        <p class="sale-lead">{{ $name }} is an online store, {{ $stock ? 'one stock for your marketplaces, ' : '' }}a booking page and a chatbot in one account. Start free, without a card.</p>
        <div class="sale-actions"><a class="btn btn--action btn--lg" href="#plans">Choose a plan</a><a class="btn btn--lg sale-btn--light" href="{{ route('auth.register.show') }}">Start free</a></div>
        @if ($from)<p class="fun-from">Plans from <strong>{{ $from }}</strong>. No fee on your orders.</p>@endif</div>
    <div class="sale-hero__pics">@include('sales.partials.shot', ['pic' => ['dashboard', 'The '.$name.' home screen: orders to send, products sold out and a visitor waiting for an answer'], 'first' => true])<div>@include('sales.partials.shot', ['pic' => ['store-phone', 'A store built on '.$name.', on a phone'], 'phone' => true])</div></div>
</div></section>

@if ($stock)
<section class="sale-sec sale-sec--white"><div class="wrap sale-row">
    <div><h2>Sell one and every count drops</h2><p class="sale-lead">You have four of this saree. Sell one anywhere and see what the other places offer.</p>
        <div class="fun-stock" data-stock="4">
            <p class="fun-stock__what"><strong>Banarasi katan silk saree</strong><span aria-live="polite" data-stock-say>4 in stock</span></p>
            <ul role="list">@foreach (['Your store', ...$markets] as $place)<li><span>{{ $place }}</span><b data-stock-count>4</b><button class="btn btn--secondary" type="button" data-stock-sell="{{ $place }}">Sell one</button></li>@endforeach</ul>
            <button class="link fun-stock__again" type="button" data-stock-again hidden>Put the stock back</button>
        </div>
        <p class="fun-note">This is an example. A marketplace can take a few minutes to show a new number.</p></div>
    @include('sales.partials.shot', ['pic' => ['inventory', 'The stock list: products, where they are sold, and how many you have']])
</div></section>
@endif

<section class="sale-sec"><div class="wrap sale-stack">
    <div><h2>One account in place of {{ ['', 'one tool', 'two', 'three', 'four', 'five'][count($instead)] ?? 'many' }}</h2><p class="sale-lead">Each of these is often a subscription and a sign-in of its own.</p></div>
    <div class="fun-instead">@foreach ($instead as $slug => [$old, $does])
        <a href="{{ url($slug) }}"><img src="{{ asset('images/marketing/'.$tools[$slug]['card'][0].'.jpg') }}" alt="" width="1440" height="900" loading="lazy"><span class="fun-instead__old">{{ $old }}</span><span><strong>{{ $tools[$slug]['title'] }}</strong><small>{{ $does }}</small></span><x-icon name="arrow-right" /></a>
    @endforeach</div>
</div></section>

<section class="sale-sec sale-sec--white"><div class="wrap sale-rows">
    @isset($tools['online-store'])<div class="sale-row"><div><h2>Orders from paid to delivered</h2><p class="sale-lead">New orders come sorted into what to confirm, what to pack and what to ship.</p>
        <ul class="sale-ticks"><li><x-icon name="check" /><span>Razorpay, Stripe, PhonePe, Paytm and cash on delivery</span></li><li><x-icon name="check" /><span>The money goes into your own payment account</span></li><li><x-icon name="check" /><span>Courier and tracking link on every order</span></li></ul></div>@include('sales.partials.shot', ['pic' => ['orders', 'The orders desk: to confirm, to pack and to ship']])</div>@endisset
    @isset($tools['ai-chatbot'])<div class="sale-row"><div><h2>The first reply is written for you</h2><p class="sale-lead">The chatbot answers from what you taught it. When a person is needed, the chat waits in your inbox.</p>
        <ul class="sale-ticks"><li><x-icon name="check" /><span>Only knowledge you reviewed and published</span></li><li><x-icon name="check" /><span>A daily and a monthly credit limit that you set</span></li><li><x-icon name="check" /><span>Take over a chat, and hand it back</span></li></ul></div>@include('sales.partials.shot', ['pic' => ['inbox-chat', 'The chat inbox with a visitor waiting for an answer']])</div>@endisset
    @isset($tools['online-booking'])<div class="sale-row"><div><h2>Guests book while you work</h2><p class="sale-lead">Share one link. Guests pick a free time in their own time zone and get the reminders.</p>
        <ul class="sale-ticks"><li><x-icon name="check" /><span>No account needed to book, move or cancel</span></li><li><x-icon name="check" /><span>Approve requests first if you want to</span></li><li><x-icon name="check" /><span>On your {{ $name }} site or on any other website</span></li></ul></div>@include('sales.partials.shot', ['pic' => ['book-page', 'A public booking page with meeting types to choose from']])</div>@endisset
</div></section>

<section class="sale-sec" id="plans"><div class="wrap sale-stack">
    <div><h2>Choose what you need</h2><p class="sale-lead">Pick a plan now and create your account at the checkout.</p></div>
    @include('sales.partials.plans')
</div></section>
@include('sales.partials.faq', ['faq' => \App\Platform\FunnelPages::questions()])
@include('sales.partials.closing', ['close' => ['Open your shop this week', 'Take a template, add your first products and publish when it looks right.'], 'cta' => 'Start free'])
@endsection
