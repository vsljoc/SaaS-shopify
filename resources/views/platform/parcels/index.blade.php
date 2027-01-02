{{-- Platform console → Parcels → every parcel. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-parcels'])
@section('title', 'All parcels')
@use('App\Support\Money')
@section('content')
<div class="page-head"><div><h1>Parcels</h1><p>{{ $person ? 'Every parcel '.$person->name.' pays for.' : 'Every parcel of every store.' }} @if ($person)<a class="link" href="{{ route('platform.parcels.all') }}">Show everybody’s</a>@endif</p></div></div>
@include('platform.parcels.nav', ['tab' => 'all'])
@include('admin.parcels.filters', ['storeField' => $store])
@if ($parcels->isEmpty())<div class="empty"><h2>Nothing found</h2><p>No parcel fits what you chose.</p></div>
@else<div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Order</th><th scope="col">Store</th><th scope="col">Sent</th><th scope="col">Courier</th><th scope="col">To</th><th scope="col">Status</th><th scope="col" class="r">Fee</th></tr></thead><tbody>
@foreach ($parcels as $p)
@php([$colour, $words] = $p->badge())
<tr><td data-label="Order"><x-open class="nowrap" href="{{ route('platform.parcels.show', $p->uid) }}">{{ $p->order_number }}</x-open></td><td data-label="Store">{{ $p->site?->store_name ?? 'Gone' }}</td><td data-label="Sent">{{ $p->created_at->local()->format('j M, H:i') }}</td><td data-label="Courier">{{ $p->courierLabel() }}<div class="hint num">{{ $p->awb ?: 'No number yet' }}</div></td><td data-label="To">{{ $p->city }}<div class="hint num">{{ $p->pincode }}</div></td>
<td data-label="Status"><span class="badge {{ $colour ? 'badge--'.$colour : '' }}">{{ $words }}</span></td><td data-label="Fee" class="r">{{ $p->fee_state === 'none' ? '—' : Money::format($p->fee_minor) }}@if ($p->fee_state === 'back')<div class="hint">returned</div>@endif</td></tr>
@endforeach</tbody></table></div>{{ $parcels->links() }}@endif
@endsection
