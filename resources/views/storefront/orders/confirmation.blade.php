@extends('layouts.storefront')
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@use('App\Models\Tenant\Order')
@use('Illuminate\Support\Str')

@php
    $brand = $content['brand_name'] ?? $site->store_name;
    $firstName = Str::before(trim($customer->name), ' ') ?: $customer->name;
    $isCod = $order->payment_method === 'cod';
    $methodNames = ['razorpay' => 'Razorpay', 'stripe' => 'Stripe', 'phonepe' => 'PhonePe', 'paytm' => 'Paytm'];
    $isOnline = isset($methodNames[$order->payment_method]);
    $methodLabel = $methodNames[$order->payment_method] ?? OrderLabels::method($order->payment_method);
    $isPaid = $order->payment_status === Order::PAYMENT_PAID;
    $stopped = in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED], true);
    $awaitsPayment = $isOnline && ! $isPaid && ! $stopped;
    $payUrl = app('router')->has('storefront.order.pay') ? route('storefront.order.pay', $order->order_number) : url('/order/'.$order->order_number.'/pay');
    $total = Money::format($order->total_minor);
    $codFee = (int) ($order->cod_fee_minor ?? 0);
    $eta = filled($eta ?? null) ? (string) $eta : null;
    $trackUrl = preg_match('#^https?://#i', (string) $order->tracking_url) ? (string) $order->tracking_url : null;
    $paymentTone = OrderLabels::paymentTone($order->payment_status);
@endphp

@section('title', $awaitsPayment ? 'Payment pending' : 'Order confirmed')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <div class="sfc-confirm-grid">
            <div class="sf-confirm sfc-confirm">
                <h1 class="display">Thank you, {{ $firstName }}</h1>
                @if ($awaitsPayment)
                    <p class="sfc-confirm__lead">Your order is saved, but we haven't received the payment yet. Pay with {{ $methodLabel }} within 60 minutes to confirm it.</p>
                @elseif ($order->status === Order::STATUS_PENDING)
                    <p class="sfc-confirm__lead">We've received your order. {{ $brand }} will confirm it shortly{{ $isCod ? ', and you pay in cash when it arrives' : '' }}.</p>
                @elseif ($isOnline && $isPaid)
                    <p class="sfc-confirm__lead">Your payment is in and your order is {{ Str::lower(OrderLabels::status($order->status)) }}. {{ $brand }} will start packing it; each step shows up on the order page as it happens.</p>
                @else
                    <p class="sfc-confirm__lead">Your order is {{ Str::lower(OrderLabels::status($order->status)) }} and {{ $brand }} will start packing it. Each step shows up on the order page as it happens.</p>
                @endif
                <div class="sfc-confirm__no"><p class="sf-confirm__no">{{ $order->order_number }}</p><p class="muted">Your order number. It's also listed under Orders in your account.</p></div>
                <div class="sfc-chips">
                    <span class="sf-status {{ OrderLabels::statusTone($order->status) ? 'sf-status--'.OrderLabels::statusTone($order->status) : '' }}">{{ OrderLabels::status($order->status) }}</span>
                    @if ($isCod)
                        <span class="sf-status {{ $isPaid ? 'sf-status--ok' : '' }}">{{ $isPaid ? 'Paid in cash' : 'Cash on delivery, '.$total.' due' }}</span>
                    @elseif ($isOnline)
                        <span class="sf-status {{ $isPaid ? 'sf-status--ok' : ($paymentTone === 'bad' ? 'sf-status--bad' : 'sf-status--warn') }}">{{ $isPaid ? 'Paid with '.$methodLabel : ($paymentTone === 'bad' ? 'Payment failed' : 'Payment pending') }}</span>
                    @else
                        <span class="sf-status {{ $paymentTone ? 'sf-status--'.$paymentTone : '' }}">{{ OrderLabels::payment($order->payment_status) }} online, test mode</span>
                    @endif
                </div>
                @if ($eta && ! $stopped)
                    <p class="sfc-eta"><span>Delivery</span><strong>{{ $eta }}</strong></p>
                @endif
                <div class="sfc-actions" style="margin-top:8px">
                    @if ($awaitsPayment)
                        <a class="sf-btn" href="{{ $payUrl }}">Pay {{ $total }}</a>
                        <a class="sf-btn sf-btn--ghost" href="{{ route('storefront.order.show', $order->order_number) }}">View order</a>
                    @else
                        <a class="sf-btn" href="{{ route('storefront.order.show', $order->order_number) }}">Track this order</a>
                        <a class="sf-btn sf-btn--ghost" href="{{ url('/') }}#shop">Continue shopping</a>
                    @endif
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
                        @if ($order->shipping_minor > 0)
                            <div><dt>Shipping</dt><dd>{{ Money::format($order->shipping_minor) }}</dd></div>
                        @elseif (filled($order->shipping_mode))
                            <div><dt>Shipping</dt><dd class="sfc-free">Free</dd></div>
                        @endif
                        @if ($codFee > 0)<div><dt>Cash on delivery fee</dt><dd>{{ Money::format($codFee) }}</dd></div>@endif
                        @if ($order->discount_minor > 0)<div><dt>Discount ({{ $order->coupon_code }})</dt><dd>−{{ Money::format($order->discount_minor) }}</dd></div>@endif
                        @if ($order->tax_minor > 0)<div><dt>GST included</dt><dd>{{ Money::format($order->tax_minor) }}</dd></div>@endif
                        <div class="total"><dt>Total</dt><dd>{{ $total }}</dd></div>
                    </dl>
                </div>
                <div>
                    <h2>Delivering to</h2>
                    <address class="sfc-address">{{ $order->shipping_name }}<br>{{ $order->shipping_address }}<br>{{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}@if ($order->shipping_phone)<br>{{ $order->shipping_phone }}@endif</address>
                    @if (filled($order->courier) || filled($order->tracking_number))
                        <div class="sfc-parcel" style="margin-top:14px">
                            <dl>
                                @if (filled($order->courier))<dt>Courier</dt><dd>{{ $order->courier }}</dd>@endif
                                @if (filled($order->tracking_number))<dt>Tracking number</dt><dd>{{ $order->tracking_number }}</dd>@endif
                            </dl>
                            @if ($trackUrl)
                                <a class="sf-btn sf-btn--ghost" href="{{ $trackUrl }}" target="_blank" rel="noopener noreferrer">Track parcel <x-icon name="external" class="" /><span class="sr-only"> (opens in a new tab)</span></a>
                            @endif
                        </div>
                    @endif
                </div>
                <div>
                    <h2>Payment</h2>
                    @if ($isCod)
                        <p>Cash on delivery.@if (! $isPaid && ! $stopped) Pay {{ $total }} when the parcel arrives.@endif</p>
                    @elseif ($isOnline)
                        <p>{{ $isPaid ? 'Paid with '.$methodLabel.'.' : $methodLabel.'. Not paid yet.' }}</p>
                        @if ($order->payment_reference)<p class="sfc-fine sfc-ref" style="margin-top:4px">Reference {{ $order->payment_reference }}</p>@endif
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
