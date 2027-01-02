{{-- Store → Parcels: every parcel sent with the seller's own couriers. --}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'parcels'])
@section('title', 'Parcels')
@use('App\Support\Money')
@section('content')
<div class="page-head"><div><h1>Parcels</h1><p>Orders sent with your own courier accounts. News from the couriers comes by itself every few hours.</p></div>
@if ($accounts->isNotEmpty())<div class="page-head__actions">
@if ($counts['moving'] + $counts['pickup'] > 0)@tool('parcels.refresh')<form method="POST" action="{{ route('admin.parcels.refresh-all', $tenant->id) }}">@csrf<button class="btn btn--secondary">Refresh all</button></form>@endtool @endif
@tool('parcels.bulk')<a class="btn" href="{{ route('admin.parcels.bulk', $tenant->id) }}">Send orders</a>@endtool</div>@endif</div>
@if ($errors->any())<div class="alert alert--bad" style="margin-bottom:20px" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
@if (session('not_sent') || session('not_tried'))<div class="alert alert--warn" style="margin-bottom:20px" role="alert"><x-icon name="alert" /><div><strong>These were not sent, and nothing was taken for them:</strong><ul>@foreach (session('not_sent', []) as $number => $why)<li>{{ $number }}: {{ $why }}</li>@endforeach @if (session('not_tried'))<li>{{ session('not_tried') }} more were not tried.</li>@endif</ul></div></div>@endif
@if (! $any)
<div class="empty"><h2>{{ $accounts->isEmpty() ? 'Connect your courier first' : 'No parcels yet' }}</h2>
<p>{{ $accounts->isEmpty() ? 'Enter the keys of your own courier account. Then you send orders from here, and see where each parcel is.' : 'Send one order from its own page, or several together.' }}</p>
@if ($accounts->isEmpty())<a class="btn" href="{{ route('admin.couriers.index', $tenant->id) }}">Connect a courier</a>@else @tool('parcels.bulk')<a class="btn" href="{{ route('admin.parcels.bulk', $tenant->id) }}">Send orders</a>@endtool @endif</div>
@else
@include('admin.parcels.filters')
@if ($parcels->isEmpty())<div class="empty"><h2>Nothing found</h2><p>Try another word, other days or another courier.</p><a class="btn btn--secondary" href="{{ route('admin.parcels.index', $tenant->id) }}">Show all</a></div>
@else
<div class="table-wrap"><table class="table table--stack"><caption class="sr-only">Parcels, newest first</caption>
<thead><tr><th scope="col">Order</th><th scope="col">Sent</th><th scope="col">Courier</th><th scope="col">To</th><th scope="col">Status</th><th scope="col" class="r">Collect</th><th scope="col"><span class="sr-only">Refresh</span></th></tr></thead><tbody>
@foreach ($parcels as $p)
@php([$colour, $words] = $p->badge())
<tr id="parcel-{{ $p->id }}"><td data-label="Order"><x-open class="nowrap" href="{{ route('admin.parcels.show', [$tenant->id, $p->uid]) }}">{{ $p->order_number }}</x-open></td>
<td data-label="Sent">{{ $p->created_at->local()->format('j M, H:i') }}</td>
<td data-label="Courier">{{ $p->courierLabel() }}<div class="hint num">{{ $p->awb ?: 'No number yet' }}</div></td>
<td data-label="To">{{ $p->city }}<div class="hint num">{{ $p->pincode }}</div></td>
<td data-label="Status"><span class="badge {{ $colour ? 'badge--'.$colour : '' }}">{{ $words }}</span>@if ($p->courier_status || $p->last_error)<div class="hint">{{ \Illuminate\Support\Str::limit($p->last_error ?: $p->courier_status, 60) }}</div>@endif</td>
<td data-label="Collect" class="r">{{ $p->cod_minor > 0 ? Money::format($p->cod_minor) : 'Prepaid' }}</td>
<td>@if (! $p->isClosed())@tool('parcels.refresh')<form method="POST" action="{{ route('admin.parcels.refresh', [$tenant->id, $p->uid]) }}">@csrf<button class="btn btn--secondary btn--sm" aria-label="Refresh {{ $p->order_number }}">Refresh</button></form>@endtool @endif</td></tr>
@endforeach
</tbody></table></div>
{{ $parcels->links() }}
@endif
@endif
@endsection
