{{-- Ready-made setups for kinds of businesses, and work done by hand. Data: App\Services\SalesSite::services(). --}}
@extends('layouts.public')
@php($name = config('platform.name'))
@section('title', 'Services for your kind of business')
@section('description', 'Ready-made setups for shops, clinics, salons, coaches and restaurants: a site, a booking page and a chatbot that already work together.')
@section('content')
<section class="sale-hero sale-hero--mint"><div class="wrap">
    <div class="sale-hero__say"><h1>Ready-made for your business.</h1><p class="sale-lead">Say what you do and {{ $name }} makes the site, the booking page and the chatbot for it. They are connected from the start, and you can change all of it.</p>
        <div class="sale-actions"><a class="btn btn--action btn--lg" href="{{ route('auth.register.show') }}">Start free</a>@if ($done)<a class="btn btn--lg sale-btn--line" href="#done-for-you">Have it done for you</a>@else<a class="btn btn--lg sale-btn--line" href="{{ url(\App\Platform\FunnelPages::PRICING) }}">See plans and prices</a>@endif</div></div>
    <div class="sale-hero__pics">@include('sales.partials.shot', ['pic' => ['site-business', 'A site on the Business Professional template'], 'first' => true])<div>@include('sales.partials.shot', ['pic' => ['book-phone', 'A booking page on a phone'], 'phone' => true])</div></div>
</div></section>
<nav class="fun-kinds" aria-label="Kinds of businesses"><div class="wrap">@foreach ($setups as $key => $setup)<a href="#{{ $key }}">{{ $setup['name'] }}</a>@endforeach</div></nav>
<section class="sale-sec"><div class="wrap sale-rows">
    @foreach ($setups as $key => $setup)
    <div class="sale-row" id="{{ $key }}"><div><h2>{{ $setup['name'] }}</h2><p class="sale-lead">{{ $setup['say'] }}</p>
        <ul class="sale-ticks">@foreach ($setup['parts'] as $part)<li><x-icon name="check" /><span>{{ $part }}</span></li>@endforeach</ul>
        <p><a class="btn" href="{{ route('start.setup', $key) }}">Set up my {{ ['shop' => 'shop', 'clinic' => 'clinic', 'salon' => 'salon', 'coach' => 'practice', 'restaurant' => 'restaurant'][$key] ?? 'business' }}</a></p></div>
        @include('sales.partials.shot', ['pic' => $setup['picture']])</div>
    @endforeach
</div></section>
@if ($done)
<section class="sale-sec sale-sec--white" id="done-for-you"><div class="wrap sale-stack">
    <div><h2>Done for you</h2><p class="sale-lead">No time to set it up? We do it by hand and write to you at the email address of your account.</p></div>
    <div class="fun-done">@foreach ($done as $service)
        <article><div><h3>{{ $service['name'] }}</h3>@if ($service['summary'])<p>{{ $service['summary'] }}</p>@endif</div><p class="fun-done__price"><strong>{{ $service['price'] }}</strong> once, with a plan</p><a class="btn btn--action btn--lg" href="{{ url('/cart') }}?addon={{ $service['id'] }}">Add to cart</a></article>
    @endforeach</div>
</div></section>
@endif
<section class="sale-sec sale-sec--navy"><div class="wrap sale-stack">
    <h2>From sign-up to open</h2>
    <ol class="fun-way"><li><h3>Say what you do</h3><p>Choose your kind of business and give it a name.</p></li><li><h3>Tick what you want</h3><p>Site, booking page, chatbot: each part can be left out.</p></li><li><h3>Make it yours</h3><p>Change words, pictures, hours and answers in a private draft.</p></li><li><h3>Publish</h3><p>Nothing is public until you say so.</p></li></ol>
</div></section>
@include('sales.partials.faq', ['faq' => [
    ['My business is not on the list. Can I use it?', 'Yes. The setups only save you time. Every part can also be made on its own, for any kind of business.'],
    ['Can I change what was made?', 'Yes. The site, the booking page and the chatbot are ordinary ones, with nothing locked.'],
    ['Does the chatbot know my business at once?', 'It knows its job, and you teach it your prices, hours and answers. It speaks to visitors after you have published something.'],
    ['What does a setup cost?', 'The setup itself is free. A plan gives you more room: more products, meeting types, chatbots and people.'],
]])
@include('sales.partials.closing', ['close' => ['Name it and look around', 'Your draft stays private until you publish.'], 'cta' => 'Start free'])
@endsection
