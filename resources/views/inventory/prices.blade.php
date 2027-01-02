@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Prices')
@section('content')
@php
    $money = fn (?int $minor, ?string $in) => \App\Support\Money::format($minor, $in ?? 'INR');
    $url = fn (string $show) => route('inventory.prices', array_filter(['workspace' => $workspace->id, 'show' => $show, 'q' => $filters['q']]));
    $by = $channels->keyBy('id');
@endphp
<div class="page-head"><div><h1>Prices</h1><p>One price for each product. Every store and marketplace makes its own from it, with the rule you give it.</p></div>@if ($counts['all'])<div class="page-head__actions">@include('inventory.partials.downloads', ['to' => 'inventory.prices.export', 'with' => ['workspace' => $workspace->id]])</div>@endif</div>
@include('inventory.partials.nav', ['tab' => 'prices'])

@if ($counts['all'] === 0)
    <div class="empty">
        <h2>Your products come first</h2>
        <p>Connect a store, and its products come in with their prices. Or add a product by hand.</p>
        <a class="btn" href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Connect a store or marketplace</a>
    </div>
@else
<section class="sheet cal-sheet">
    <h2>Your stores and marketplaces</h2>
    @if ($channels->isEmpty())
        <p class="hint">None is connected yet. <a href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Connect one</a>, then give it a rule here.</p>
    @else
    <ul class="cal-list">
        @foreach ($channels as $c)
            @php([$colour, $words] = $c->priceState())
            <li class="cal-row">
                <div class="cal-row__what">
                    <x-open class="cal-row__title" href="{{ route('inventory.prices.show', $c->id) }}">{{ $c->name }}</x-open>
                    <span class="hint">{{ $c->price_rule === null ? 'It keeps the prices it has.' : \App\Services\Inventory\PriceRule::of($c)->words(\App\Services\Inventory\PriceBook::currency($c)) }}</span>
                    @if ($c->price_error)<span class="error">{{ $c->price_error }}</span>@endif
                </div>
                <span class="inv-row-end">
                    @if ($c->price_rule !== null && $c->check_count)<a class="badge badge--warn" href="{{ route('inventory.prices.show', ['channel' => $c->id, 'show' => 'check']) }}">{{ number_format($c->check_count) }} to check</a>@endif
                    @if ($c->refused_count)<a class="badge badge--bad" href="{{ route('inventory.prices.show', ['channel' => $c->id, 'show' => 'refused']) }}">{{ number_format($c->refused_count) }} not accepted</a>@endif
                    <span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span>
                    <a class="btn btn--secondary btn--sm" href="{{ route('inventory.prices.show', $c->id) }}">{{ $c->price_rule === null ? 'Set up' : 'Open' }}<span class="sr-only"> {{ $c->name }}</span></a>
                </span>
            </li>
        @endforeach
    </ul>
    @endif
</section>

<section class="sheet cal-sheet">
    <h2>Your products</h2>
    <nav class="inv-pills" aria-label="Show">
        @foreach (['' => 'All', 'none' => 'No price yet', 'check' => 'To check', 'under' => 'Below your cost'] as $key => $label)
            @continue($key !== '' && $key !== $filters['show'] && $counts[$key] === 0)
            <a href="{{ $url($key) }}" @if ($filters['show'] === $key) aria-current="true" @endif>{{ $label }} <span>{{ number_format($counts[$key ?: 'all']) }}</span></a>
        @endforeach
    </nav>
    <form method="GET" class="inv-filters" role="search" aria-label="Find a product" data-filters>
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">@if ($filters['show'])<input type="hidden" name="show" value="{{ $filters['show'] }}">@endif
        <div class="field"><label class="sr-only" for="pr-q">Search</label><input class="input" type="search" id="pr-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Name or SKU"></div>
        <button class="btn btn--secondary">Search</button>
        @if ($filters['q'] !== '')<a class="btn btn--ghost" href="{{ route('inventory.prices', array_filter(['workspace' => $workspace->id, 'show' => $filters['show']])) }}">Clear</a>@endif
    </form>
    @if ($items->isEmpty())
        <p class="cal-empty">No product matches.</p>
    @else
    <table class="table table--stack inv-table">
        <caption class="sr-only">Your products and their prices</caption>
        <thead><tr><th scope="col">Product</th><th scope="col" class="r">Costs you</th><th scope="col" class="r">Your price</th><th scope="col">Shown there</th></tr></thead>
        <tbody>
        @foreach ($items as $item)
            @php($cost = $item->costMinor())
            <tr>
                <td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $item->id) }}">{{ $item->name }}</x-open><span>{{ $item->sku }}@if ($item->is_bundle) · bundle @endif</span></div></div></td>
                <td class="r" data-label="Costs you">{{ $cost === null ? '—' : $money($cost, $item->currency) }}</td>
                <td class="r" data-label="Your price">
                    <form class="inv-count" method="POST" action="{{ route('inventory.prices.item', $item->id) }}">@csrf
                        <input type="hidden" name="was" value="{{ $item->price_minor }}">
                        <button class="btn btn--secondary btn--sm">Save</button>
                        <input class="input" name="price" type="number" min="0.01" max="100000000" step="0.01" inputmode="decimal" value="{{ $item->price_minor === null ? '' : $item->price_minor / 100 }}" placeholder="Price" aria-label="Price of {{ $item->name }}, in {{ $item->currency }}" required data-miss="Write its price" @if ($cost) data-warn-under="{{ $cost / 100 }}" data-warn="Less than it costs you ({{ $money($cost, $item->currency) }})." @endif>
                    </form>
                    @if ($item->currency !== 'INR')<div class="hint">{{ $item->currency }}</div>@endif
                    @if ($item->price_minor !== null && $cost !== null && $item->price_minor < $cost)<div class="error">Below your cost</div>@endif
                </td>
                <td data-label="Shown there">
                    <ul class="inv-lines inv-prices">
                    @forelse ($item->listings->unique('id') as $l)
                        @php($c = $by[$l->channel_id])
                        <li><a href="{{ route('inventory.prices.show', ['channel' => $c->id, 'show' => 'all', 'q' => $l->sku]) }}">{{ $c->name }}</a>
                            @if ($c->isByFile()) @php($there = \App\Services\Inventory\Prices::there($c, $item)) {{ $c->price_rule !== null && $there !== null ? $money($there, \App\Services\Inventory\PriceBook::currency($c)).' by file' : 'by file' }}
                            @else {{ $l->price_minor === null ? 'not read yet' : $money($l->price_minor, $l->price_currency) }}
                                @if ($c->price_rule !== null && $l->price_hold !== null && in_array($l->price_hold, \App\Services\Inventory\PriceBook::TO_CHECK, true))<span class="badge badge--warn">{{ \App\Services\Inventory\PriceBook::HOLDS[$l->price_hold][0] }}</span>
                                @elseif ($c->price_rule !== null && $l->price_hold === null && $l->price_target_minor !== null && $l->price_target_minor !== $l->price_minor)<span class="hint">→ {{ $money($l->price_target_minor, \App\Services\Inventory\PriceBook::currency($c, $l)) }}</span>@endif @endif</li>
                    @empty<li class="hint">Nowhere yet</li>@endforelse
                    </ul>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @include('inventory.partials.pages', ['rows' => $items])
    @endif
</section>
@endif
@endsection
