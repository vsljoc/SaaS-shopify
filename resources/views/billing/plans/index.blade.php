@extends('layouts.admin', ['console' => true, 'nav' => 'plans'])
@use('App\Billing\FeatureCatalog')
@use('App\Support\Money')
@section('title', 'Plans')

@php
    $categories = ['dynamic_website' => 'Business websites', 'ecommerce' => 'Online stores'];
    $byCategory = $plans->groupBy('category');
    $codeCount = $plans->map(fn ($p) => $p->category.'/'.$p->code)->unique()->count();
    $plural = fn (int $n, string $one, string $many): string => $n.' '.($n === 1 ? $one : $many);
    $price = function ($plan, string $currency, string $interval): string {
        $minor = $plan->priceFor($currency, $interval);

        return $minor === null ? '—' : Money::format($minor, $currency);
    };
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Plans</h1>
            @if ($plans->isNotEmpty())
                <p>{{ $plural($codeCount, 'plan', 'plans') }} in {{ $plural($plans->count(), 'version', 'versions') }}. A site keeps the version it subscribed to, so a price changes only through a new version.</p>
            @else
                <p>What your customers can subscribe to, with prices in rupees and dollars.</p>
            @endif
        </div>
        @if ($plans->isNotEmpty())
            <div class="page-head__actions"><a class="btn" href="{{ route('platform.plans.create') }}" data-job-link="New plan">New plan</a></div>
        @endif
    </div>

    @if ($plans->isEmpty())
        <div class="empty">
            <h2>No plans yet</h2>
            <p>A plan has a price for a month and for a year, in rupees and in dollars, and says what is included.</p>
            <a class="btn" href="{{ route('platform.plans.create') }}" data-job-link="New plan">Create the first plan</a>
        </div>
    @endif

    @foreach ($categories as $category => $title)
        @php
            $versions = $byCategory->get($category, collect());
            $codes = $versions->groupBy('code');
        @endphp
        <section class="plan-cat" @if ($plans->isEmpty()) style="margin-top:32px" @endif aria-labelledby="cat-{{ $category }}">
            <div class="plan-cat__head"><h2 id="cat-{{ $category }}">{{ $title }}</h2><p>{{ $plural($codes->count(), 'plan', 'plans') }}@if ($versions->isNotEmpty()), {{ $plural($versions->count(), 'version', 'versions') }}@endif</p></div>
            @if ($versions->isEmpty())
                <p class="muted" style="padding:14px 0;border-top:1px solid var(--rule);font-size:14px">No versions for {{ mb_strtolower($title) }}.</p>
            @else
                <div class="table-wrap">
                    <table class="table table--stack plans-table">
                        <caption class="sr-only">{{ $title }}: plan versions with prices and included features</caption>
                        <colgroup><col class="col-ver"><col class="col-status"><col class="col-inr"><col class="col-usd"><col></colgroup>
                        <thead><tr><th scope="col">Version</th><th scope="col">Status</th><th scope="col" class="r">INR</th><th scope="col" class="r">USD</th><th scope="col">Includes</th></tr></thead>
                        @foreach ($codes as $code => $planVersions)
                            <tbody>
                                <tr class="plan-row"><th colspan="5" scope="rowgroup">{{ $planVersions->first()->name }}<span>{{ $code }}</span><a class="btn btn--secondary btn--sm" href="{{ route('platform.plans.create', ['from' => $planVersions->first()->id]) }}" data-job-link="New version of {{ $planVersions->first()->name }}">New version<span class="sr-only"> of {{ $planVersions->first()->name }}</span></a></th></tr>
                                @foreach ($planVersions as $plan)
                                    @php
                                        $features = $plan->features->keyBy('feature_key');
                                        $on = collect(FeatureCatalog::DEFINITIONS)->filter(fn ($d, $key) => (bool) $features->get($key)?->enabled);
                                        $off = collect(FeatureCatalog::DEFINITIONS)->reject(fn ($d, $key) => (bool) $features->get($key)?->enabled);
                                        $limits = collect(['products.count', 'staff.seats', 'storage.media_bytes'])
                                            ->filter(fn ($key) => $on->has($key))
                                            ->map(fn ($key) => match ($key) {
                                                'storage.media_bytes' => FeatureCatalog::formatLimit($key, $features[$key]->limit_quantity).' media',
                                                'staff.seats' => $features[$key]->limit_quantity === null ? 'Unlimited staff seats' : $plural($features[$key]->limit_quantity, 'staff seat', 'staff seats'),
                                                default => $features[$key]->limit_quantity === null ? 'Unlimited products' : FeatureCatalog::formatLimit($key, $features[$key]->limit_quantity),
                                            });
                                    @endphp
                                    <tr>
                                        <td class="ver" data-label="Version">Version {{ $plan->version }}<span>{{ $plan->effective_at ? 'Since '.$plan->effective_at->format('j M Y') : 'Created '.$plan->created_at?->format('j M Y') }}</span></td>
                                        <td data-label="Status">@if ($plan->active)<span class="badge badge--ok">Active</span>@else<span class="badge">Inactive</span>@endif</td>
                                        <td class="r" data-label="INR"><div class="price"><b class="num">{{ $price($plan, 'INR', 'monthly') }}</b><span>a month</span><b class="num">{{ $price($plan, 'INR', 'annual') }}</b><span>a year</span></div></td>
                                        <td class="r" data-label="USD"><div class="price"><b class="num">{{ $price($plan, 'USD', 'monthly') }}</b><span>a month</span><b class="num">{{ $price($plan, 'USD', 'annual') }}</b><span>a year</span></div></td>
                                        <td class="feat-cell" data-label="Includes">
                                            <div class="feat-sum">
                                                @if ($limits->isNotEmpty())<span class="limits">{{ $limits->implode(' · ') }}</span>@endif
                                                <details>
                                                    <summary><span class="num">{{ $on->count() }}</span> of {{ count(FeatureCatalog::KEYS) }} features</summary>
                                                    @if ($on->isNotEmpty())
                                                        <ul role="list">
                                                            @foreach ($on as $key => $definition)
                                                                <li><span>{{ $definition['label'] }}</span><span>{{ FeatureCatalog::formatLimit($key, $features[$key]->limit_quantity) }}</span></li>
                                                            @endforeach
                                                        </ul>
                                                    @endif
                                                    @if ($off->isNotEmpty())
                                                        <p class="hint" style="margin-top:6px">Not included: {{ $off->pluck('label')->implode(', ') }}.</p>
                                                    @endif
                                                </details>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            @endif
        </section>
    @endforeach
@endsection
