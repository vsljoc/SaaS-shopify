{{-- Platform console → Parcels → everybody who sends, with their fee and limit. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-parcels'])
@section('title', 'People who send parcels')
@use('App\Support\Money')
@section('content')
<div class="page-head"><div><h1>Parcels</h1><p>Everybody with a courier account or a parcel. Open a person to set another fee, let their wallet go below zero, or stop them.</p></div></div>
@include('platform.parcels.nav', ['tab' => 'people'])
<form class="toolbar act-find" method="GET" data-filters><div class="field"><label class="label" for="q">Find</label><input class="input" id="q" name="q" type="search" maxlength="80" value="{{ $q }}" placeholder="Name or email"></div><div class="field"><label class="label" for="show">Show</label><select class="select" id="show" name="show"><option value="">Everybody</option><option value="own" @selected($show === 'own')>With their own fee or limit</option><option value="blocked" @selected($show === 'blocked')>Stopped</option></select></div><button class="btn btn--secondary">Show</button></form>
@if ($people->isEmpty())<div class="empty"><h2>{{ $q || $show ? 'Nobody found' : 'Nobody sends yet' }}</h2><p>{{ $q || $show ? 'Try another name.' : 'People show here once they connect a courier.' }}</p></div>
@else<div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Person</th><th scope="col" class="r">Parcels</th><th scope="col" class="r">Fees paid</th><th scope="col">Fee for each order</th><th scope="col" class="r">Wallet</th><th scope="col" class="r">May go below zero by</th></tr></thead><tbody>
@foreach ($people as $u)
@php($t = $terms[$u->id])
<tr id="person-{{ $u->id }}"><td data-label="Person"><x-open class="nowrap" href="{{ route('platform.parcels.person', $u->id) }}">{{ $u->name }}</x-open><div class="hint">{{ $u->email }}</div>@if ($t['blocked'])<span class="badge badge--bad">Stopped</span>@endif</td><td data-label="Parcels" class="r">{{ number_format($sent[$u->id]->n ?? 0) }}</td><td data-label="Fees paid" class="r">{{ Money::format((int) ($sent[$u->id]->fees ?? 0)) }}</td>
<td data-label="Fee for each order">{{ Money::format($t['prepaid']) }} prepaid, {{ Money::format($t['cod']) }} COD<div class="hint">{{ $t['own'] ? 'Set for this person' : 'Standard' }}</div></td><td data-label="Wallet" class="r">{{ Money::format((int) ($wallets[$u->id] ?? 0)) }}</td><td data-label="May go below zero by" class="r">{{ $t['credit'] > 0 ? Money::format($t['credit']) : 'Never' }}</td></tr>
@endforeach</tbody></table></div>{{ $people->links() }}@endif
@endsection
