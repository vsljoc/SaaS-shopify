@extends('layouts.public')
@php($name = config('platform.name'))
@php($tools = app(\App\Services\SalesSite::class)->tools())
@section('title', 'About')
@section('description', $name.' puts a store or website, one stock, bookings and customer chat into one account.')
@section('content')
<section class="sale-hero sale-hero--sky sale-hero--plain"><div class="wrap"><div class="sale-hero__say">
    <h1>One tool for the shop, the stock room and the front desk.</h1>
    <p class="sale-lead">A small business today sells on its own site and on marketplaces, takes bookings, and answers the same questions all day. That is usually several subscriptions and several sign-ins. {{ $name }} is one.</p>
</div></div></section>
<section class="sale-sec"><div class="wrap sale-row sale-row--top">
    <div><h2>What {{ $name }} is</h2><p class="sale-lead">An account that holds your sites and the tools to run them. You choose which tools you use; your plan decides how much of each.</p>
        <nav class="sale-list" aria-label="Tools">@foreach ($tools as $slug => $tool)<a href="{{ url($slug) }}"><span><strong>{{ $tool['title'] }}</strong><small>{{ $tool['about'] }}</small></span><x-icon name="arrow-right" /></a>@endforeach</nav></div>
    @include('sales.partials.shot', ['pic' => ['dashboard', 'The '.$name.' home screen with the things that need you first']])
</div></section>
<section class="sale-sec sale-sec--white"><div class="wrap sale-stack">
    <div><h2>How we build it</h2><p class="sale-lead">Five rules every screen of {{ $name }} follows.</p></div>
    <div class="sale-faq">
        @foreach ([
            ['Your site is yours alone', 'Each site keeps its products, orders and customers apart from every other site.'],
            ['Nothing goes live by accident', 'You edit a draft and publish when it looks right. The AI assistant answers visitors only from knowledge you have reviewed and published.'],
            ['Your money goes to you', 'Buyers and guests pay into your own payment account. Your '.$name.' plan is a separate bill.'],
            ['Checked before it is saved', 'A screen says what is missing before a job starts, so you don’t meet an error three steps later.'],
            ['It works on the phone', 'Every screen, from the orders desk to the page editor, is built for a phone first.'],
        ] as [$rule, $text])<div><h3>{{ $rule }}</h3><p>{{ $text }}</p></div>@endforeach
    </div>
</div></section>
@if ($company)
<section class="sale-sec"><div class="wrap sale-stack">
    <h2>The people behind it</h2>
    <p class="sale-lead">{{ $name }} is made by {{ $company['name'] }}@if ($company['city'] ?? null) in {{ $company['city'] }}@endif.@if ($company['story'] ?? null) {{ $company['story'] }}@endif</p>
    <p>Write to us at <a class="link" href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>.</p>
</div></section>
@endif
@include('sales.partials.closing', ['close' => ['See it with your own business name on it', 'Create an account, name your first site and look around.'], 'cta' => 'Create your site'])
@endsection
