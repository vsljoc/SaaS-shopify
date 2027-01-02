{{-- Plans, add-ons and a full comparison. Data: App\Services\SalesSite::pricing(). --}}
@extends('layouts.public')
@section('title', 'Plans and prices')
@section('description', 'Start free without a card, or choose a plan for a store, a website, a chatbot, a booking page or all of them. Monthly or yearly, in rupees.')
@section('content')
<section class="sale-sec fun-prices"><div class="wrap sale-stack">
    <div><h1>Plans and prices</h1>@php($trial = app(\App\Services\Billing\Trials::class)->days())<p class="sale-lead">{{ $trial ? 'Try any plan free for '.$trial.' days, without a card.' : 'Start free and add a plan when you need more room.' }} {{ config('platform.name') }} takes no fee on your orders.</p></div>
    @include('sales.partials.plans')
</div></section>
@if ($addons)
<section class="sale-sec sale-sec--white"><div class="wrap sale-addons"><div><h2>Add-ons</h2><p>They sit on top of a plan. Bought in the middle of a period, they cost only their part of it.</p></div>
    <dl>@foreach ($addons as $addon)<div><dt><span>{{ $addon['name'] }}</span><span class="num nowrap">{{ $addon['price'] }}</span></dt>@if ($addon['summary'])<dd>{{ $addon['summary'] }}</dd>@endif</div>@endforeach</dl></div></section>
@endif
@if ($compare)
<section class="sale-sec"><div class="wrap sale-stack">
    <h2>Compare everything</h2>
    @foreach ($compare as $kind => $set)
    <details class="fun-compare" @if ($loop->first) open @endif><summary>{{ \App\Services\Billing\WalletBilling::KINDS[$kind] }}<x-icon name="chevron-down" /></summary>
        <div class="fun-compare__scroll" tabindex="0" role="region" aria-label="Comparison: {{ \App\Services\Billing\WalletBilling::KINDS[$kind] }}"><table>
            <thead><tr><th scope="col">What you get</th><th scope="col">Free</th>@foreach ($set['names'] as $plan)<th scope="col">{{ $plan }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($set['rows'] as $label => $cells)<tr><th scope="row">{{ $label }}</th>@foreach ($cells as $cell)<td>@if ($cell === null)<span aria-hidden="true">–</span><span class="sr-only">No</span>@elseif ($cell === 'Yes')<x-icon name="check" /><span class="sr-only">Yes</span>@else{{ $cell }}@endif</td>@endforeach</tr>@endforeach</tbody>
        </table></div></details>
    @endforeach
</div></section>
@endif
@include('sales.partials.faq', ['faq' => \App\Platform\FunnelPages::questions()])
@include('sales.partials.closing', ['close' => ['Not sure yet?', 'Start free and choose a plan later. Your work stays where it is.'], 'cta' => 'Start free'])
@endsection
