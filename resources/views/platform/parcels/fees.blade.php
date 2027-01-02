{{-- Platform console → Parcels → the fee for everybody. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-parcels'])
@section('title', 'Fee for each order')
@use('App\Support\Rupees')
@section('content')
<div class="page-head"><div><h1>Parcels</h1><p>What you take for each order a customer sends with their own courier. The courier bills them for the delivery itself.</p></div></div>
@include('platform.parcels.nav', ['tab' => 'fees'])
<form method="POST" action="{{ route('platform.parcels.fees.update') }}">@csrf @method('PUT')<div class="settings"><section class="settings__row" aria-labelledby="s-fee"><div class="settings__label"><h2 id="s-fee">Standard fee</h2><p>Comes out of the customer’s wallet when they send an order. It goes back when the parcel is not booked, or is cancelled before pickup.</p></div><div class="settings__panel"><div class="field-row">
@foreach (['prepaid' => 'Prepaid order', 'cod' => 'Cash on delivery order'] as $f => $label)<div class="field"><label class="label" for="{{ $f }}">{{ $label }} <span class="opt">(₹)</span></label><input class="input" id="{{ $f }}" name="{{ $f }}" inputmode="decimal" maxlength="14" required value="{{ old($f, Rupees::forInput($standard[$f])) }}" data-miss="Enter an amount, or 0."></div>@endforeach
</div><p class="hint">0 means free. Entering a tracking number by hand is always free. {{ $own > 0 ? $own.' '.($own === 1 ? 'person has a fee of their own' : 'people have a fee of their own').', and keep it.' : 'You can set another fee for one person under People.' }}</p></div></section></div>
<div class="savebar"><span class="state">{{ $changed ? 'Last changed '.$changed['at']->diffForHumans().($changed['by'] ? ' by '.$changed['by'] : '').'.' : 'Not set yet, so it is free.' }}</span><div class="form-actions" style="margin:0"><button class="btn">Save</button></div></div></form>
@endsection
