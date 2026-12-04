@extends('layouts.storefront')
@use('App\Support\Money')
@use('Illuminate\Support\Str')

@php
    $units = (int) $lines->sum(fn ($line) => $line->item->quantity);
    $total = (int) $lines->sum(fn ($line) => $line->totalMinor());
    $payment = old('payment_method', 'mock_gateway');
    // The hidden 0 means an unticked box comes back as '0' after a validation error.
    $saveAddress = old('save_address') !== null ? old('save_address') === '1' : true;
    $fieldAnchors = ['payment_method' => 'payment-options'];
    $err = fn (string $field) => $errors->first($field);
    $describe = fn (string $field, ?string $hint = null) => trim(($err($field) ? $field.'-error ' : '').($hint ?? ''));
@endphp

@section('title', 'Checkout')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <div class="sfc-title-row">
            <h1 class="sf-page__title display">Checkout</h1>
            <ol class="sf-steps sfc-steps" aria-label="Checkout progress">
                <li><a href="{{ route('storefront.cart') }}">Cart</a></li>
                <li aria-current="step">Delivery and payment</li>
                <li>Confirmation</li>
            </ol>
        </div>

        <div class="sf-two">
            <div class="sfc-stack">
                @if ($errors->any())
                    <div class="sf-alert sf-alert--bad sfc-errors" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-title">
                        <h2 id="error-title">Check {{ count($errors->keys()) }} {{ Str::plural('field', count($errors->keys())) }} to place your order</h2>
                        <ul>
                            @foreach ($errors->keys() as $field)
                                <li><a href="#{{ $fieldAnchors[$field] ?? $field }}">{{ $errors->first($field) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section class="sf-panel" aria-labelledby="who-title">
                    <h2 id="who-title">Contact</h2>
                    <div class="sfc-who">
                        <p>{{ $customer->name }} · {{ $customer->email }}</p>
                        <form method="POST" action="{{ route('storefront.logout') }}">
                            @csrf
                            <button type="submit">Not you? Sign out</button>
                        </form>
                    </div>
                </section>

                <form class="sfc-stack sfc-form" id="checkout" method="POST" action="{{ route('storefront.checkout.place') }}" novalidate>
                    @csrf
                    <fieldset class="sf-panel sfc-fieldset">
                        <legend>Delivery address</legend>
                        <div class="sf-field">
                            <label class="sf-label" for="shipping_name">Full name</label>
                            <input class="sf-input" id="shipping_name" name="shipping_name" type="text" autocomplete="name" maxlength="255" required value="{{ old('shipping_name', $customer->name) }}" @if ($err('shipping_name')) aria-invalid="true" aria-describedby="shipping_name-error" @endif>
                            @if ($err('shipping_name'))<p class="sf-error" id="shipping_name-error">{{ $err('shipping_name') }}</p>@endif
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="shipping_phone">Phone</label>
                            <input class="sf-input" id="shipping_phone" name="shipping_phone" type="tel" autocomplete="tel" maxlength="20" required value="{{ old('shipping_phone', $customer->phone) }}" @if ($err('shipping_phone')) aria-invalid="true" @endif aria-describedby="{{ $describe('shipping_phone', 'phone-hint') }}">
                            @if ($err('shipping_phone'))<p class="sf-error" id="shipping_phone-error">{{ $err('shipping_phone') }}</p>@endif
                            <p class="sf-hint" id="phone-hint">Used only for questions about this delivery.</p>
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="shipping_address">Address</label>
                            <textarea class="sf-textarea" id="shipping_address" name="shipping_address" rows="3" autocomplete="street-address" maxlength="255" required @if ($err('shipping_address')) aria-invalid="true" @endif aria-describedby="{{ $describe('shipping_address', 'address-hint') }}" style="min-height:96px">{{ old('shipping_address', $address->line_1 ?? '') }}</textarea>
                            @if ($err('shipping_address'))<p class="sf-error" id="shipping_address-error">{{ $err('shipping_address') }}</p>@endif
                            <p class="sf-hint" id="address-hint">House or flat number, building, street and area.</p>
                        </div>
                        <div class="sf-fields">
                            <div>
                                <label class="sf-label" for="shipping_city">City</label>
                                <input class="sf-input" id="shipping_city" name="shipping_city" type="text" autocomplete="address-level2" maxlength="100" required value="{{ old('shipping_city', $address->city ?? '') }}" @if ($err('shipping_city')) aria-invalid="true" aria-describedby="shipping_city-error" @endif>
                                @if ($err('shipping_city'))<p class="sf-error" id="shipping_city-error">{{ $err('shipping_city') }}</p>@endif
                            </div>
                            <div>
                                <label class="sf-label" for="shipping_state">State</label>
                                <input class="sf-input" id="shipping_state" name="shipping_state" type="text" autocomplete="address-level1" maxlength="100" required value="{{ old('shipping_state', $address->state ?? '') }}" @if ($err('shipping_state')) aria-invalid="true" aria-describedby="shipping_state-error" @endif>
                                @if ($err('shipping_state'))<p class="sf-error" id="shipping_state-error">{{ $err('shipping_state') }}</p>@endif
                            </div>
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="shipping_postal_code">PIN code</label>
                            <input class="sf-input sfc-postal" id="shipping_postal_code" name="shipping_postal_code" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="20" required value="{{ old('shipping_postal_code', $address->postal_code ?? '') }}" @if ($err('shipping_postal_code')) aria-invalid="true" aria-describedby="shipping_postal_code-error" @endif>
                            @if ($err('shipping_postal_code'))<p class="sf-error" id="shipping_postal_code-error">{{ $err('shipping_postal_code') }}</p>@endif
                        </div>
                        <div class="sf-field">
                            <input type="hidden" name="save_address" value="0">
                            <label class="sf-check"><input type="checkbox" name="save_address" value="1" @checked($saveAddress)> <span>Save this address to my account for next time</span></label>
                        </div>
                    </fieldset>

                    <fieldset class="sf-panel sfc-fieldset" id="payment-options" @if ($err('payment_method')) aria-describedby="payment_method-error" @endif>
                        <legend>Payment</legend>
                        <div class="sf-pay">
                            <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="mock_gateway" @checked($payment === 'mock_gateway') required><span class="sfc-pay-text"><strong>Pay online <span class="sf-status sf-status--warn">Test mode</span></strong><span class="sfc-fine">Online payment on this store is simulated. You won't be asked for card details, nothing is charged, and the order is marked as paid.</span></span></label>
                            <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="cod" @checked($payment === 'cod')><span class="sfc-pay-text"><strong>Cash on delivery</strong><span class="sfc-fine">Pay {{ Money::format($total) }} in cash when the parcel arrives.</span></span></label>
                        </div>
                        @if ($err('payment_method'))<p class="sf-error" id="payment_method-error">{{ $err('payment_method') }}</p>@endif
                    </fieldset>

                    <div class="sf-panel">
                        <label class="sf-label" for="notes">Order notes <span class="sfc-optional">(optional)</span></label>
                        <textarea class="sf-textarea" id="notes" name="notes" rows="3" maxlength="1000" @if ($err('notes')) aria-invalid="true" @endif aria-describedby="{{ $describe('notes', 'notes-hint') }}" style="min-height:96px">{{ old('notes') }}</textarea>
                        @if ($err('notes'))<p class="sf-error" id="notes-error">{{ $err('notes') }}</p>@endif
                        <p class="sf-hint" id="notes-hint">Anything the shop should know, such as a gift message. Up to 1,000 characters.</p>
                    </div>

                    <div class="sfc-stack" style="gap:10px">
                        <button class="sf-btn sf-btn--block sfc-place" type="submit">Place order · {{ Money::format($total) }}</button>
                        <p class="sfc-fine" style="text-align:center">You can follow the order from your account once it's placed.</p>
                    </div>
                </form>
            </div>

            <aside class="sf-panel sf-summary" aria-labelledby="sum-title">
                <div class="sfc-panel-head"><h2 id="sum-title">Order summary</h2><a class="sf-link" href="{{ route('storefront.cart') }}">Edit cart</a></div>
                <ul class="sf-lines sfc-mini" role="list">
                    @foreach ($lines as $line)
                        @php($image = $line->imageUrl())
                        <li class="sf-line">
                            <div class="sf-line__img">@if ($image)<img src="{{ $image }}" alt="" width="112" height="112" loading="lazy">@else<div class="sf-card__ph" aria-hidden="true" style="font-size:22px">{{ mb_strtoupper(mb_substr($line->name(), 0, 1)) }}</div>@endif</div>
                            <div><div class="sf-line__top"><h3>{{ $line->name() }}</h3><span class="num">{{ Money::format($line->totalMinor()) }}</span></div>@if ($line->variantTitle() !== null)<p class="sf-line__meta sfc-variant">{{ $line->variantTitle() }}</p>@endif<p class="sf-line__meta">Qty {{ $line->item->quantity }}</p></div>
                        </li>
                    @endforeach
                </ul>
                <dl class="sf-totals">
                    <div><dt>Subtotal, {{ $units }} {{ Str::plural('item', $units) }}</dt><dd>{{ Money::format($total) }}</dd></div>
                    <div class="total"><dt>Total</dt><dd>{{ Money::format($total) }}</dd></div>
                </dl>
            </aside>
        </div>
    </div>
</div>
@endsection

@if ($errors->any())
    @push('scripts')
        <script>document.getElementById('error-summary')?.focus();</script>
    @endpush
@endif
