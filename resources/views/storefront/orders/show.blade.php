@extends('layouts.storefront')
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@use('App\Models\Tenant\Order')

@php
    $statusTone = OrderLabels::statusTone($order->status);
    $paymentTone = OrderLabels::paymentTone($order->payment_status);
    $isCod = $order->payment_method === 'cod';
    $methodNames = ['razorpay' => 'Razorpay', 'stripe' => 'Stripe', 'phonepe' => 'PhonePe', 'paytm' => 'Paytm'];
    $isOnline = isset($methodNames[$order->payment_method]);
    $methodLabel = $methodNames[$order->payment_method] ?? OrderLabels::method($order->payment_method);
    $isPaid = $order->payment_status === Order::PAYMENT_PAID;
    $stopped = in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED], true);
    $awaitsPayment = $isOnline && ! $isPaid && ! $stopped;
    $payUrl = app('router')->has('storefront.order.pay') ? route('storefront.order.pay', $order->order_number) : url('/order/'.$order->order_number.'/pay');
    $paidOn = $order->paid_at ? \Illuminate\Support\Carbon::parse($order->paid_at)->local()->format('j M Y') : null;
    $codFee = (int) ($order->cod_fee_minor ?? 0);
    $eta = filled($eta ?? null) ? (string) $eta : null;
    $trackUrl = preg_match('#^https?://#i', (string) $order->tracking_url) ? (string) $order->tracking_url : null;
    $hasParcel = filled($order->courier) || filled($order->tracking_number);
    $brand = $content['brand_name'] ?? ($site->store_name ?? 'The shop');
    $reviewFor = (int) old('product_id');
    $reviewPlaced = []; // product ids whose review form or rating is already shown
    $star = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z"/></svg>';
@endphp

@section('title', 'Order '.$order->order_number)

@section('content')
<div class="sf-page" style="padding-top:clamp(8px,2vw,20px)">
    <div class="wrap">
        <nav aria-label="Breadcrumb">
            <ol class="sf-crumbs sfc-crumbs">
                <li><a href="{{ route('storefront.account') }}">Account</a></li>
                <li><a href="{{ route('storefront.orders') }}">Orders</a></li>
                <li><span aria-current="page">{{ $order->order_number }}</span></li>
            </ol>
        </nav>

        @if (session('success'))<p class="sf-alert sf-alert--ok sfc-flash" role="status">{{ session('success') }}</p>@endif
        @if ($errors->first('review') || $errors->first('product_id'))<p class="sf-alert sf-alert--bad sfc-flash" role="alert">{{ $errors->first('review') ?: $errors->first('product_id') }}</p>@endif

        <div class="sfc-od-head">
            <h1 class="display">Order {{ $order->order_number }}</h1>
            <div class="sfc-actions"><span class="sf-status {{ $statusTone ? 'sf-status--'.$statusTone : '' }}">{{ OrderLabels::status($order->status) }}</span><span class="muted">Placed {{ $order->created_at->local()->format('j M Y, g:i A') }}</span>@if ($canInvoice ?? false)<a class="sf-link" href="{{ route('storefront.order.invoice', $order->order_number) }}">Invoice</a>@endif</div>
        </div>

        <div class="sf-two">
            <div class="sfc-stack">
                <section class="sf-panel" aria-labelledby="track-title">
                    <h2 id="track-title">Tracking</h2>
                    @if ($hasParcel)
                        <div class="sfc-parcel">
                            <dl>
                                @if (filled($order->courier))<dt>Courier</dt><dd>{{ $order->courier }}</dd>@endif
                                @if (filled($order->tracking_number))<dt>Tracking number</dt><dd>{{ $order->tracking_number }}</dd>@endif
                                @if ($eta && $order->status !== Order::STATUS_DELIVERED)<dt>Delivery</dt><dd>{{ $eta }}</dd>@endif
                            </dl>
                            @if ($trackUrl)
                                <a class="sf-btn sf-btn--ghost" href="{{ $trackUrl }}" target="_blank" rel="noopener noreferrer">Track parcel <x-icon name="external" class="" /><span class="sr-only">@if (filled($order->courier)) on {{ $order->courier }}@endif (opens in a new tab)</span></a>
                            @endif
                        </div>
                    @elseif (! $stopped && $order->status !== Order::STATUS_DELIVERED)
                        <div class="sfc-parcel sfc-parcel--wait"><p>@if ($eta){{ $brand }} usually delivers in <strong>{{ $eta }}</strong>. @endif The courier and tracking number show here once your parcel leaves.</p></div>
                    @endif
                    <ol class="sf-track sfc-track">
                        @foreach ($timeline as $step)
                            @php
                                $classes = match ($step['state']) {
                                    'done' => 'is-done',
                                    'current' => 'is-done is-current',
                                    'stopped' => 'is-done is-current is-bad',
                                    default => '',
                                };
                            @endphp
                            <li class="{{ $classes }}" @if (in_array($step['state'], ['current', 'stopped'], true)) aria-current="step" @endif>
                                <div>
                                    <strong>{{ $step['label'] }}</strong>
                                    @if (filled($step['note']))<p>{{ $step['note'] }}</p>@endif
                                    <span>{{ $step['at'] ? $step['at']->local()->format('j M Y, g:i A') : 'Not yet' }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>

                <section class="sf-panel" aria-labelledby="items-title">
                    <h2 id="items-title">Items</h2>
                    <ul class="sf-lines" role="list">
                        @foreach ($order->items as $item)
                            @php
                                $image = $item->product_image_path ? global_asset('storage/'.$item->product_image_path) : null;
                                $variantLabel = $item->variantLabel();
                                $link = $item->product && $item->product->status === 'published'
                                    ? route('tenant.products.show', array_filter([$item->product->slug, 'variant' => $variantLabel !== null ? $item->variant_id : null]))
                                    : null;
                                // Reviews are per product: when several variants of one product were bought, the first line carries it.
                                $reviewHere = $item->product_id && ! isset($reviewPlaced[$item->product_id]);
                                if ($item->product_id) { $reviewPlaced[$item->product_id] = true; }
                                $rated = $reviewHere ? ($ratings[$item->product_id] ?? null) : null;
                                $showForm = $canReview && $reviewHere && ! $rated;
                                $formErrors = $reviewFor === (int) $item->product_id && $errors->any();
                                $fid = 'rv'.$item->id;
                            @endphp
                            <li class="sf-line">
                                <div class="sf-line__img">@if ($image)<img src="{{ $image }}" alt="" width="176" height="176" loading="lazy">@else<div class="sf-card__ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($item->product_name, 0, 1)) }}</div>@endif</div>
                                <div>
                                    <div class="sf-line__top"><h3>@if ($link)<a href="{{ $link }}">{{ $item->product_name }}</a>@else{{ $item->product_name }}@endif</h3><span class="num">{{ Money::format($item->line_total_minor) }}</span></div>
                                    @if ($variantLabel !== null)<p class="sf-line__meta sfc-variant">{{ $variantLabel }}</p>@endif
                                    <p class="sf-line__meta">Qty {{ $item->quantity }} × {{ Money::format($item->unit_price_minor) }}</p>
                                </div>
                                @if ($rated)
                                    <p class="sfc-reviewed"><span class="sfc-rating" style="--r:{{ $rated }}" role="img" aria-label="Rated {{ $rated }} out of 5"></span>You reviewed this piece.</p>
                                @elseif ($showForm)
                                    <details class="sfc-review" @if ($formErrors) open @endif>
                                        <summary>Review the {{ $item->product_name }}</summary>
                                        <form class="sfc-form" method="POST" action="{{ route('storefront.order.review', $order->order_number) }}" novalidate>
                                            @csrf
                                            <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                                            <fieldset @if ($formErrors && $errors->first('rating')) aria-describedby="{{ $fid }}-rating-error" @endif>
                                                <legend>Your rating</legend>
                                                <div class="sf-stars">
                                                    @for ($i = 1; $i <= 5; $i++)
                                                        <label><input type="radio" name="rating" value="{{ $i }}" @checked($formErrors && (int) old('rating') === $i)>{!! $star !!}<span class="sr-only">{{ $i }} {{ $i === 1 ? 'star' : 'stars' }}</span></label>
                                                    @endfor
                                                </div>
                                                @if ($formErrors && $errors->first('rating'))<p class="sf-error" id="{{ $fid }}-rating-error">{{ $errors->first('rating') }}</p>@endif
                                            </fieldset>
                                            <div class="sf-field">
                                                <label class="sf-label" for="{{ $fid }}-title">Title <span class="sfc-optional">(optional)</span></label>
                                                <input class="sf-input" id="{{ $fid }}-title" name="title" type="text" maxlength="255" value="{{ $formErrors ? old('title') : '' }}" @if ($formErrors && $errors->first('title')) aria-invalid="true" aria-describedby="{{ $fid }}-title-error" @endif>
                                                @if ($formErrors && $errors->first('title'))<p class="sf-error" id="{{ $fid }}-title-error">{{ $errors->first('title') }}</p>@endif
                                            </div>
                                            <div class="sf-field">
                                                <label class="sf-label" for="{{ $fid }}-body">Review <span class="sfc-optional">(optional)</span></label>
                                                <textarea class="sf-textarea" id="{{ $fid }}-body" name="body" rows="4" maxlength="2000" @if ($formErrors && $errors->first('body')) aria-invalid="true" @endif aria-describedby="{{ $formErrors && $errors->first('body') ? $fid.'-body-error ' : '' }}{{ $fid }}-hint">{{ $formErrors ? old('body') : '' }}</textarea>
                                                @if ($formErrors && $errors->first('body'))<p class="sf-error" id="{{ $fid }}-body-error">{{ $errors->first('body') }}</p>@endif
                                                <p class="sf-hint" id="{{ $fid }}-hint">Up to 2,000 characters. Your name and review appear on the product page.</p>
                                            </div>
                                            <button class="sf-btn" type="submit">Post review</button>
                                        </form>
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <dl class="sf-totals" style="margin-top:18px;padding-top:18px;border-top:1px solid var(--line)">
                        <div><dt>Subtotal</dt><dd>{{ Money::format($order->subtotal_minor) }}</dd></div>
                        @if ($order->shipping_minor > 0)
                            <div><dt>Shipping</dt><dd>{{ Money::format($order->shipping_minor) }}</dd></div>
                        @elseif (filled($order->shipping_mode))
                            <div><dt>Shipping</dt><dd class="sfc-free">Free</dd></div>
                        @endif
                        @if ($codFee > 0)<div><dt>Cash on delivery fee</dt><dd>{{ Money::format($codFee) }}</dd></div>@endif
                        @if ($order->discount_minor > 0)<div><dt>Discount ({{ $order->coupon_code }})</dt><dd>−{{ Money::format($order->discount_minor) }}</dd></div>@endif
                        @if ($order->tax_minor > 0)<div><dt>GST included</dt><dd>{{ Money::format($order->tax_minor) }}</dd></div>@endif
                        <div class="total"><dt>Total</dt><dd>{{ Money::format($order->total_minor) }}</dd></div>
                    </dl>
                    @if (! $canReview && ! in_array($order->status, [Order::STATUS_CANCELLED], true))
                        <p class="sfc-fine" style="margin-top:16px">You can review these pieces once the order is delivered.</p>
                    @endif
                </section>
            </div>

            <div class="sfc-stack">
                <section class="sf-panel" aria-labelledby="pay-title">
                    <div class="sfc-panel-head"><h2 id="pay-title">Payment</h2><span class="sf-status {{ $paymentTone ? 'sf-status--'.$paymentTone : '' }}">{{ OrderLabels::payment($order->payment_status) }}</span></div>
                    @if ($isCod)
                        <p>Cash on delivery.@if (! $isPaid && ! $stopped) Pay {{ Money::format($order->total_minor) }} when the parcel arrives.@endif</p>
                    @elseif ($isOnline)
                        @if ($isPaid)
                            <p>Paid with {{ $methodLabel }}{{ $paidOn ? ' on '.$paidOn : '' }}.</p>
                        @elseif ($awaitsPayment)
                            <p>{{ $methodLabel }}. We hold the pieces for 60 minutes after you order.</p>
                            <a class="sf-btn sfc-paylink" href="{{ $payUrl }}">Pay {{ Money::format($order->total_minor) }}</a>
                        @else
                            <p>{{ $methodLabel }}. Nothing was charged.</p>
                        @endif
                        @if ($order->payment_reference)<p class="sfc-fine sfc-ref" style="margin-top:6px">Reference {{ $order->payment_reference }}</p>@endif
                    @else
                        <p>{{ OrderLabels::method($order->payment_method) }}. No money was charged.</p>
                        @if ($order->payment_reference)<p class="sfc-fine sfc-ref" style="margin-top:6px">Reference {{ $order->payment_reference }}</p>@endif
                    @endif
                </section>
                <section class="sf-panel" aria-labelledby="addr-title">
                    <h2 id="addr-title">{{ $order->status === Order::STATUS_DELIVERED ? 'Delivered to' : 'Delivering to' }}</h2>
                    <address class="sfc-address">{{ $order->shipping_name }}<br>{{ $order->shipping_address }}<br>{{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}@if ($order->shipping_phone)<br>{{ $order->shipping_phone }}@endif</address>
                </section>
                @if (filled($order->notes))
                    <section class="sf-panel" aria-labelledby="notes-title">
                        <h2 id="notes-title">Your note</h2>
                        <p class="sfc-note">{{ $order->notes }}</p>
                    </section>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
