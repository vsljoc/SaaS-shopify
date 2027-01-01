{{-- The sales page of one tool. $page: App\Platform\SalesPages. --}}
@extends('layouts.public')
@section('title', $page['title'])
@section('description', $page['lead'])
@section('content')
<section class="sale-hero sale-hero--{{ $page['tint'] }}"><div class="wrap">
    <div class="sale-hero__say"><h1>{{ $page['h1'] }}</h1><p class="sale-lead">{{ $page['lead'] }}</p>
        <div class="sale-actions"><a class="btn btn--action btn--lg" href="{{ route('auth.register.show') }}">{{ $page['cta'] }}</a><a class="btn btn--lg sale-btn--line" href="#plans">See what each plan includes</a></div></div>
    <div class="sale-hero__pics">@include('sales.partials.shot', ['pic' => $page['hero'], 'first' => true])@isset($page['phone'])<div>@include('sales.partials.shot', ['pic' => $page['phone'], 'phone' => true])</div>@endisset</div>
</div></section>
<section class="sale-facts"><div class="wrap">@foreach ($page['facts'] as [$big, $small])<p><strong>{{ $big }}</strong><span>{{ $small }}</span></p>@endforeach</div></section>
<section class="sale-sec"><div class="wrap sale-rows">
    @foreach ($page['rows'] as [$heading, $text, $points, $pic])
    <div class="sale-row"><div><h2>{{ $heading }}</h2><p class="sale-lead">{{ $text }}</p><ul class="sale-ticks">@foreach ($points as $point)<li><x-icon name="check" /><span>{{ $point }}</span></li>@endforeach</ul></div>@include('sales.partials.shot', ['pic' => $pic])</div>
    @endforeach
</div></section>
<section class="sale-sec sale-sec--white"><div class="wrap sale-stack">
    <h2>{{ $page['also_title'] }}</h2>
    <div class="sale-also">@foreach ($page['also'] as [$heading, $text])<div><h3>{{ $heading }}</h3><p>{{ $text }}</p></div>@endforeach</div>
</div></section>
<section class="sale-sec" id="plans"><div class="wrap sale-stack">
    <h2>{{ $page['plans_title'] }}</h2>
    @include('sales.partials.plans')
    @if ($addons)<p class="sale-more"><strong>Need more?</strong> {{ collect($addons)->map(fn ($a) => $a['name'].' '.$a['price'])->implode(' · ') }}.</p>@endif
</div></section>
@include('sales.partials.faq', ['faq' => $page['faq']])
@include('sales.partials.closing', ['close' => $page['close'], 'cta' => $page['cta']])
@endsection
