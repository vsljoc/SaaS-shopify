{{-- One parcel: where it is, what can be done, and the whole log of its order. --}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'parcels'])
@section('title', 'Parcel of '.$parcel->order_number)
@use('App\Shipping\ParcelStates')
@section('content')
@php([$colour, $words] = $parcel->badge())
<div class="page-head"><div><p><a class="link" href="{{ route('admin.parcels.index', $tenant->id) }}">Parcels</a></p><h1>{{ $parcel->order_number }}</h1>
<div class="order-meta"><span class="badge {{ $colour ? 'badge--'.$colour : '' }}">{{ $words }}</span>@tool('orders')<a class="link" href="{{ route('admin.orders.show', [$tenant->id, $parcel->order_id]) }}">Open the order</a>@endtool</div></div>
<div class="page-head__actions">
@if (! $parcel->isClosed())@tool('parcels.refresh')<form method="POST" action="{{ route('admin.parcels.refresh', [$tenant->id, $parcel->uid]) }}">@csrf<button class="btn btn--secondary">Refresh</button></form>@endtool @endif
@if ($parcel->awb && ! $parcel->isClosed() && $parcel->state !== ParcelStates::RETURNING)@tool('parcels.labels')<a class="btn" href="{{ route('admin.parcels.label', [$tenant->id, $parcel->uid]) }}" target="_blank" rel="noopener">Print label</a>@endtool @endif
@if ($parcel->state === ParcelStates::FAILED)<a class="btn" href="{{ route('admin.parcels.create', [$tenant->id, $parcel->order_id]) }}">Send it again</a>@endif
</div></div>
@if ($errors->any())<div class="alert alert--bad" style="margin-bottom:20px" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>
@elseif ($parcel->last_error)<div class="alert {{ $parcel->state === ParcelStates::FAILED ? 'alert--bad' : 'alert--warn' }}" style="margin-bottom:20px" role="note"><x-icon name="alert" /><span>{{ $parcel->last_error }}</span></div>@endif
<div class="grid-rail"><div class="stack">
@if ($parcel->state === ParcelStates::CHECKING && $parcel->isOurs())
<section class="panel" aria-labelledby="c-h"><div class="panel__head"><h2 id="c-h">We are checking this one</h2></div><div class="panel__body"><p>BharatShip gave no clear answer. We look it up there for you. Nothing is booked twice, and your money comes back if there is no parcel.</p></div></section>
@elseif ($parcel->state === ParcelStates::CHECKING)
<section class="panel" aria-labelledby="c-h"><div class="panel__head"><h2 id="c-h">Is it booked?</h2></div><div class="panel__body">
<p>The courier gave no clear answer. We keep looking it up, and book nothing twice. You can settle it now: sign in at {{ $parcel->account->label() }} and search for <strong class="num">{{ $parcel->reference }}</strong>.</p>
<p><a class="btn" href="#found">It is there</a> <a class="btn btn--secondary" href="#missing">It is not there</a></p>
<form class="stack" id="found" data-job="It is there" data-job-note="{{ $parcel->order_number }} at {{ $parcel->account->label() }}" data-then="We follow this parcel from now on|The order shows this tracking number" @if ($errors->has('awb')) data-job-open @endif method="POST" action="{{ route('admin.parcels.settle', [$tenant->id, $parcel->uid]) }}">@csrf<input type="hidden" name="found" value="yes">
<div class="field"><label class="label" for="awb">Tracking number</label><input class="input" id="awb" name="awb" maxlength="60" required pattern="[A-Za-z0-9\-]+" value="{{ old('awb') }}" data-miss="Enter the tracking number shown there." data-wrong="Letters, numbers and hyphens only."></div>
<div class="form-actions"><button class="btn">Save</button></div></form>
<form class="stack" id="missing" data-job="It is not there" data-job-note="{{ $parcel->order_number }} at {{ $parcel->account->label() }}" data-then="The order can be sent again|The fee goes back to the wallet" method="POST" action="{{ route('admin.parcels.settle', [$tenant->id, $parcel->uid]) }}">@csrf<input type="hidden" name="found" value="no">
<p>Say this only after you searched there. If the parcel exists after all, it could be sent twice.</p><div class="form-actions"><button class="btn">It is not there</button></div></form>
</div></section>
@endif
<section class="panel" aria-labelledby="l-h"><div class="panel__head"><h2 id="l-h">Log of this order</h2></div><div class="panel__body">
@if (! $shown)<p>Logs are shown for {{ \App\Services\Shipping\ParcelLog::SHOWN_DAYS }} days after an order is placed. This order is older.</p>
@elseif ($log->isEmpty())<p>Nothing yet.</p>
@else @include('admin.parcels.log')<p class="hint">Logs are shown for {{ \App\Services\Shipping\ParcelLog::SHOWN_DAYS }} days after an order is placed.</p>@endif
</div></section></div>
<aside class="stack rail" aria-label="About the parcel"><section class="panel" aria-labelledby="p-h"><div class="panel__head"><h2 id="p-h">Parcel</h2></div><div class="panel__body">@include('admin.parcels.facts')
@if ($parcel->canBeCancelled())@tool('parcels.cancel')<form class="status-stop" method="POST" action="{{ route('admin.parcels.cancel', [$tenant->id, $parcel->uid]) }}" data-confirm="{{ $parcel->awb ? $parcel->account->label().' is told not to pick it up.' : 'It is not booked any more.' }} The order stays, and can be sent again." data-confirm-title="Cancel this parcel?" data-confirm-ok-label="Cancel the parcel" data-confirm-cancel-label="Keep it" data-confirm-danger>@csrf
<p>Possible until it is picked up.</p><button class="btn btn--danger btn--sm">Cancel parcel</button></form>@endtool @endif
</div></section></aside></div>
@endsection
