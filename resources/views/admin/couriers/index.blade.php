{{-- Store → Courier accounts: what is connected, and what can be. --}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'own-couriers'])
@section('title', 'Courier accounts')
@section('content')
<div class="page-head"><div><h1>Courier accounts</h1><p>{{ isset($open[\App\Platform\CourierCatalog::OURS]) ? 'Use our own delivery service, Studio Courier, without an account, or your own contract with a courier.' : 'Use your own contract with a courier. You enter its keys once.' }} Then send orders from here and see where each parcel is.</p></div></div>
@if ($errors->any())<div class="alert alert--bad" style="margin-bottom:20px" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
@if ($accounts->isNotEmpty())
<section class="sheet cal-sheet" aria-labelledby="a-h"><h2 id="a-h">Connected</h2><ul class="cal-list">
@foreach ($accounts as $a)
@php([$colour, $words] = $a->state())
<li class="cal-row" id="account-{{ $a->id }}"><div class="cal-row__what"><x-open class="cal-row__title" href="{{ route('admin.couriers.edit', [$tenant->id, $a->id]) }}">{{ $a->name }}</x-open><span class="hint">{{ $a->label() }}, picked up in {{ $a->pickup('city') }} {{ $a->pickup('pincode') }}. {{ (int) ($moving[$a->id] ?? 0) }} on their way.</span>@if ($a->last_error)<span class="hint">{{ $a->last_error }}</span>@endif</div>
<span class="badge {{ $colour ? 'badge--'.$colour : '' }}">{{ $words }}</span><div class="cal-row__do"><a class="btn btn--secondary btn--sm" href="{{ route('admin.couriers.edit', [$tenant->id, $a->id]) }}">{{ $a->status === 'problem' ? 'Fix it' : ($a->status === 'setup' ? 'Choose the place' : 'Open') }}</a></div></li>
@endforeach</ul></section>
@endif
<section class="sheet cal-sheet" aria-labelledby="c-h"><h2 id="c-h">{{ $accounts->isEmpty() ? 'Which courier do you use?' : 'Connect another one' }}</h2>
@if ($open === [])<p>No courier can be connected right now.</p>@else
<ul class="cal-list">@foreach ($accounts->contains('courier', \App\Platform\CourierCatalog::OURS) ? \Illuminate\Support\Arr::except($open, \App\Platform\CourierCatalog::OURS) : $open as $key => $c)<li class="cal-row"><div class="cal-row__what"><strong>{{ $c['label'] }}</strong><span class="hint">{{ $c['about'] }}</span></div><div class="cal-row__do"><a class="btn btn--secondary btn--sm" href="{{ route('admin.couriers.create', [$tenant->id, $key]) }}" aria-label="{{ $key === \App\Platform\CourierCatalog::OURS ? 'Use' : 'Connect' }} {{ $c['label'] }}">{{ $key === \App\Platform\CourierCatalog::OURS ? 'Use it' : 'Connect' }}</a></div></li>@endforeach</ul>@endif
<p class="hint">You use another courier? Many of them can be booked through Shiprocket, NimbusPost or iThink Logistics. Or enter the tracking number on the order by hand, which is always free.</p></section>
@endsection
