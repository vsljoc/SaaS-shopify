{{--
    Pay for an online order (design/notes/PAYMENTS.md §3, §5). Designs: design/pages/store-pay.html,
    store-pay--failed.html.
    Needs $order; $payment {provider, provider_label, status (created|paid|failed|cancelled), error};
    $razorpay null | {key, order_id, amount, currency, name, description, prefill {name, email, contact},
    callback_url}; $redirectUrl (Stripe/PhonePe/Paytm: POST here to go to the gateway); $otherMethods list of
    {key, label, note} to switch to (POST storefront.order.pay.switch, payment_method); cancel posts
    storefront.order.cancel. Razorpay Checkout.js loads only here (resources/js/storefront-checkout.js).
--}}
@extends('layouts.storefront')
@use('App\Support\Money')
@use('App\Models\Tenant\Order')

@php
    $brand = $content['brand_name'] ?? ($site->store_name ?? '');
    $payment = $payment ?? [];
    $provider = (string) data_get($payment, 'provider', $order->payment_method);
    $providerLabel = (string) (data_get($payment, 'provider_label') ?: ucfirst($provider));
    $status = (string) data_get($payment, 'status', 'created');
    $error = (string) data_get($payment, 'error', '');
    $failed = in_array($status, ['failed', 'cancelled'], true) || $error !== '';
    $isPaid = $order->payment_status === Order::PAYMENT_PAID;
    $amount = Money::format($order->total_minor, $order->currency ?: 'INR');
    $razorpay = $razorpay ?? null;
    $redirectUrl = $redirectUrl ?? null;
    $otherMethods = collect($otherMethods ?? [])->map(fn ($m) => [
        'key' => (string) data_get($m, 'key'),
        'label' => (string) data_get($m, 'label'),
        'note' => (string) data_get($m, 'note', ''),
    ])->filter(fn ($m) => $m['key'] !== '')->values();
    $canSwitch = $otherMethods->isNotEmpty() && app('router')->has('storefront.order.pay.switch');
    $canCancel = app('router')->has('storefront.order.cancel') && ! $isPaid
        && ! in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED], true);
    $codFee = (int) ($order->cod_fee_minor ?? 0);
    $payLabel = $failed ? 'Try again · '.$amount : 'Pay '.$amount;
@endphp

@section('title', $failed ? 'Payment didn’t go through' : 'Pay for your order')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <div class="sfc-paypage">
            <div class="sfc-paybox">
                @if ($isPaid)
                    <h1 class="display">This order is paid</h1>
                    <p class="sfc-paybox__lead">Order <strong>{{ $order->order_number }}</strong> is paid. You can follow it from your account.</p>
                    <a class="sf-btn" href="{{ route('storefront.order.show', $order->order_number) }}">View your order</a>
                @else
                    <h1 class="display">{{ $failed ? 'Payment didn’t go through' : 'Pay for your order' }}</h1>

                    @if (session('error'))<p class="sf-alert sf-alert--bad" role="alert">{{ session('error') }}</p>@endif
                    @if (session('status') || session('success'))<p class="sf-alert sf-alert--ok" role="status">{{ session('status') ?: session('success') }}</p>@endif

                    @if ($failed)
                        <div class="sf-alert sf-alert--bad" role="alert">
                            <p>@if ($error !== '')<strong>{{ $providerLabel }}:</strong> {{ $error }}@else{{ $status === 'cancelled' ? 'The payment was cancelled.' : 'The payment was declined.' }}@endif</p>
                            <p>Your order {{ $order->order_number }} is still saved. Try again, or pay another way below.</p>
                        </div>
                    @else
                        <p class="sfc-paybox__lead">Your order <strong>{{ $order->order_number }}</strong> is saved. Pay <strong>{{ $amount }}</strong> with {{ $providerLabel }} to confirm it.</p>
                    @endif

                    @if ($razorpay)
                        <div class="sfc-paynow" data-razorpay="{{ json_encode($razorpay, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}" @if (! $failed && $status === 'created' && ! session('error')) data-autoopen @endif>
                            <button class="sf-btn" type="button" data-rzp-open hidden>{{ $payLabel }}</button>
                            <noscript><p class="sf-alert sf-alert--bad">Razorpay needs JavaScript. Turn it on and reload this page, or pay another way below.</p></noscript>
                            <p class="sfc-fine">Razorpay opens in a secure window on this page: UPI, cards, netbanking or wallets. We hold the pieces for you for 60 minutes.</p>
                            <p class="sf-alert sfc-paystatus" aria-live="polite" data-rzp-status></p>
                        </div>
                        <form method="POST" action="{{ data_get($razorpay, 'callback_url') }}" data-rzp-form hidden>
                            @csrf
                            <input type="hidden" name="razorpay_payment_id" value="">
                            <input type="hidden" name="razorpay_order_id" value="">
                            <input type="hidden" name="razorpay_signature" value="">
                        </form>
                    @elseif ($redirectUrl)
                        <form class="sfc-paynow" method="POST" action="{{ $redirectUrl }}">
                            @csrf
                            <button class="sf-btn" type="submit">{{ $failed ? 'Try again' : 'Pay '.$amount.' with '.$providerLabel }}</button>
                            <p class="sfc-fine">You go to {{ $providerLabel }} to pay, then come back here. We hold the pieces for you for 60 minutes.</p>
                        </form>
                    @else
                        <p class="sf-alert">{{ $providerLabel }} isn't available right now. Pay another way below, or try again in a few minutes.</p>
                    @endif

                    @if ($canSwitch)
                        <section class="sfc-alt" aria-labelledby="alt-title">
                            <h2 id="alt-title">Pay another way</h2>
                            <form method="POST" action="{{ route('storefront.order.pay.switch', $order->order_number) }}">
                                @csrf
                                <fieldset class="sfc-fieldset" style="border:0;padding:0">
                                    <legend class="sr-only">Other ways to pay</legend>
                                    <div class="sf-pay">
                                        @foreach ($otherMethods as $m)
                                            <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="{{ $m['key'] }}" @checked($loop->first) @if ($loop->first) required @endif><span class="sfc-pay-text"><strong>{{ $m['label'] }}</strong>@if ($m['note'] !== '')<span class="sfc-fine">{{ $m['note'] }}</span>@endif</span></label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                @error('payment_method')<p class="sf-error">{{ $message }}</p>@enderror
                                <button class="sf-btn sf-btn--ghost" type="submit">Use this way to pay</button>
                            </form>
                        </section>
                    @endif

                    @if ($canCancel)
                        <div class="sfc-cancel">
                            <form method="POST" action="{{ route('storefront.order.cancel', $order->order_number) }}">
                                @csrf
                                <button type="submit">Cancel this order</button>
                            </form>
                            <p class="sfc-fine">The pieces go back on sale and nothing is charged.</p>
                        </div>
                    @endif
                @endif
            </div>

            <aside class="sf-panel sfc-pay-side" aria-label="Order details">
                <div>
                    <h2>Order {{ $order->order_number }}</h2>
                    <ul class="sf-lines sfc-mini" role="list">
                        @foreach ($order->items as $item)
                            @php($image = $item->product_image_path ? global_asset('storage/'.$item->product_image_path) : null)
                            <li class="sf-line">
                                <div class="sf-line__img">@if ($image)<img src="{{ $image }}" alt="" width="112" height="112" loading="lazy">@else<div class="sf-card__ph" aria-hidden="true" style="font-size:22px">{{ mb_strtoupper(mb_substr($item->product_name, 0, 1)) }}</div>@endif</div>
                                <div><div class="sf-line__top"><h3>{{ $item->product_name }}</h3><span class="num">{{ Money::format($item->line_total_minor) }}</span></div>@if ($item->variantLabel() !== null)<p class="sf-line__meta sfc-variant">{{ $item->variantLabel() }}</p>@endif<p class="sf-line__meta">Qty {{ $item->quantity }}</p></div>
                            </li>
                        @endforeach
                    </ul>
                    <dl class="sf-totals" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--line)">
                        <div><dt>Subtotal</dt><dd>{{ Money::format($order->subtotal_minor) }}</dd></div>
                        <div><dt>Shipping</dt><dd @if ((int) $order->shipping_minor === 0) class="sfc-free" @endif>{{ (int) $order->shipping_minor === 0 ? 'Free' : Money::format($order->shipping_minor) }}</dd></div>
                        @if ($codFee > 0)<div><dt>Cash on delivery fee</dt><dd>{{ Money::format($codFee) }}</dd></div>@endif
                        @if ($order->discount_minor > 0)<div><dt>Discount ({{ $order->coupon_code }})</dt><dd>−{{ Money::format($order->discount_minor) }}</dd></div>@endif
                        @if ($order->tax_minor > 0)<div><dt>GST included</dt><dd>{{ Money::format($order->tax_minor) }}</dd></div>@endif
                        <div class="total"><dt>Total</dt><dd>{{ $amount }}</dd></div>
                    </dl>
                </div>
                <div>
                    <h2>Delivering to</h2>
                    <address class="sfc-address">{{ $order->shipping_name }}<br>{{ $order->shipping_address }}<br>{{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}@if ($order->shipping_phone)<br>{{ $order->shipping_phone }}@endif</address>
                </div>
            </aside>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/storefront-checkout.js')
@endpush
