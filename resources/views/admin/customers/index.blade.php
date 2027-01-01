{{-- The people who have an account in this store. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'customers'])
@section('title', 'Customers · '.$site->store_name)
@section('content')
<div class="page-head"><div><h1>Customers</h1><p>Everybody with an account at {{ $site->store_name }}, newest first.</p></div>
@if ($customers->total() > 0)<div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('sites.customers.export', array_filter([$site->id, 'q' => $search])) }}">Download CSV</a></div>@endif</div>
@if ($customers->total() === 0 && $search === '')
<div class="empty"><h2>No customers yet</h2><p>A shopper who makes an account or orders something shows here.</p></div>
@else
<form class="act-find" method="GET" role="search"><div class="field"><label class="label" for="q">Find</label><input class="input" id="q" name="q" type="search" maxlength="80" value="{{ $search }}" placeholder="Name, email or phone"></div><button class="btn btn--secondary" data-no-pending>Show</button></form>
@if ($customers->isEmpty())<div class="empty"><h2>Nobody found</h2><p>Try another name, address or number.</p></div>@else
<div class="table-wrap"><table class="table table--stack">
<thead><tr><th scope="col">Customer</th><th scope="col">Phone</th><th scope="col">Orders</th><th scope="col">Spent</th><th scope="col">Last order</th><th scope="col">Emails</th></tr></thead>
<tbody>@foreach ($customers as $c)
<tr><td data-label="Customer"><a class="link" href="{{ route('sites.customers.show', [$site->id, $c->id]) }}">{{ $c->name }}</a><span class="sub">{{ $c->email }}</span></td><td data-label="Phone">{{ $c->phone ?: '—' }}</td><td data-label="Orders">{{ $c->orders_count }}</td>
<td data-label="Spent">{{ \App\Support\Money::format($c->spent_minor) }}</td><td data-label="Last order">{{ $c->last_order_at ? \Illuminate\Support\Carbon::parse($c->last_order_at)->local()->format('j M Y') : '—' }}</td><td data-label="Emails">{{ $c->marketing_opt_in ? 'Yes' : 'No' }}</td></tr>
@endforeach</tbody></table></div>
{{ $customers->links() }}
@endif @endif
@endsection
