{{-- Platform console → one parcel, with its log until the day it is deleted. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-parcels'])
@section('title', 'Parcel of '.$parcel->order_number)
@use('App\Services\Shipping\ParcelLog')
@section('content')
@php([$colour, $words] = $parcel->badge())
<div class="page-head"><div><p><a class="link" href="{{ route('platform.parcels.all') }}">All parcels</a></p><h1>{{ $parcel->order_number }}</h1><div class="order-meta"><span class="badge {{ $colour ? 'badge--'.$colour : '' }}">{{ $words }}</span><span>{{ $parcel->site?->store_name }}</span>@if ($payer)<a class="link" href="{{ route('platform.parcels.person', $payer->id) }}">{{ $payer->name }}</a>@endif</div></div></div>
@if ($parcel->last_error)<div class="alert alert--warn" style="margin-bottom:20px" role="note"><x-icon name="alert" /><span>{{ $parcel->last_error }}</span></div>@endif
<div class="grid-rail"><section class="panel" aria-labelledby="l-h"><div class="panel__head"><h2 id="l-h">Log of this order</h2></div><div class="panel__body">
<p class="hint">{{ ParcelLog::isShown($parcel) ? 'The store sees this until '.$parcel->order_placed_at->addDays(ParcelLog::SHOWN_DAYS)->local()->format('j M Y').'.' : 'The store no longer sees this.' }} It is deleted on {{ $parcel->order_placed_at->addDays(ParcelLog::KEPT_DAYS)->local()->format('j M Y') }}.</p>
@if ($log->isEmpty())<p>Nothing is kept.</p>@else @include('admin.parcels.log')@endif</div></section>
<aside class="stack rail" aria-label="About the parcel"><section class="panel" aria-labelledby="p-h"><div class="panel__head"><h2 id="p-h">Parcel</h2></div><div class="panel__body">@include('admin.parcels.facts')</div></section></aside></div>
@endsection
