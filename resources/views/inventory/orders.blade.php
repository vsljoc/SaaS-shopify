@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Orders from all channels')
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>What was sold, from every store and marketplace. Pack and ship an order where it was placed.</p></div></div>
@include('inventory.partials.nav', ['tab' => 'orders'])
<form method="GET" class="inv-filters" role="search" aria-label="Find an order"><input type="hidden" name="workspace" value="{{ $workspace->id }}">
    <div class="field"><label class="sr-only" for="or-q">Order number</label><input class="input" type="search" id="or-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Order number"></div>
    <div class="field field--short"><label class="sr-only" for="or-ch">Store or marketplace</label><select class="select" id="or-ch" name="channel" data-autosubmit><option value="">All channels</option>@foreach ($channels as $id => $name)<option value="{{ $id }}" @selected((int) $filters['channel'] === $id)>{{ $name }}</option>@endforeach</select></div>
    <button class="btn btn--secondary">Search</button>
</form>
@if ($orders->isEmpty())
    <p class="cal-empty">{{ $filters['q'] || $filters['channel'] ? 'No order matches.' : 'No orders yet. They appear here from the moment a store or marketplace is started.' }}</p>
@else
<table class="table table--stack inv-table">
    <caption class="sr-only">Orders, newest first</caption>
    <thead><tr><th scope="col">Order</th><th scope="col">Products</th><th scope="col">State</th><th scope="col" class="r">Total</th></tr></thead>
    <tbody>
    @foreach ($orders as $o)
        @php([$colour, $words] = $o->channel->isSite() ? ($o->status === 'cancelled' ? ['bad', 'Cancelled'] : ['ok', 'Sold']) : $o->state())
        <tr>
            <td>@if ($o->channel->isSite() && ! $o->channel->removed_at && $o->channel->tenant_id)@tool('orders')<a class="row-link" href="{{ route('admin.orders.show', [$o->channel->tenant_id, $o->external_id]) }}">{{ $o->number }}</a>@else<strong>{{ $o->number }}</strong>@endtool @else<strong>{{ $o->number }}</strong>@endif<div class="hint">{{ $o->channel->name }} · {{ $o->ordered_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</div></td>
            <td data-label="Products"><ul class="inv-lines">@foreach ($o->lines as $line)<li>{{ $line->quantity }} × @if ($line->item)<a href="{{ route('inventory.items.show', $line->item_id) }}">{{ $line->item->name }}</a>@else {{ $line->title ?: $line->sku }} <span class="hint">(not linked)</span>@endif @if ($line->cancelled)<span class="hint">{{ $line->cancelled }} cancelled</span>@endif</li>@endforeach</ul></td>
            <td data-label="State"><span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span>@unless ($o->counted)<div class="hint">Before the start, not taken off</div>@endunless</td>
            <td class="r" data-label="Total">{{ \App\Support\Money::format($o->total_minor, $o->currency) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@include('inventory.partials.pages', ['rows' => $orders])
@endif
@endsection
