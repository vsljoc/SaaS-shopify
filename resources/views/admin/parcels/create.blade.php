{{-- Sending one order with a courier account of the seller. --}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'parcels'])
@section('title', 'Send '.$order->order_number)
@use('App\Support\Money')
@section('content')
@php($bad = collect($needs)->isNotEmpty())
@php($box = ($accounts->firstWhere('id', (int) old('account')) ?? $accounts->first())?->setting('box', []) ?? [])
<div class="page-head"><div><p><a class="link" href="{{ route('admin.orders.show', [$tenant->id, $order->id]) }}">{{ $order->order_number }}</a></p><h1>Send {{ $order->order_number }}</h1><p>To {{ $order->shipping_name }}, {{ $order->shipping_city }} {{ $order->shipping_postal_code }}. {{ $cash > 0 ? 'The courier collects '.Money::format($cash).'.' : 'Already paid, nothing to collect.' }}</p></div></div>
@if ($errors->any())<div class="alert alert--bad" style="margin-bottom:20px" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
<x-needs :items="$needs" />
@if (! $bad)
<form method="POST" action="{{ route('admin.parcels.store', [$tenant->id, $order->id]) }}">@csrf
<div class="settings">
<section class="settings__row" aria-labelledby="s-who"><div class="settings__label"><h2 id="s-who">Courier</h2><p>@if ($accounts->contains(fn ($a) => $a->isOurs()))With Studio Courier you pay the delivery from your wallet. With an account of your own, that courier bills you.@else Your own account. The courier bills you for the delivery.@endif</p></div><div class="settings__panel">
<div class="field"><label class="label" for="account">Send with</label><select class="select" id="account" name="account" required>@foreach ($accounts as $a)<option value="{{ $a->id }}" @selected((int) old('account') === $a->id)>{{ $a->name }}{{ $a->name === $a->label() ? '' : ' ('.$a->label().')' }}{{ $a->isTest() ? ', test mode' : '' }}</option>@endforeach</select></div>
</div></section>
<section class="settings__row" aria-labelledby="s-box"><div class="settings__label"><h2 id="s-box">Parcel</h2><p>Couriers charge for what they measure, so enter the packed parcel.</p></div><div class="settings__panel">
<div class="field"><label class="label" for="grams">Weight in grams</label><input class="input" id="grams" name="grams" type="number" inputmode="numeric" min="1" max="50000" required value="{{ old('grams', $grams) }}" data-miss="Enter the weight." data-wrong="From 1 to 50000 grams."><p class="hint">Added up from your products. One without a weight counts as {{ \App\Services\Shipping\ParcelOrders::GRAMS }} g.</p></div>
<div class="field-row field-row--3">@foreach (['length' => ['Length', 20], 'width' => ['Width', 15], 'height' => ['Height', 10]] as $side => [$label, $usual])<div class="field"><label class="label" for="{{ $side }}">{{ $label }} in cm</label><input class="input" id="{{ $side }}" name="{{ $side }}" type="number" inputmode="numeric" min="1" max="200" required value="{{ old($side, $box[$side] ?? $usual) }}" data-miss="Enter this side." data-wrong="From 1 to 200 cm."></div>@endforeach</div>
</div></section>
@if ($quote)
<section class="settings__row" aria-labelledby="s-price"><div class="settings__label"><h2 id="s-price">Prices of {{ $quote['name'] }}</h2><p>For this weight and size. Check again after you change them.</p>@if ($accounts->firstWhere('id', $quote['account'])?->isOurs())<p>Taken from your wallet when it is booked. {{ ($hold ?? 0) > 0 ? 'Some more is held in case the parcel comes back, and returned when it is delivered.' : '' }}</p>@endif</div><div class="settings__panel"><input type="hidden" name="quoted" value="{{ $quote['account'] }}">
@if (! $quote['goes'])<p>{{ $quote['name'] }} does not deliver to {{ $quote['pincode'] }}{{ $cash > 0 ? ' with cash on delivery' : '' }}.</p>
@elseif ($quote['options'] === [])<p>{{ $quote['name'] }} delivers to {{ $quote['pincode'] }}. It gives no price here; the one in your contract counts.</p>
@else<fieldset class="field"><legend class="label">Service</legend><div class="choice-grid">@foreach ($quote['options'] as $o)<label class="check"><input type="radio" name="option" value="{{ $o['id'] }}" @checked($loop->first)><span>{{ $o['name'] }}@if ($o['minor'] !== null), {{ Money::format($o['minor']) }}@endif @if ($o['days']), {{ $o['days'] }}@endif</span></label>@endforeach</div></fieldset>@endif
</div></section>
@endif
</div>
<div class="savebar"><span class="state">{{ $accounts->contains(fn ($a) => $a->isOurs()) ? 'Your wallet has '.Money::format($money).' to spend.'.($fee > 0 ? ' Our fee with your own courier: '.Money::format($fee).'.' : '') : ($fee > 0 ? 'Our fee: '.Money::format($fee).' from your wallet ('.Money::format($money).' there).' : 'No fee from us.') }}</span><div class="form-actions" style="margin:0">@tool('parcels.quotes')<button class="btn btn--secondary" formaction="{{ route('admin.parcels.quote', [$tenant->id, $order->id]) }}">Check price</button>@endtool<button class="btn">Send this order</button></div></div>
</form>
@endif
@endsection
