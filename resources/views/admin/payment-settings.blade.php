{{--
    Store admin: how shoppers pay (design/notes/PAYMENTS.md §3, §5). Design: design/pages/admin-payments.html.
    Needs: $tenant; $providers (razorpay, stripe, phonepe, paytm: label, fields, is_active, is_test_mode, saved,
    saved_count, webhook_url, and for PhonePe extra = {client_version, webhook_username});
    $cod = {enabled, fee, max_order} in rupees. Each provider form posts PUT admin.payment-settings.update
    with errors in a bag named after the provider; cash on delivery posts PUT …/payment-settings/cod.
--}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'payments'])
@use('App\Support\Money')
@section('title', 'Payments · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    // Cash on delivery: saved values, or what was just posted to its form.
    $cod = is_array($cod ?? null) ? $cod : [];
    $codBag = $errors->getBag('cod')->any() ? $errors->getBag('cod') : $errors->getBag('default');
    $codMine = old('provider') === null && (old('fee') !== null || old('max_order') !== null || old('enabled') !== null);
    $codEnabled = $codMine ? old('enabled') === '1' : (bool) ($cod['enabled'] ?? false);
    $codFee = $codMine ? (string) old('fee', '') : (string) ($cod['fee'] ?? '');
    $codMax = $codMine ? (string) old('max_order', '') : (string) ($cod['max_order'] ?? '');
    $codAction = app('router')->has('admin.payment-settings.cod')
        ? route('admin.payment-settings.cod', $tenant->id)
        : url('/sites/'.$tenant->id.'/payment-settings/cod');
    $rupeeText = function ($rupees): ?string {
        $clean = str_replace([',', '₹', ' '], '', (string) $rupees);
        return is_numeric($clean) ? Money::format((int) round((float) $clean * 100)) : null;
    };
    $codLabels = ['enabled' => ['cod-enabled', 'Offer cash on delivery'], 'fee' => ['cod-fee', 'Fee'], 'max_order' => ['cod-max', 'Largest order']];
    $anyOn = ($cod['enabled'] ?? false) || collect($providers)->contains(fn ($p) => (bool) ($p['is_active'] ?? false));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Payments</h1>
            <p>How shoppers pay at checkout on <span class="nowrap">{{ $tenant->platform_host }}</span>. Online payments go straight to your own gateway account.</p>
        </div>
    </div>

    @unless ($anyOn)
        <div class="alert alert--warn pay-notice" role="note">
            <x-icon name="alert" />
            <p><strong>Shoppers can't place orders yet.</strong> Turn on cash on delivery or a payment gateway below.</p>
        </div>
    @endunless

    <x-pages :of="['checkout' => 'At checkout now', 'cod' => 'Cash on delivery', 'online' => 'Online payments']" />
    <div class="settings">
        <section data-page="checkout" class="settings__row" aria-labelledby="checkout-h">
            <div class="settings__label">
                <h2 id="checkout-h">At checkout now</h2>
                <p>What shoppers can pick when they place an order. Online orders wait as Unpaid until the gateway confirms the payment.</p>
            </div>
            <div class="settings__panel">
                <ul class="list-rows method-list" role="list">
                    <li>
                        <div class="grow"><strong>Cash on delivery</strong>
                            <span class="sub">
                                @if ($cod['enabled'] ?? false)
                                    @php
                                        $feeText = $rupeeText($cod['fee'] ?? 0);
                                        $maxText = filled($cod['max_order'] ?? null) ? $rupeeText($cod['max_order']) : null;
                                    @endphp
                                    {{ $feeText && $feeText !== '₹0' ? 'Fee '.$feeText : 'No fee' }}{{ $maxText ? ', for orders up to '.$maxText : ', any order value' }}
                                @else
                                    Not offered
                                @endif
                            </span>
                        </div>
                        <span class="badge {{ ($cod['enabled'] ?? false) ? 'badge--ok' : 'badge--plain' }}">{{ ($cod['enabled'] ?? false) ? 'On' : 'Off' }}</span>
                    </li>
                    @foreach ($providers as $provider => $p)
                        @php
                            $c = \App\Payments\GatewayCopy::for($provider);
                        @endphp
                        <li>
                            <div class="grow"><strong>{{ $p['label'] }}</strong>
                                <span class="sub">
                                    @if (! $p['is_active'])
                                        {{ $p['saved_count'] === 0 ? 'Not set up' : 'Keys saved, not offered at checkout' }}
                                    @elseif ($p['is_test_mode'])
                                        Test mode: shoppers can only pay with {{ $p['label'] }}'s test details, and no money moves
                                    @else
                                        {{ $c['covers'] ?: 'Online payments' }}
                                    @endif
                                </span>
                            </div>
                            @if (! $p['is_active'])
                                <span class="badge badge--plain">Off</span>
                            @elseif ($p['is_test_mode'])
                                <span class="badge badge--warn">Test mode</span>
                            @else
                                <span class="badge badge--ok">Live</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section data-page="cod" class="settings__row" aria-labelledby="cod-h">
            <div class="settings__label">
                <h2 id="cod-h">Cash on delivery</h2>
                <p>The shopper pays the courier in cash. Orders arrive as Pending and Unpaid; you mark them paid when the cash is in.</p>
            </div>
            <div class="settings__panel">
                <form method="POST" action="{{ $codAction }}" data-dirty-guard novalidate>
                    @csrf @method('PUT')
                    @if ($codBag->any())
                        <div class="errors-summary" role="alert" style="margin-bottom:18px">
                            <p><strong>Cash on delivery was not saved.</strong></p>
                            <ul>
                                @foreach ($codBag->keys() as $field)
                                    <li>@isset($codLabels[$field])<a href="#{{ $codLabels[$field][0] }}">{{ $codLabels[$field][1] }}</a>: @endisset{{ $codBag->first($field) }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="switch-row">
                        <div><label class="label" for="cod-enabled">Offer cash on delivery</label><p class="hint" id="cod-enabled-hint">Only for PIN codes you deliver to.</p></div>
                        <span class="switch"><input type="hidden" name="enabled" value="0"><input type="checkbox" id="cod-enabled" name="enabled" value="1" aria-describedby="cod-enabled-hint" @checked($codEnabled)><span></span></span>
                    </div>
                    @if ($codBag->first('enabled'))<p class="error">{{ $codBag->first('enabled') }}</p>@endif
                    <div class="field-row">
                        <div class="field">
                            <label class="label" for="cod-fee">Fee</label>
                            <div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="cod-fee" name="fee" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write rupees, like 49" type="text" inputmode="decimal" autocomplete="off" value="{{ $codFee }}" aria-describedby="{{ $codBag->first('fee') ? 'cod-fee-err ' : '' }}cod-fee-hint" @if ($codBag->first('fee')) aria-invalid="true" @endif></div>
                            @if ($codBag->first('fee'))<p class="error" id="cod-fee-err">{{ $codBag->first('fee') }}</p>@endif
                            <p class="hint" id="cod-fee-hint">Added to the order when the shopper picks cash on delivery. 0 for no fee.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="cod-max">Largest order <span class="opt">(optional)</span></label>
                            <div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="cod-max" name="max_order" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write rupees, like 10,000, or leave it empty" type="text" inputmode="decimal" autocomplete="off" value="{{ $codMax }}" aria-describedby="{{ $codBag->first('max_order') ? 'cod-max-err ' : '' }}cod-max-hint" @if ($codBag->first('max_order')) aria-invalid="true" @endif></div>
                            @if ($codBag->first('max_order'))<p class="error" id="cod-max-err">{{ $codBag->first('max_order') }}</p>@endif
                            <p class="hint" id="cod-max-hint">Orders above this, before the fee, must be paid online. Leave empty for no limit.</p>
                        </div>
                    </div>
                    <div class="form-actions"><button class="btn btn--secondary" type="submit">Save cash on delivery</button></div>
                </form>
            </div>
        </section>

        <div data-page="online" class="settings pay-gateways">
        @foreach ($providers as $provider => $p)
            @include('partials.gateway-form', ['action' => route('admin.payment-settings.update', $tenant->id), 'check' => route('admin.payment-settings.check', [$tenant->id, $provider]), 'first' => $loop->first, 'payers' => 'Shoppers'])
        @endforeach
        </div>
    </div>
@endsection

@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
