{{-- The platform's home page while its own website does not have one (App\Services\OwnSite). Data: App\Services\SalesSite::home(). --}}
@extends('layouts.public')
@php($name = config('platform.name'))
@section('title', 'Sell, take bookings and answer customers from one place')
@section('description', 'An online store or a website on your own address, one stock for every marketplace, a booking page and an AI assistant for your visitors.')
@section('content')
<section class="sale-hero sale-hero--sky"><div class="wrap">
    <div class="sale-hero__say"><h1>Sell, take bookings and answer customers from one place.</h1>
        <p class="sale-lead">{{ $name }} gives your business an online store or a website on its own address, and the tools to run it: {{ collect(['inventory-management' => 'one stock for every marketplace', 'online-booking' => 'a booking page', 'ai-chatbot' => 'an AI assistant that answers your visitors'])->intersectByKeys($tools)->values()->push('a team with its own rights')->join(', ', ' and ') }}. One sign-in for all of it.</p>
        <div class="sale-actions"><a class="btn btn--action btn--lg" href="{{ route('auth.register.show') }}">Create your site</a><a class="btn btn--lg sale-btn--line" href="#pricing">See plans and prices</a></div></div>
    <div class="sale-hero__pics">@include('sales.partials.shot', ['pic' => ['dashboard', 'The '.$name.' home screen: the things that need you, from orders to send to a visitor waiting for an answer'], 'first' => true])<div>@include('sales.partials.shot', ['pic' => ['store-phone', 'A store built on '.$name.', on a phone'], 'phone' => true])</div></div>
</div></section>
<section class="sale-sec"><div class="wrap sale-stack">
    <div><h2>Tools that share one account</h2><p class="sale-lead">Use one or all of them. They know about each other, so you enter things once.</p></div>
    <div class="sale-cards">
        @foreach ($tools as $slug => $tool)
        <article class="sale-card"><img src="{{ asset('images/marketing/'.$tool['card'][0].'.jpg') }}" alt="" width="1440" height="900" loading="lazy"><div><h3>{{ $tool['title'] }}</h3><p>{{ $tool['card'][1] }}</p><a href="{{ url($slug) }}">See {{ str_starts_with($tool['title'], 'AI') ? $tool['title'] : lcfirst($tool['title']) }} <x-icon name="arrow-right" /></a></div></article>
        @endforeach
        <article class="sale-card sale-card--dark"><div><h3>One home screen for all of it</h3><p>When you sign in, {{ $name }} lists what needs you, the most urgent first: orders to send, products sold out, a visitor waiting for an answer.</p></div></article>
    </div>
</div></section>
<section class="sale-sec sale-sec--navy"><div class="wrap sale-stack">
    <h2>What changes when the tools are joined</h2>
    <div class="sale-also sale-also--orange">
        @isset($tools['inventory-management'])<div><h3>A sale anywhere lowers stock everywhere</h3><p>Sell the last saree on a marketplace and your own store stops offering it. No second spreadsheet.</p></div>@endisset
        @if (isset($tools['ai-chatbot'], $tools['online-booking']))<div><h3>The chat can offer your booking page</h3><p>When a visitor wants to talk, your team sends a booking link inside the chat, and the meeting lands in your calendar.</p></div>@endif
        <div><h3>One team, one set of rights</h3><p>Invite people by email as admin or staff. They sign in with their own account and you remove access in one step.</p></div>
    </div>
</div></section>
<section class="sale-sec" id="pricing"><div class="wrap sale-stack">
    <div><h2>Plans and prices</h2><p class="sale-lead">A plan belongs to what you build: an online store or a business website.</p></div>
    @include('sales.partials.plans')
    @if ($addons)
    <div class="sale-addons"><div><h3>Add only what you need</h3><p>Add-ons sit on top of a plan. Bought in the middle of a period, they cost only their part of it.</p></div>
        <dl>@foreach ($addons as $addon)<div><dt><span>{{ $addon['name'] }}</span><span class="num nowrap">{{ $addon['price'] }}</span></dt>@if ($addon['summary'])<dd>{{ $addon['summary'] }}</dd>@endif</div>@endforeach</dl></div>
    @endif
</div></section>
@include('sales.partials.faq', ['faq' => [
    ['What address will my site have?', 'A name of your choosing on our domain, such as kora-ceramics.'.config('tenancy.platform_domain').'.'],
    ['How do buyers pay my store?', 'You connect your own payment account in the store’s payment settings, so payments go to you, separate from your '.$name.' plan.'],
    ['Do visitors see my unfinished work?', 'No. You edit a draft and preview it in private. Visitors see only the version you publish.'],
    ['Can I change my plan later?', 'Yes. The time you have not used on your old plan is taken off the price of the new one.'],
    ['Who can help me run the site?', 'Invite people by email as an admin or as staff. They sign in with their own account and you can remove them at any time.'],
]])
@include('sales.partials.closing', ['close' => ['Store or website?', 'Either way you get an account, a private draft and your own address.'], 'cta' => 'Create your site'])
@endsection
