{{-- One customer of a store: how to reach them and what they bought. --}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'customers'])
@section('title', $customer->name)
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@section('content')
<div class="page-head"><div><p><a class="link" href="{{ route('sites.customers', $site->id) }}">Customers</a></p><h1>{{ $customer->name }}</h1><p>{{ $customer->orders_count }} {{ \Illuminate\Support\Str::plural('order', $customer->orders_count) }}, {{ Money::format($customer->spent_minor) }} spent, customer since {{ $customer->created_at?->local()->format('j M Y') ?? '—' }}.</p></div></div>
<div class="settings">
<section class="settings__row" aria-labelledby="c-reach"><div class="settings__label"><h2 id="c-reach">How to reach them</h2></div><div class="settings__panel"><dl class="dl">
<dt>Email</dt><dd><a class="link" href="mailto:{{ $customer->email }}">{{ $customer->email }}</a></dd><dt>Phone</dt><dd>@if ($customer->phone)<a class="link" href="tel:{{ $customer->phone }}">{{ $customer->phone }}</a>@else — @endif</dd><dt>News by email</dt><dd>{{ $customer->marketing_opt_in ? 'Yes, they want it' : 'No. Write only about their orders.' }}</dd>
@foreach ($customer->addresses as $a)<dt>{{ $a->labelText() }} address</dt><dd>{{ implode(', ', array_filter([$a->line_1, $a->line_2, $a->city, $a->state, $a->postal_code])) }}</dd>@endforeach</dl></div></section>
<section class="settings__row" aria-labelledby="c-orders"><div class="settings__label"><h2 id="c-orders">Orders</h2></div><div class="settings__panel">
@if ($orders->isEmpty())<p>No orders yet.</p>@else<ul class="cal-list" data-short="Find an order">@foreach ($orders as $o)<li class="cal-row"><div class="cal-row__what">@tool('orders')<a class="link" href="{{ route('admin.orders.show', [$site->id, $o->id]) }}">{{ $o->order_number }}</a>@else<strong>{{ $o->order_number }}</strong>@endtool<span class="hint">{{ $o->created_at->local()->format('j M Y') }}, {{ Money::format($o->total_minor) }}</span></div><span class="badge">{{ OrderLabels::status($o->status) }}</span></li>@endforeach</ul>@endif</div></section>
@if ($saved->isNotEmpty())<section class="settings__row" aria-labelledby="c-saved"><div class="settings__label"><h2 id="c-saved">Saved for later</h2><p>Products they like but did not buy yet.</p></div><div class="settings__panel"><p>{{ $saved->implode(', ') }}</p></div></section>@endif
</div>
@endsection
