@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'What sells where')
@use('App\Services\Inventory\SalesReport')
@use('App\Support\Money')
@use('Illuminate\Support\Str')
@php
    $money = static fn (int $minor): string => Money::format($minor, $filters['currency']);
    // Whole amounts are easier to compare; the file has the paise.
    $round = static fn (int $minor): string => Money::format((int) round($minor / 100) * 100, $filters['currency']);
    $base = array_filter(['workspace' => $workspace->id, 'period' => $filters['period'], 'channel' => $filters['channel'], 'currency' => count($currencies) > 1 ? $filters['currency'] : null]);
    $change = static fn (?float $by): string => $by === null ? '' : (abs($by) < 0.5 ? 'Same as before' : ($by > 0 ? '+' : '−').number_format(abs($by), 0).'% against before');
    $period = Str::lower(SalesReport::PERIODS[$filters['period']]);
@endphp
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>What sells where, and what it earns you.</p></div></div>
@include('inventory.partials.nav', ['tab' => 'analytics'])

@if (! $any)
    <div class="empty">
        <h2>No sales to show yet</h2>
        <p>Sales are counted from the moment a store or marketplace is connected. Own stores bring their older orders with them, and for Meesho, Myntra and others you can upload old order files.</p>
        <a class="btn" href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Connect a store or marketplace</a>
    </div>
@else
<form method="GET" class="inv-filters" aria-label="Choose what to show" data-filters>
    <input type="hidden" name="workspace" value="{{ $workspace->id }}">@if ($filters['sort'] !== 'value')<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
    <div class="field field--short"><label class="label" for="an-period">Period</label><select class="select" id="an-period" name="period">@foreach (SalesReport::PERIODS as $key => $label)<option value="{{ $key }}" @selected($filters['period'] === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="field field--short"><label class="label" for="an-channel">Store or marketplace</label><select class="select" id="an-channel" name="channel"><option value="">All of them</option>@foreach ($channels as $id => $name)<option value="{{ $id }}" @selected((int) $filters['channel'] === $id)>{{ $name }}</option>@endforeach</select></div>
    @if (count($currencies) > 1)<div class="field field--short"><label class="label" for="an-currency">Orders in</label><select class="select" id="an-currency" name="currency">@foreach ($currencies as $currency)<option @selected($filters['currency'] === $currency)>{{ $currency }}</option>@endforeach</select></div>@endif
    <noscript><button class="btn btn--secondary">Show</button></noscript>
    @if ($totals->pieces + $totals->back + $totals->undone > 0)@include('inventory.partials.downloads', ['to' => 'inventory.analytics.export', 'with' => $base])@endif
</form>

@if ($totals->pieces + $totals->back + $totals->undone === 0)
    <p class="cal-empty">Nothing was sold in the {{ $period }}{{ $filters['channel'] ? ' here' : '' }}. @if ($filters['period'] !== '12m')<a href="{{ route('inventory.analytics', ['period' => '12m'] + $base) }}">Look at the last 12 months</a>@endif</p>
@else
<x-pages :of="['overview' => 'Overview', 'where' => 'Where it sells', 'products' => 'What sells']" />
<section data-page="overview" class="cal-stats" aria-label="Totals of the {{ $period }}">
    <div class="sheet cal-stat"><span>Sales</span><strong>{{ $round($totals->value) }}</strong>@if ($before)<small>{{ $change(SalesReport::change($totals->value, $before->value)) ?: 'Nothing before that' }}</small>@endif</div>
    <div class="sheet cal-stat"><span>Pieces sold</span><strong>{{ number_format($totals->pieces) }}</strong><small>in {{ number_format($totals->orders) }} {{ Str::plural('order', $totals->orders) }}</small></div>
    <div class="sheet cal-stat"><span>Profit</span>
        @if ($totals->costed === 0)<strong>Not known</strong><small>None of these products has a cost price</small>
        @else<strong>{{ $round($totals->profit) }}</strong><small>@if ($totals->costed < $totals->pieces)From {{ number_format($totals->costed) }} of {{ number_format($totals->pieces) }} pieces: the rest have no cost price @elseif ($totals->costed_value > 0){{ number_format($totals->profit / $totals->costed_value * 100, 0) }}% of what they sold for @endif</small>@endif</div>
    <div class="sheet cal-stat"><span>Sent back or cancelled</span><strong>{{ number_format($totals->back + $totals->undone) }}</strong><small>{{ number_format($totals->back) }} sent back, {{ number_format($totals->undone) }} cancelled</small></div>
</section>

@if ($unlinked > 0)
    <div class="alert alert--warn" role="note"><x-icon name="alert" /><span><strong>{{ number_format($unlinked) }} sold {{ Str::plural('piece', $unlinked) }} {{ $unlinked === 1 ? 'is' : 'are' }} not linked to a product.</strong> Link the listing, and its sales count for the product too, with their profit. <a href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Link it</a></span></div>
@endif

@php($measure = $totals->value > 0 ? 'value' : 'pieces')
@php($top = \App\Support\ChartScale::top(max(array_column($days, $measure)), $measure === 'value' ? 100 : 1))
@php($say = static fn (int $n): string => $measure === 'value' ? Money::short($n, $filters['currency']) : number_format($n))
@php($step = ['7d' => 1, '30d' => 7, '13w' => 3, '12m' => 1][$filters['period']])
<section data-page="overview" class="sheet cal-sheet">
    <h2>{{ $measure === 'value' ? 'Sales' : 'Pieces sold' }} {{ ['7d' => 'by day', '30d' => 'by day', '13w' => 'by week', '12m' => 'by month'][$filters['period']] }}</h2>
    <figure class="inv-chart">
        <div class="inv-chart__plot">
            @foreach ([$top, intdiv($top, 2), 0] as $line)<span class="inv-chart__line" style="bottom:{{ $line / $top * 100 }}%"><i>{{ $say($line) }}</i></span>@endforeach
            <ul class="inv-chart__cols" aria-hidden="true">
                @foreach ($days as $i => $c)
                    <li tabindex="-1" @class(['is-late' => $i >= count($days) / 2])>
                        @if ($c[$measure] > 0)<span class="inv-chart__col" style="height:{{ round($c[$measure] / $top * 100, 2) }}%"></span>@endif
                        <span class="inv-chart__tip"><strong>{{ $c['title'] }}</strong>{{ $money($c['value']) }}<br>{{ number_format($c['pieces']) }} {{ Str::plural('piece', $c['pieces']) }}</span>
                        @if ($i % $step === 0)<span class="inv-chart__when">{{ $c['label'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </figure>
    <details class="inv-more"><summary>Show these numbers as a table</summary>
        <table class="table inv-small"><caption class="sr-only">Sales in the {{ $period }}</caption><thead><tr><th scope="col">When</th><th scope="col" class="r">Pieces</th><th scope="col" class="r">Sales</th></tr></thead><tbody>
            @foreach (array_reverse($days) as $c)<tr><td>{{ $c['title'] }}</td><td class="r">{{ number_format($c['pieces']) }}</td><td class="r">{{ $money($c['value']) }}</td></tr>@endforeach
        </tbody></table>
    </details>
</section>

<section data-page="where" class="sheet cal-sheet">
    <h2>Where it sells</h2>
    <table class="table table--stack inv-table inv-where-table">
        <caption class="sr-only">Sales of each store and marketplace in the {{ $period }}</caption>
        <thead><tr><th scope="col">Store or marketplace</th><th scope="col" class="r">Sales</th><th scope="col" class="r">Pieces</th><th scope="col" class="r">Orders</th><th scope="col" class="r">Profit</th><th scope="col" class="r">Sent back</th>@if ($before)<th scope="col" class="r">Against before</th>@endif</tr></thead>
        <tbody>
        @php($widest = max(1, $totals->value > 0 ? $sold->max('value') : $sold->max('pieces')))
        @foreach ($sold as $id => $row)
            <tr>
                <td><strong>{{ $row->channel->name }}</strong>@if ($row->channel->removed_at) <span class="hint">disconnected</span>@endif
                    <span class="inv-bar" aria-hidden="true"><i style="width:{{ round(($totals->value > 0 ? $row->value : $row->pieces) / $widest * 100, 2) }}%"></i></span></td>
                <td class="r" data-label="Sales">{{ $round($row->value) }}<div class="hint">{{ number_format($row->share, 0) }}% of all</div></td>
                <td class="r" data-label="Pieces">{{ number_format($row->pieces) }}</td>
                <td class="r" data-label="Orders">{{ number_format($row->orders) }}</td>
                <td class="r" data-label="Profit">@if ($row->costed){{ $round($row->profit) }}@if ($row->costed < $row->pieces)<div class="hint">from {{ number_format($row->costed) }} pieces</div>@endif @else<span class="hint">Not known</span>@endif</td>
                <td class="r" data-label="Sent back">{{ number_format($row->back) }}</td>
                @if ($before)<td class="r" data-label="Against before">@if ($row->change === null)<span class="hint">New</span>@else<span @class(['inv-plus' => $row->change >= 0.5, 'inv-minus' => $row->change <= -0.5])>{{ abs($row->change) < 0.5 ? 'Same' : ($row->change > 0 ? '+' : '−').number_format(abs($row->change), 0).'%' }}</span>@endif</td>@endif
            </tr>
        @endforeach
        </tbody>
    </table>
</section>

<section data-page="products" class="sheet cal-sheet" id="products">
    <h2>What sells</h2>
    <nav class="inv-pills" aria-label="Order the products by">
        @foreach (SalesReport::SORTS as $key => $label)<a href="{{ route('inventory.analytics', $base + array_filter(['sort' => $key === 'value' ? null : $key])) }}#products" @if ($filters['sort'] === $key) aria-current="true" @endif>{{ $label }}</a>@endforeach
    </nav>
    @if ($products->isEmpty())
        <p class="hint">Nothing sold in this time is linked to a product.</p>
    @else
    <table class="table table--stack inv-table">
        <caption class="sr-only">Products sold in the {{ $period }}, {{ Str::lower(SalesReport::SORTS[$filters['sort']]) }} first</caption>
        <thead><tr><th scope="col">Product</th><th scope="col">Pieces sold where</th><th scope="col" class="r">Pieces</th><th scope="col" class="r">Sales</th><th scope="col" class="r">Profit</th><th scope="col" class="r">Sent back</th></tr></thead>
        <tbody>
        @foreach ($products as $row)
            <tr>
                <td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $row->item_id) }}">{{ $row->name }}</x-open><span>{{ $row->sku }}@if ($row->archived_at) · archived @endif</span></div></div></td>
                <td data-label="Where"><span class="inv-where">@forelse ($row->where as $w)<a href="{{ route('inventory.analytics', ['channel' => $w['id']] + $base) }}">{{ $w['name'] }}&nbsp;<strong>{{ number_format($w['pieces']) }}</strong></a>@empty<span class="hint">All sent back</span>@endforelse</span></td>
                <td class="r" data-label="Pieces">{{ number_format($row->pieces) }}</td>
                <td class="r" data-label="Sales">{{ $round($row->value) }}</td>
                <td class="r" data-label="Profit">@if ($row->costed){{ $round($row->profit) }}@if ($row->costed_value > 0)<div class="hint">{{ number_format($row->profit / $row->costed_value * 100, 0) }}%</div>@endif @elseif ($row->pieces && $row->is_bundle)<span class="hint">Give its products a cost</span>@elseif ($row->pieces && $row->cost_minor === null)@include('inventory.partials.cost', ['id' => $row->item_id, 'name' => $row->name, 'currency' => $row->currency])@elseif ($row->pieces)<span class="hint">Cost is in {{ $row->currency }}</span>@else –@endif</td>
                <td class="r" data-label="Sent back">{{ number_format($row->back) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @include('inventory.partials.pages', ['rows' => $products])
    @endif
    <p class="hint inv-foot">Products nobody bought are not in this list. You find them under <a href="{{ route('inventory.reorder', ['workspace' => $workspace->id, 'show' => 'still']) }}">Reorder, Not selling</a>.</p>
</section>

<details class="inv-more inv-how"><summary>How these numbers are counted</summary>
    <ul>
        <li>A piece counts as sold on the day it was ordered. Orders not paid yet, cancelled pieces and orders sent back do not count.</li>
        <li>Sales are the prices the buyers paid for the products. Shipping is not in them, and marketplace fees and tax are not taken off.</li>
        <li>Profit is that price less what the product costs you. The cost saved with the sale is used, or today's cost when there was none yet.</li>
        <li>@if ($before)“Before” is the same length of time just before the one you chose.@else There is no comparison yet, because your orders do not go back far enough.@endif</li>
        <li>Marketplaces connected directly bring orders from the day you started them. Own stores bring up to two years of older orders. For the others, upload their older order files.</li>
    </ul>
</details>
@endif
@endif
@endsection
