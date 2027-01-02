@extends('layouts.pay')
@use('App\Billing\FeatureCatalog')
@use('App\Support\Money')
@section('title', 'Plans')
@php
    $mine = $sub && $sub->price_minor !== null ? $sub : null;
    $perk = ['sites.count', 'products.count', 'staff.seats', 'storage.media_bytes', 'ai.monthly_credits', 'inventory.marketplaces', 'calendar.event_types', 'calendar.video', 'calendar.payments'];
    // Months you do not pay when you pay for a year, when that is the same for every plan.
    $gifts = $plans->filter(fn ($p) => ($p->prices['monthly'] ?? 0) > 0 && isset($p->prices['annual']))->map(fn ($p) => intdiv(12 * $p->prices['monthly'] - $p->prices['annual'], $p->prices['monthly']))->unique();
    $gift = $gifts->count() === 1 && $gifts->first() > 0 ? $gifts->first() : null;
    $unnamed = (string) request()->query('workspace') === '' && $workspaces->count() > 1;
@endphp
@push('head')
<link rel="preconnect" href="https://checkout.razorpay.com">
@vite('resources/js/checkout.js')
@endpush
@section('back')<a class="pay-back" href="{{ route('billing.index', ['workspace' => $workspace->id]) }}"><x-icon name="arrow-left" />Billing</a>@endsection
@section('content')
@if ($plans->isEmpty())
<div class="pay-empty"><h1>No plans yet</h1><p>There is nothing to buy right now. What is free keeps working.</p>
    @can('manage-billing-catalog')<a class="btn" href="{{ route('platform.plans.index') }}">Make plans</a>@endcan</div>
@else
<form class="co" method="POST" action="{{ route('billing.checkout.pay', ['workspace' => $workspace->id]) }}" data-checkout data-interval="{{ $interval }}" data-reference="{{ $reference }}">
    @csrf
    @if ($errors->any())<p class="co-alert" role="alert">{{ $errors->first() }}</p>@elseif (session('status'))<p class="co-alert co-alert--info" role="status">{{ session('status') }}</p>@endif
    <script type="application/json" data-state>@json($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
    <div class="co-main">
        <div class="co-head">
            <h1>{{ $mine ? 'Change your plan' : 'Choose your plan' }}</h1>
            @if ($workspaces->count() > 1)
                <label class="co-site"><span>for</span><select class="select" data-site aria-label="Site">@foreach ($workspaces as $w)<option value="{{ route('billing.checkout', ['workspace' => $w->id]) }}" @selected($w->id === $workspace->id)>{{ $w->name }}</option>@endforeach</select></label>
            @else
                <p>For everything you make here</p>
            @endif
        </div>

        <fieldset class="co-when"><legend class="sr-only">How often you pay</legend>
            @foreach (['monthly' => 'Monthly', 'annual' => 'Yearly'] as $key => $word)
                <label><input type="radio" name="interval" value="{{ $key }}" @checked($interval === $key)><span>{{ $word }}@if ($key === 'annual' && $gift) <b>{{ $gift }} {{ $gift === 1 ? 'month' : 'months' }} free</b>@endif</span></label>
            @endforeach
        </fieldset>

        @php($kinds = $plans->groupBy('category'))
        <fieldset class="co-plans" style="--many: {{ min(3, $kinds->max->count()) }}"><legend class="sr-only">Plan</legend>
            @foreach ($kinds as $kind => $group)
            @if ($kinds->count() > 1)<h2 class="co-kind">{{ \App\Services\Billing\WalletBilling::KINDS[$kind] ?? '' }}</h2>@endif
            @foreach ($group as $p)
                @php($current = $mine?->plan_id === $p->id)
                <label class="co-plan">
                    <input type="radio" name="plan" value="{{ $p->id }}" @checked($p->id === $chosen)>
                    <span class="co-plan__name">{{ $p->name }}@if ($current)<i class="badge badge--ok">Your plan</i>@elseif ($p->highlighted)<i class="badge badge--info">Recommended</i>@endif</span>
                    @foreach (['monthly' => 'a month', 'annual' => 'a year'] as $key => $per)
                        <span class="co-plan__price" data-for="{{ $key }}">@if (isset($p->prices[$key]))<b>{{ $p->prices[$key] > 0 ? Money::format($p->prices[$key]) : 'Free' }}</b>@if ($p->prices[$key] > 0) {{ $per }}@endif @if ($key === 'annual' && $p->prices[$key] > 0)<small>{{ Money::format(intdiv($p->prices[$key], 12)) }} a month</small>@endif @else<small>Not {{ $key === 'annual' ? 'yearly' : 'monthly' }}</small>@endif</span>
                    @endforeach
                    @if ($p->summary)<span class="co-plan__text">{{ $p->summary }}</span>@endif
                    <span class="co-plan__has">
                        @foreach (array_slice(array_values(array_filter($perk, fn ($key) => $p->features->has($key) && in_array($key, \Illuminate\Support\Arr::flatten($works), true))), 0, 7) as $key)
                            <span><x-icon name="check" />{{ FeatureCatalog::line($key, $p->features[$key]->limit_quantity) }}</span>
                        @endforeach
                    </span>
                </label>
            @endforeach
            @endforeach
        </fieldset>

        @if ($works)
        <details class="co-all">
            <summary>Compare everything<x-icon name="chevron-down" /></summary>
            <div class="co-scroll"><table>
                <caption class="sr-only">What each plan has</caption>
                <thead><tr><td></td><th scope="col">Free</th>@foreach ($plans as $p)<th scope="col">{{ $p->name }}</th>@endforeach</tr></thead>
                @foreach ($works as $group => $keys)
                    <tbody><tr><th class="co-group" colspan="{{ $plans->count() + 2 }}" scope="colgroup">{{ $group }}</th></tr>
                    @foreach ($keys as $key)
                        <tr><th scope="row">{{ FeatureCatalog::label($key) }}</th>
                            @foreach ([$free[$key], ...$plans->map(fn ($p) => $p->features->has($key) && $p->features[$key]->limit_quantity !== 0 ? FeatureCatalog::amount($key, $p->features[$key]->limit_quantity) : null)->all()] as $cell)
                                <td>@if ($cell === 'Yes')<x-icon name="check" /><span class="sr-only">Yes</span>@elseif ($cell === null)<span class="co-none" aria-hidden="true">–</span><span class="sr-only">No</span>@else{{ $cell }}@endif</td>
                            @endforeach</tr>
                    @endforeach
                    </tbody>
                @endforeach
            </table></div>
        </details>
        @endif

        @if ($addons->isNotEmpty())
        <fieldset class="co-addons" id="add-more"><legend>Add more <span>if you need it</span></legend>
            <ul role="list">
            @foreach ($addons as $a)
                <li class="co-addon" data-addon="{{ $a->id }}" data-monthly="{{ $a->monthly_minor }}" data-annual="{{ $a->annual_minor }}" data-once="{{ $a->once_minor }}" data-repeats="{{ $a->repeats ? 1 : 0 }}" data-have="{{ $a->have }}" data-most="{{ $a->most }}">
                    <label class="co-addon__what" for="a-{{ $a->id }}"><strong>{{ $a->name }}</strong>@if ($a->summary)<span>{{ $a->summary }}</span>@endif @if ($a->have > 0)<span>You have {{ $a->have === 1 && (int) $a->most === 1 ? 'it' : $a->have }}.</span>@endif</label>
                    <span class="co-addon__price">@if ($a->repeats)<span data-for="monthly"><b>{{ Money::format($a->monthly_minor) }}</b> a month</span><span data-for="annual"><b>{{ Money::format($a->annual_minor) }}</b> a year</span>@else<b>{{ Money::format($a->once_minor) }}</b> once @endif</span>
                    @if ((int) $a->most === 1)
                        <span class="switch"><input type="checkbox" id="a-{{ $a->id }}" @checked($a->start > 0)><span></span></span>
                    @else
                        <span class="co-step"><button type="button" data-less aria-label="One less: {{ $a->name }}">−</button><input type="number" inputmode="numeric" id="a-{{ $a->id }}" min="0" max="{{ $a->most }}" value="{{ $a->start }}"><button type="button" data-more aria-label="One more: {{ $a->name }}">+</button></span>
                    @endif
                </li>
            @endforeach
            </ul>
        </fieldset>
        @endif
    </div>

    <aside class="co-order" aria-labelledby="co-order">
        <h2 id="co-order">Your order</h2>
        <ul role="list" class="co-lines" data-lines></ul>
        <p class="co-total"><span>To pay now</span><b data-total aria-live="polite">₹0</b></p>
        <p class="co-alert" data-no-card hidden>@can('manage-billing-catalog')UPI and card payments are not set up yet: enter your keys under <a class="link" href="{{ route('platform.gateways') }}">Payment gateways</a>. Until then only the wallet can pay.@else Paying by UPI or card is not possible right now, and your wallet does not have enough. Please try again later.@endcan</p>
        @if ($state['closing'])<p class="co-alert">You asked to close your wallet, so nothing can be bought until that is settled.</p>@endif
        <p class="co-alert" data-error role="alert" hidden></p>
        @include('billing.partials.ways')
        <button class="btn btn--action btn--lg btn--block" data-pay disabled><span>Pay</span></button>
        @if ($trial)
        <button class="btn btn--secondary btn--lg btn--block" type="submit" data-trial formaction="{{ route('billing.checkout.trial', ['workspace' => $workspace->id]) }}" formnovalidate><span>Try it free for {{ $trial }} days</span></button>
        <p class="co-say">No card, and it ends by itself. The trial has up to {{ $caps['ai.monthly_credits'] }} AI credits, {{ FeatureCatalog::bytes($caps['storage.media_bytes']) }} for pictures and {{ $caps['staff.seats'] }} people. Add-ons start when you pay.</p>
        @endif
        <noscript><p class="co-alert">Switch on JavaScript in your browser to pay.</p></noscript>
        <p class="co-say" data-say role="status"></p>
        <ul class="co-notes" data-notes></ul>
    </aside>
    <div class="co-bar"><span>To pay now<b data-total>₹0</b></span><button class="btn btn--action" data-pay disabled><span>Pay</span></button></div>
</form>
@endif
@endsection
