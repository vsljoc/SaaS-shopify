{{-- Sending several orders together. Each is booked on its own, one after the other. --}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'parcels'])
@section('title', 'Send orders')
@use('App\Support\Money')
@use('App\Services\Shipping\ParcelOrders')
@section('content')
@php($why = $orders->mapWithKeys(fn ($o) => [$o->id => ParcelOrders::problem($o)]))
@php($fee = max($fees['prepaid'], $fees['cod']))
@php($needs = array_values(array_filter([
    $accounts->isEmpty() ? ['ok' => false, 'text' => $hasAccounts ? 'None of your courier accounts can be used right now.' : 'Connect your courier account first.', 'fix' => ['Courier accounts', route('admin.couriers.index', $tenant->id)]] : null,
    $fees['blocked'] ? ['ok' => false, 'text' => 'Sending parcels is switched off for your account. Please ask support.'] : null,
])))
<div class="page-head"><div><p><a class="link" href="{{ route('admin.parcels.index', $tenant->id) }}">Parcels</a></p><h1>Send orders</h1><p>Orders that are paid or cash on delivery and have no parcel yet, oldest first. Each one is booked on its own, so a problem with one never stops the others.</p></div></div>
@if ($errors->any())<div class="alert alert--bad" style="margin-bottom:20px" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
<x-needs :items="$needs" />
@if ($orders->isEmpty())<div class="empty"><h2>Nothing to send</h2><p>New orders show here once they are paid or confirmed.</p></div>
@else
<form method="POST" action="{{ route('admin.parcels.bulk.store', $tenant->id) }}">@csrf
@if ($more)<p class="hint">These are the oldest {{ $orders->count() }}. Send them first, then the next ones show.</p>@endif
<div class="table-wrap"><table class="table table--stack"><caption class="sr-only">Orders to send</caption><thead><tr><th scope="col">Send</th><th scope="col">Placed</th><th scope="col">To</th><th scope="col">Weight</th><th scope="col">Payment</th><th scope="col" class="r">Total</th></tr></thead><tbody>
@foreach ($orders as $o)
<tr><td data-label="Send"><label class="check"><input type="checkbox" name="orders[]" value="{{ $o->id }}" @disabled($why[$o->id]) @checked(! $why[$o->id] && (! old('_token') || in_array((string) $o->id, old('orders', []), true)))><span>{{ $o->order_number }}</span></label>@if ($why[$o->id])<div class="hint">{{ $why[$o->id] }} @tool('orders')<a class="link" href="{{ route('admin.orders.show', [$tenant->id, $o->id]) }}">Open it</a>@endtool</div>@endif</td>
<td data-label="Placed">{{ $o->created_at->local()->format('j M, H:i') }}</td><td data-label="To">{{ $o->shipping_name }}<div class="hint">{{ $o->shipping_city }} {{ $o->shipping_postal_code }}</div></td>
<td data-label="Weight">{{ number_format($grams[$o->id]) }} g</td><td data-label="Payment">{{ ParcelOrders::cash($o) > 0 ? 'Cash on delivery' : 'Paid' }}</td><td data-label="Total" class="r">{{ Money::format($o->total_minor) }}</td></tr>
@endforeach
</tbody></table></div>
@if ($needs === [])
<section class="sheet cal-sheet"><div class="field"><label class="label" for="account">Send with</label><select class="select" id="account" name="account" required>@foreach ($accounts as $a)<option value="{{ $a->id }}" @selected((int) old('account') === $a->id)>{{ $a->name }}{{ $a->name === $a->label() ? '' : ' ('.$a->label().')' }}{{ $a->isTest() ? ', test mode' : '' }}</option>@endforeach</select><p class="hint">With the usual box of that account, and the weight shown above. An order that needs another box is sent from its own page.@if ($accounts->contains(fn ($a) => $a->isOurs())) Studio Courier takes the cheapest courier for each order, and its price comes out of your wallet when it is booked.@endif</p></div></section>
<div class="savebar"><span class="state">{{ $fee > 0 ? 'Our fee for each order: '.Money::format($fees['prepaid']).' prepaid, '.Money::format($fees['cod']).' cash on delivery. Your wallet has '.Money::format($money).'.' : 'No fee from us.' }}</span><div class="form-actions" style="margin:0"><button class="btn">Send the ticked orders</button></div></div>
@endif
</form>
@endif
@endsection
