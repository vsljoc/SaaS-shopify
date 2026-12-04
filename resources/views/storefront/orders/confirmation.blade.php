@extends('layouts.storefront')
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@use('Illuminate\Support\Str')

@php
    $brand = $content['brand_name'] ?? $site->store_name;
    $firstName = Str::before(trim($customer->name), ' ') ?: $customer->name;
    $isCod = $order->payment_method === 'cod';
    $total = Money::format($order->total_minor);
@endphp

@section('title', 'Order confirmed')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <div class="sfc-confirm-grid">
            <div class="sf-confirm sfc-confirm">
                <h1 class="display">Thank you, {{ $firstName }}</h1>
                @if ($order->status === \App\Models\Tenant\Order::STATUS_PENDING)
                    <p class="sfc-confirm__lead">We've received your order. {{ $brand }} will confirm it shortly{{ $isCod ? ', and you pay in cash when it arrives' : '' }}.</p>
                @else
                    <p class="sfc-confirm__lead">Your order is {{ Str::lower(OrderLabels::status($order->status)) }} and {{ $brand }} will start packing it. Each step shows up on the order page as it happens.</p>
                @endif
                <div class="sfc-confirm__no"><p class="sf-confirm__no">{{ $order->order_number }}</p><p class="muted">Your order number. It's also listed under Orders in your account.</p></div>
                <div class="sfc-chips">
                    <span class="sf-status {{ OrderLabels::statusTone($order->status) ? 'sf-status--'.OrderLabels::statusTone($order->status) : '' }}">{{ OrderLabels::status($order->status) }}</span>
                    @if ($isCod)
                        <span class="sf-status">Cash on delivery, {{ $total }} due</span>
                    @else
                        <span class="sf-status {{ OrderLabels::paymentTone($order->payment_status) ? 'sf-status--'.OrderLabels::paymentTone($order->payment_status) : '' }}">{{ OrderLabels::payment($order->payment_status) }} online, test mode</span>
                    @endif
                </div>
                <div class="sfc-actions" style="margin-top:8px">
                    <a class="sf-btn" href="{{ route('storefront.order.show', $order->order_number) }}">Track this order</a>
                    <a class="sf-btn sf-btn--ghost" href="{{ url('/') }}#shop">Continue shopping</a>
                </div>
            </div>

            <section class="sf-panel sfc-confirm-panel" aria-label="Order details">
                <div>
                    <h2>Items</h2>
                    <ul class="sf-lines sfc-mini" role="list">
                        @foreach ($order->items as $item)
                            @php($image = $item->product_image_path ? global_asset('storage/'.$item->product_image_path) : null)
                            <li class="sf-line">
                                <div class="sf-line__img">@if ($image)<img src="{{ $image }}" alt="" width="112" height="112">@else<div class="sf-card__ph" aria-hidden="true" style="font-size:22px">{{ mb_strtoupper(mb_substr($item->product_name, 0, 1)) }}</div>@endif</div>
                                <div><div class="sf-line__top"><h3>{{ $item->product_name }}</h3><span class="num">{{ Money::format($item->line_total_minor) }}</span></div>@if ($item->variantLabel() !== null)<p class="sf-line__meta sfc-variant">{{ $item->variantLabel() }}</p>@endif<p class="sf-line__meta">Qty {{ $item->quantity }} × {{ Money::format($item->unit_price_minor) }}</p></div>
                            </li>
                        @endforeach
                    </ul>
                    <dl class="sf-totals">
                        <div><dt>Subtotal</dt><dd>{{ Money::format($order->subtotal_minor) }}</dd></div>
                        @if ($order->shipping_minor > 0)<div><dt>Delivery</dt><dd>{{ Money::format($order->shipping_minor) }}</dd></div>@endif
                        @if ($order->tax_minor > 0)<div><dt>Tax</dt><dd>{{ Money::format($order->tax_minor) }}</dd></div>@endif
                        <div class="total"><dt>Total</dt><dd>{{ $total }}</dd></div>
                    </dl>
                </div>
                <div>
                    <h2>Delivering to</h2>
                    <address class="sfc-address">{{ $order->shipping_name }}<br>{{ $order->shipping_address }}<br>{{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}@if ($order->shipping_phone)<br>{{ $order->shipping_phone }}@endif</address>
                </div>
                <div>
                    <h2>Payment</h2>
                    @if ($isCod)
                        <p>Cash on delivery. Pay {{ $total }} when the parcel arrives.</p>
                    @else
                        <p>Online, test mode. No money was charged.</p>
                        @if ($order->payment_reference)<p class="sfc-fine sfc-ref" style="margin-top:4px">Reference {{ $order->payment_reference }}</p>@endif
                    @endif
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
