@extends('layouts.admin', ['console' => true, 'nav' => 'plans'])
@use('App\Billing\FeatureCatalog')
@use('App\Support\Money')
@use('Illuminate\Support\Carbon')
@section('title', 'Plans & add-ons')
@php
    $kinds = \App\Services\Billing\WalletBilling::KINDS;
    $sites = fn (int $n): string => $n === 0 ? 'Nobody has it' : ($n === 1 ? '1 site has it' : $n.' sites have it');
    $nothing = $plans->isEmpty() && $addons->isEmpty();
    $add = route('platform.plans.suggested');
@endphp
@section('content')
<div class="page-head">
    <div><h1>Plans &amp; add-ons</h1><p>What people can buy. Who bought something keeps its price and limits, whatever you change here.</p></div>
    @unless ($nothing)<div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('platform.plans.costs') }}">Costs &amp; free trial</a><a class="btn btn--secondary" href="{{ route('platform.plans.addons.create') }}" data-job-link="New add-on">New add-on</a><a class="btn" href="{{ route('platform.plans.create') }}" data-job-link="New plan">New plan</a></div>@endunless
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert" style="margin-bottom:20px">{{ $errors->first() }}</div>@endif

@include('billing.plans.losses')

@if ($nothing)
<div class="empty">
    <h2>No plans yet</h2>
    <p>Start with {{ $suggested }} suggested plans and add-ons with prices filled in. They come switched off, so nobody sees them until you say so.</p>
    <form method="POST" action="{{ $add }}">@csrf<button class="btn">Add the suggested ones</button></form>
    <a class="btn btn--ghost" href="{{ route('platform.plans.create') }}" data-job-link="New plan">Make my own</a>
</div>
@elseif ($suggested > 0)
<form class="pl-hint" method="POST" action="{{ $add }}">@csrf<p>{{ $suggested === 1 ? '1 suggested plan or add-on is' : $suggested.' suggested plans and add-ons are' }} not here yet. They come switched off.</p><button class="btn btn--secondary btn--sm">Add {{ $suggested === 1 ? 'it' : 'them' }}</button></form>
@endif

@if ($todo->isNotEmpty())
<section class="sheet cal-sheet" id="to-do" aria-labelledby="todo-h">
    <h2 id="todo-h">To do for customers</h2>
    @foreach ($todo as $job)
    <div class="cal-row"><div class="cal-row__what"><strong>{{ $job->quantity > 1 ? $job->quantity.' × ' : '' }}{{ $job->name }}</strong><span class="hint">{{ $job->workspace }}, {{ $job->buyer }} (<a class="link" href="mailto:{{ $job->email }}">{{ $job->email }}</a>), paid {{ Carbon::parse($job->created_at)->format('j M Y') }}</span></div>
        <form method="POST" action="{{ route('platform.plans.done', $job->id) }}">@csrf @method('PATCH')<button class="btn btn--secondary btn--sm">Mark as done</button></form></div>
    @endforeach
</section>
@endif

@foreach ($kinds as $kind => $title)
@continue(! $plans->has($kind))
<section class="pl" aria-labelledby="kind-{{ $kind }}">
    <h2 id="kind-{{ $kind }}">{{ $title }}</h2>
    <ul role="list" class="pl-list">
    @foreach ($plans[$kind] as $versions)
        @php
            $plan = $versions->firstWhere('active', true) ?? $versions->first();
            $features = $plan->features->keyBy('feature_key');
            $on = collect(FeatureCatalog::DEFINITIONS)->filter(fn ($d, $key) => (bool) $features->get($key)?->enabled);
            $works = $on->only(FeatureCatalog::WORKS);
            $open = collect(FeatureCatalog::LATER)->reject(fn ($key) => $features->has($key));
            $older = $versions->filter(fn ($v) => $v->id !== $plan->id && ($v->active || ($customers[$v->id] ?? 0) > 0));
            $all = $versions->sum(fn ($v) => $customers[$v->id] ?? 0);
        @endphp
        <li class="pl-row" id="plan-{{ $plan->id }}">
            <div class="pl-row__what">
                <p class="pl-row__name">{{ $plan->name }}@if ($plan->highlighted)<span class="badge badge--info">Recommended</span>@endif</p>
                @if ($plan->summary)<p>{{ $plan->summary }}</p>@endif
                <p class="hint">{{ $sites($customers[$plan->id] ?? 0) }}</p>
                @foreach ($older as $old)
                    <form class="pl-old hint" method="POST" action="{{ route('platform.plans.active', $old->id) }}">@csrf @method('PATCH')<input type="hidden" name="active" value="0">Before: {{ Money::format($old->priceFor('INR', 'monthly') ?? 0) }} a month, {{ mb_strtolower($sites($customers[$old->id] ?? 0)) }}@if ($old->active), still on sale <button class="link">Stop selling it</button>@endif</form>
                @endforeach
                <details class="pl-has"><summary><span class="num">{{ $works->count() }}</span> {{ $works->count() === 1 ? 'feature' : 'features' }}</summary>
                    <ul role="list">@foreach ($works as $key => $definition)<li><span>{{ $definition['label'] }}</span><span>{{ FeatureCatalog::formatLimit($key, $features[$key]->limit_quantity) }}</span></li>@endforeach</ul>
                    @if ($open->isNotEmpty())<p class="hint">Older than these, so it does not limit them: {{ $open->map(fn ($key) => FeatureCatalog::label($key))->implode(', ') }}. Edit the plan to set them.</p>@endif
                </details>
            </div>
            <p class="pl-row__price"><span><b>{{ Money::format($plan->priceFor('INR', 'monthly') ?? 0) }}</b> a month</span><span>{{ Money::format($plan->priceFor('INR', 'annual') ?? 0) }} a year</span><span class="hint">{{ Money::format($plan->priceFor('USD', 'monthly') ?? 0, 'USD') }} / {{ Money::format($plan->priceFor('USD', 'annual') ?? 0, 'USD') }}</span>
                @php($keep = $costs->left(\App\Services\Billing\PlanCosts::of($plan), $plan->priceFor('INR', 'annual'), 'annual'))
                <span class="{{ $keep === null || $keep < 0 ? 'error' : 'hint' }}">{{ $keep === null ? 'No limit, so the cost is not known' : ($keep < 0 ? 'Loses '.Money::format(-$keep).' a month at worst' : 'You keep '.Money::format($keep).' a month at worst') }}</span></p>
            <div class="pl-row__do">
                <form class="pl-sale" method="POST" action="{{ route('platform.plans.active', $plan->id) }}">@csrf @method('PATCH')<input type="hidden" name="active" value="0"><label><span class="switch"><input type="checkbox" name="active" value="1" data-autosubmit @checked($plan->active)><span></span></span>{{ $plan->active ? 'On sale' : 'Off' }}<span class="sr-only">: {{ $plan->name }}</span></label><noscript><button class="btn btn--secondary btn--sm">Save</button></noscript></form>
                <div class="cal-row__do">
                    <a class="btn btn--secondary btn--sm" href="{{ route('platform.plans.edit', $plan->id) }}" data-job-link="Edit {{ $plan->name }}">Edit<span class="sr-only"> {{ $plan->name }}</span></a>
                    <form method="POST" action="{{ route('platform.plans.copy', $plan->id) }}">@csrf<button class="btn btn--secondary btn--sm">Copy<span class="sr-only"> {{ $plan->name }}</span></button></form>
                    @if ($all === 0)<form method="POST" action="{{ route('platform.plans.destroy', $plan->id) }}" data-confirm="Nobody has {{ $plan->name }} now. Old receipts keep its name." data-confirm-title="Delete {{ $plan->name }}?" data-confirm-danger data-confirm-ok-label="Delete">@csrf @method('DELETE')<button class="btn btn--ghost btn--sm">Delete<span class="sr-only"> {{ $plan->name }}</span></button></form>@endif
                </div>
            </div>
        </li>
    @endforeach
    </ul>
</section>
@endforeach

@unless ($nothing)
<section class="pl" id="add-ons" aria-labelledby="addons-h">
    <h2 id="addons-h">Add-ons</h2>
    @if ($addons->isEmpty())
        <p class="hint">None yet. An add-on is more of one thing, or a service you do yourself, on top of any plan. <a class="link" href="{{ route('platform.plans.addons.create') }}" data-job-link="New add-on">Make one</a></p>
    @else
    <ul role="list" class="pl-list">
    @foreach ($addons as $addon)
        @php($has = $buyers[$addon->id] ?? 0)
        <li class="pl-row" id="addon-{{ $addon->id }}">
            <div class="pl-row__what"><p class="pl-row__name">{{ $addon->name }}</p>@if ($addon->summary)<p>{{ $addon->summary }}</p>@endif
                <p class="hint">{{ $addon->gives() }}{{ $addon->category ? ', only '.mb_strtolower($kinds[$addon->category]) : '' }}. {{ $addon->repeats ? $sites($has) : ($has === 0 ? 'Nobody bought it' : ($has === 1 ? '1 site bought it' : $has.' sites bought it')) }}.</p></div>
            <p class="pl-row__price">@if ($addon->repeats)<span><b>{{ Money::format($addon->monthly_minor) }}</b> a month</span><span>{{ Money::format($addon->annual_minor) }} a year</span>@else<span><b>{{ Money::format($addon->once_minor) }}</b> once</span>@endif</p>
            <div class="pl-row__do">
                <form class="pl-sale" method="POST" action="{{ route('platform.plans.addons.active', $addon->id) }}">@csrf @method('PATCH')<input type="hidden" name="active" value="0"><label><span class="switch"><input type="checkbox" name="active" value="1" data-autosubmit @checked($addon->active)><span></span></span>{{ $addon->active ? 'On sale' : 'Off' }}<span class="sr-only">: {{ $addon->name }}</span></label><noscript><button class="btn btn--secondary btn--sm">Save</button></noscript></form>
                <div class="cal-row__do">
                    <a class="btn btn--secondary btn--sm" href="{{ route('platform.plans.addons.edit', $addon->id) }}" data-job-link="Edit {{ $addon->name }}">Edit<span class="sr-only"> {{ $addon->name }}</span></a>
                    <form method="POST" action="{{ route('platform.plans.addons.copy', $addon->id) }}">@csrf<button class="btn btn--secondary btn--sm">Copy<span class="sr-only"> {{ $addon->name }}</span></button></form>
                    @if (! $addon->repeats || $has === 0)<form method="POST" action="{{ route('platform.plans.addons.destroy', $addon->id) }}" data-confirm="Nobody pays for {{ $addon->name }} now. Old receipts keep its name." data-confirm-title="Delete {{ $addon->name }}?" data-confirm-danger data-confirm-ok-label="Delete">@csrf @method('DELETE')<button class="btn btn--ghost btn--sm">Delete<span class="sr-only"> {{ $addon->name }}</span></button></form>@endif
                </div>
            </div>
        </li>
    @endforeach
    </ul>
    @endif
</section>
<p class="hint pl-foot">What you switch off disappears from the plans page at once. Who has it keeps it, and it still renews. <a class="link" href="{{ route('billing.checkout') }}">See the page as a buyer</a></p>
@endunless
@endsection
