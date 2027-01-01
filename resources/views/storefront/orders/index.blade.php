@extends('layouts.storefront')
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@use('Illuminate\Support\Str')

@section('title', 'Your orders')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <h1 class="sf-page__title display">Your orders</h1>
        <div class="sf-account">
            @include('storefront.partials.account-nav', ['current' => 'orders'])
            @if ($orders->isEmpty() && $orders->currentPage() === 1)
                <div class="sf-empty sfc-empty">
                    <h2>No orders yet</h2>
                    <p>When you place an order, it shows up here with its delivery progress.</p>
                    <a class="sf-btn" href="{{ url('/') }}#shop" style="margin-top:8px">Start shopping</a>
                </div>
            @else
                <div class="sfc-stack">
                    <section class="sf-panel" aria-label="Orders">
                        <table class="sf-table sfc-table">
                            <caption class="sr-only">Your orders, newest first</caption>
                            <thead><tr><th scope="col">Order</th><th scope="col">Placed</th><th scope="col">Status</th><th scope="col" class="r">Items</th><th scope="col" class="r">Total</th></tr></thead>
                            <tbody>
                                @foreach ($orders as $order)
                                    @php($tone = OrderLabels::statusTone($order->status))
                                    @php($units = (int) $order->units)
                                    <tr>
                                        <td><a href="{{ route('storefront.order.show', $order->order_number) }}">{{ $order->order_number }}</a></td>
                                        <td data-label="Placed">{{ $order->created_at->local()->format('j M Y') }}</td>
                                        <td data-label="Status"><span class="sf-status {{ $tone ? 'sf-status--'.$tone : '' }}">{{ OrderLabels::status($order->status) }}</span></td>
                                        <td class="r" data-label="Items">{{ $units }} {{ Str::plural('item', $units) }}</td>
                                        <td class="r" data-label="Total">{{ Money::format($order->total_minor) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                    @if ($orders->hasPages())
                        <nav class="sfc-actions sfc-pager" aria-label="Pages of orders">
                            @if ($orders->previousPageUrl())<a class="sf-link sfc-continue" href="{{ $orders->previousPageUrl() }}" rel="prev">Newer orders</a>@endif
                            <span class="sfc-fine">Page {{ $orders->currentPage() }} of {{ $orders->lastPage() }}</span>
                            @if ($orders->nextPageUrl())<a class="sf-link sfc-continue" href="{{ $orders->nextPageUrl() }}" rel="next">Older orders</a>@endif
                        </nav>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
