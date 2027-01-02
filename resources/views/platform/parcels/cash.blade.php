{{-- Platform console → Parcels → cash BharatShip collected, and passing it on to the sellers' wallets. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-parcels'])
@section('title', 'Cash collected')
@use('App\Support\Money')
@section('content')
<div class="page-head"><div><h1>Parcels</h1><p>Cash on delivery that BharatShip collected for stores. Tick a parcel only after its money reached your bank.</p></div></div>
@include('platform.parcels.nav', ['tab' => 'cash'])
<form method="GET" class="inv-filters"><div class="field field--short"><label class="label" for="show">Show</label><select class="select" id="show" name="show" data-autosubmit><option value="due">Waiting</option><option value="paid" @selected($show === 'paid')>Paid out</option></select></div><noscript><button class="btn btn--secondary">Show</button></noscript></form>
@if ($parcels->isEmpty())<div class="empty"><h2>{{ $show === 'due' ? 'Nothing is waiting' : 'Nothing was paid out yet' }}</h2><p>Delivered parcels with cash on delivery show here.</p></div>
@else
<form method="POST" action="{{ route('platform.parcels.cash.pay') }}" data-confirm="The cash goes into the wallets of these stores. This can’t be undone here." data-confirm-title="Did this money reach your bank?" data-confirm-ok-label="Put it into the wallets">@csrf
<div class="table-wrap"><table class="table table--stack"><thead><tr><th scope="col">Order</th><th scope="col">Store</th><th scope="col">Tracking number</th><th scope="col">{{ $show === 'due' ? 'Delivered' : 'Paid out' }}</th><th scope="col" class="r">Cash</th></tr></thead><tbody>
@foreach ($parcels as $p)<tr><td data-label="Order">@if ($show === 'due')<label class="check"><input type="checkbox" name="parcels[]" value="{{ $p->id }}"><span>{{ $p->order_number }}</span></label>@else<a class="row-link nowrap" href="{{ route('platform.parcels.show', $p->uid) }}">{{ $p->order_number }}</a>@endif</td><td data-label="Store">{{ $p->site?->store_name ?? 'Gone' }}</td><td data-label="Tracking number" class="num">{{ $p->awb }}</td><td data-label="{{ $show === 'due' ? 'Delivered' : 'Paid out' }}">{{ ($show === 'due' ? $p->closed_at : $p->cash_paid_at)?->local()->format('j M Y') }}</td><td data-label="Cash" class="r">{{ Money::format($p->cod_minor) }}</td></tr>@endforeach
</tbody></table></div>{{ $parcels->links() }}
@if ($show === 'due')<div class="savebar"><span class="state">{{ Money::format($due) }} is waiting in all.</span><div class="form-actions" style="margin:0"><button class="btn">Put the ticked cash into the wallets</button></div></div>@endif
</form>@endif
@endsection
