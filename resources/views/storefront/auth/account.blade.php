@extends('layouts.storefront')
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@use('Illuminate\Support\Str')

{{-- Account overview (design/pages/store-account.html). Needs $customer, $address (the default or
     null), $recentOrders and $addressCount (int). --}}
@php
    $addressCount = (int) ($addressCount ?? ($address ? 1 : 0));
    $flash = session('status') ?? session('success');
    $addressesUrl = Route::has('storefront.addresses') ? route('storefront.addresses') : null;
    $settingsUrl = Route::has('storefront.settings') ? route('storefront.settings') : null;
@endphp

@section('title', 'Your account')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <h1 class="sf-page__title display">Your account</h1>
        <div class="sf-account">
            @include('storefront.partials.account-nav', ['current' => 'account'])
            <div class="sfc-stack">
                @if ($flash)<p class="sf-alert sf-alert--ok" role="status">{{ $flash }}</p>@endif

                <section class="sf-panel" aria-labelledby="recent-title">
                    @if ($recentOrders->isEmpty())
                        <h2 id="recent-title">Recent orders</h2>
                        <p class="muted">No orders yet. When you place one, it shows up here with its delivery progress.</p>
                        <a class="sf-link sfc-continue" href="{{ url('/') }}#shop">Start shopping</a>
                    @else
                        <div class="sfc-panel-head"><h2 id="recent-title">Recent orders</h2><a class="sf-link" href="{{ route('storefront.orders') }}">All orders</a></div>
                        <table class="sf-table sfc-table">
                            <caption class="sr-only">Your most recent orders</caption>
                            <thead><tr><th scope="col">Order</th><th scope="col">Placed</th><th scope="col">Status</th><th scope="col" class="r">Total</th></tr></thead>
                            <tbody>
                                @foreach ($recentOrders as $order)
                                    @php($tone = OrderLabels::statusTone($order->status))
                                    <tr>
                                        <td><a href="{{ route('storefront.order.show', $order->order_number) }}">{{ $order->order_number }}</a></td>
                                        <td data-label="Placed">{{ $order->created_at->local()->format('j M Y') }}</td>
                                        <td data-label="Status"><span class="sf-status {{ $tone ? 'sf-status--'.$tone : '' }}">{{ OrderLabels::status($order->status) }}</span></td>
                                        <td class="r" data-label="Total">{{ Money::format($order->total_minor) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>

                <div class="sfc-cols">
                    <section class="sf-panel" aria-labelledby="profile-title">
                        <div class="sfc-panel-head"><h2 id="profile-title">Profile</h2>@if ($settingsUrl)<a class="sf-link" href="{{ $settingsUrl }}">Edit<span class="sr-only"> profile</span></a>@endif</div>
                        <dl class="sf-notes">
                            <div><dt>Name</dt><dd>{{ $customer->name }}</dd></div>
                            <div><dt>Email</dt><dd class="sfc-wrap-any">{{ $customer->email }}</dd></div>
                            <div><dt>Phone</dt><dd>@if (filled($customer->phone)){{ $customer->phone }}@else<span class="sfc-dash" aria-label="Not given">—</span>@endif</dd></div>
                            <div><dt>Member since</dt><dd>{{ $customer->created_at?->local()?->format('M Y') ?? '—' }}</dd></div>
                        </dl>
                    </section>
                    <section class="sf-panel" aria-labelledby="address-title">
                        <div class="sfc-panel-head"><h2 id="address-title">Addresses</h2>@if ($addressesUrl && $addressCount > 0)<a class="sf-link" href="{{ $addressesUrl }}">Manage<span class="sr-only"> addresses</span></a>@endif</div>
                        @if ($address)
                            <p class="sfc-addr-sum__label"><strong>{{ $address->labelText() }}</strong> <span class="sf-status">Default</span></p>
                            <address class="sfc-address">@if (filled($address->name ?? null)){{ $address->name }}<br>@endif{{ $address->line_1 }}@if (filled($address->line_2))<br>{{ $address->line_2 }}@endif<br>{{ $address->city }}, {{ $address->state }} {{ $address->postal_code }}</address>
                            <p class="sfc-fine sfc-addr-sum__note">{{ $addressCount }} saved {{ Str::plural('address', $addressCount) }}. Choose one at checkout.</p>
                        @else
                            <p class="muted">No saved addresses yet. Add one now, or tick "Save this address" at checkout.</p>
                            @if ($addressesUrl && Route::has('storefront.addresses.create'))<a class="sf-link sfc-continue" href="{{ route('storefront.addresses.create') }}">Add an address</a>@endif
                        @endif
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
