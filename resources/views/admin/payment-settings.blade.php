{{--
    Store admin: how shoppers pay (design/notes/PAYMENTS.md §3, §5). Design: design/pages/admin-payments.html.
    Needs: $tenant; $providers (razorpay, stripe, phonepe: label, fields, is_active, is_test_mode, saved,
    saved_count, webhook_url, and for PhonePe extra = {client_version, webhook_username});
    $cod = {enabled, fee, max_order} in rupees. Each provider form posts PUT admin.payment-settings.update
    with errors in a bag named after the provider; cash on delivery posts PUT …/payment-settings/cod.
--}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'payments'])
@use('App\Support\Money')
@section('title', 'Payments · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    $copy = [
        'razorpay' => [
            'about' => 'UPI, cards, netbanking and wallets in rupees. Copy the keys from Account and settings, API keys in your Razorpay dashboard. Saved keys are never shown again.',
            'covers' => 'UPI, cards, netbanking and wallets',
            'mode' => 'Use keys that start with rzp_test in test mode and rzp_live in live mode.',
            'placeholders' => ['api_key' => 'rzp_test_…'],
            'hook' => 'Confirms payments even when a shopper closes the window before coming back to your shop. In Razorpay, open Webhooks, add this address with the events payment.captured and order.paid, and choose a secret.',
            'webhook' => 'The secret you chose when you created the webhook in Razorpay.',
        ],
        'stripe' => [
            'about' => 'Cards, including cards issued outside India. Copy the keys from Developers, API keys in your Stripe dashboard. Saved keys are never shown again.',
            'covers' => 'Cards, including cards issued outside India',
            'mode' => 'Test keys start with pk_test and sk_test; live keys with pk_live and sk_live.',
            'placeholders' => ['api_key' => 'pk_test_…', 'webhook_secret' => 'whsec_…'],
            'hook' => 'In Stripe, open Developers, Webhooks and add an endpoint with this address for the event checkout.session.completed. Paste its signing secret below.',
            'webhook' => 'Shown as the signing secret on the endpoint in Stripe.',
        ],
        'phonepe' => [
            'about' => 'UPI through PhonePe Standard Checkout. Copy the client ID, client secret and client version from Developer settings in your PhonePe business dashboard.',
            'covers' => 'UPI with PhonePe or any UPI app',
            'mode' => 'Test mode uses PhonePe\'s sandbox and its test app; no money moves.',
            'placeholders' => [],
            'hook' => 'In the PhonePe dashboard, add this address as the webhook for the event checkout.order.completed, with a username and password you choose. Enter the same two below.',
            'webhook' => 'The password you chose for the webhook in PhonePe.',
            // Not secret: shown, and posted as client_version / webhook_username.
            'extra' => [
                'client_version' => ['label' => 'Client version', 'hint' => 'Shown next to the client ID in PhonePe, usually 1.', 'maxlength' => 10, 'inputmode' => 'numeric', 'where' => 'keys', 'style' => 'max-width:160px'],
                'webhook_username' => ['label' => 'Webhook username', 'hint' => 'The username you chose for the webhook in PhonePe.', 'maxlength' => 100, 'inputmode' => null, 'where' => 'hook', 'style' => ''],
            ],
        ],
    ];
    $fallbackCopy = ['about' => 'Saved keys are never shown again.', 'covers' => '', 'mode' => '', 'placeholders' => [], 'hook' => 'Add this address as the webhook in the gateway\'s dashboard.', 'webhook' => 'The secret you chose for the webhook.'];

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
    $copyIcon = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="8.5" y="8.5" width="11" height="11" rx="2"/><path d="M15.5 8.5V6a1.5 1.5 0 0 0-1.5-1.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/></svg>';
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

    <div class="settings">
        <section class="settings__row" aria-labelledby="checkout-h">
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
                            $c = $copy[$provider] ?? $fallbackCopy;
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

        <section class="settings__row" aria-labelledby="cod-h">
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

        @foreach ($providers as $provider => $p)
            @php
                $bag = $errors->getBag($provider);
                $mine = old('provider') === $provider;
                $active = $mine ? (bool) old('is_active') : $p['is_active'];
                $testMode = $mine ? old('is_test_mode', '1') === '1' : $p['is_test_mode'];
                $c = $copy[$provider] ?? $fallbackCopy;
                $extras = $c['extra'] ?? [];
                $id = fn (string $field): string => $provider.'-'.str_replace(['_', '.'], '-', $field);
                // Fields in page order: keys, extras that sit with the keys, then the webhook block.
                $rows = [];
                foreach (array_diff_key($p['fields'], ['webhook_secret' => true]) as $field => $label) {
                    $rows[] = ['kind' => 'secret', 'field' => $field, 'label' => $label];
                }
                foreach (['keys', 'hook'] as $where) {
                    if ($where === 'hook') {
                        $rows[] = ['kind' => 'hook'];
                    }
                    foreach ($extras as $key => $extra) {
                        if ($extra['where'] === $where) {
                            $rows[] = ['kind' => 'extra', 'field' => $key, 'name' => $key, 'key' => $key, 'extra' => ['label' => $p['extra_fields'][$key] ?? $extra['label']] + $extra];
                        }
                    }
                }
                if (isset($p['fields']['webhook_secret'])) {
                    $rows[] = ['kind' => 'secret', 'field' => 'webhook_secret', 'label' => $p['fields']['webhook_secret']];
                }
                $labelFor = fn (string $field): ?string => $p['fields'][$field] ?? $p['extra_fields'][$field] ?? $extras[$field]['label'] ?? null;
                $keysNeeded = mb_strtolower($p['fields']['api_key'] ?? 'key').' and '.mb_strtolower($p['fields']['api_secret'] ?? 'secret');
                $webhookUrl = $p['webhook_url'] ?? null;
            @endphp
            <section class="settings__row" aria-labelledby="{{ $provider }}-h">
                <div class="settings__label">
                    <h2 id="{{ $provider }}-h">{{ $p['label'] }}</h2>
                    <p>{{ $c['about'] }}</p>
                </div>
                <div class="settings__panel">
                    <form method="POST" action="{{ route('admin.payment-settings.update', $tenant->id) }}" data-dirty-guard>
                        @csrf @method('PUT')
                        <input type="hidden" name="provider" value="{{ $provider }}">

                        @if ($bag->any())
                            <div class="errors-summary" role="alert" style="margin-bottom:18px">
                                <p><strong>{{ $p['label'] }} settings were not saved.</strong></p>
                                <ul>
                                    @foreach ($bag->keys() as $field)
                                        <li>@if ($labelFor($field))<a href="#{{ $id($field) }}">{{ $labelFor($field) }}</a>: @endif{{ $bag->first($field) }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="provider-state">
                            @if ($p['saved_count'] === 0 && ! $p['is_active'])
                                <span class="badge badge--plain">Not set up</span>
                            @else
                                <span class="badge {{ $p['is_test_mode'] ? ($p['is_active'] ? 'badge--warn' : 'badge--info') : 'badge--ok' }}">{{ $p['is_test_mode'] ? 'Test mode' : 'Live mode' }}</span>
                                <span class="badge badge--plain">{{ $p['saved_count'] }} of {{ count($p['fields']) }} keys saved</span>
                                <span class="badge badge--plain">{{ $p['is_active'] ? 'On' : 'Off' }} at checkout</span>
                            @endif
                        </div>

                        <div class="switch-row">
                            <div><label class="label" for="{{ $id('is_active') }}">Offer {{ $p['label'] }} at checkout</label><p class="hint" id="{{ $id('is_active') }}-hint">Needs the {{ $keysNeeded }}. Shoppers see {{ $p['label'] }} as a way to pay.</p></div>
                            <span class="switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" id="{{ $id('is_active') }}" name="is_active" value="1" aria-describedby="{{ $id('is_active') }}-hint" @checked($active)><span></span></span>
                        </div>
                        @if ($bag->first('is_active'))<p class="error">{{ $bag->first('is_active') }}</p>@endif

                        <fieldset class="field" aria-describedby="{{ $provider }}-mode-hint">
                            <legend class="label">Mode</legend>
                            <div class="seg-radio">
                                <label><input type="radio" name="is_test_mode" value="1" @if ($p['is_active'] && ! $p['is_test_mode']) data-warn-if='["1"]' data-warn="{{ $p['label'] }} takes real payments now. In test mode no money moves and shoppers can't really pay." @endif @checked($testMode)><span>Test</span></label>
                                <label><input type="radio" name="is_test_mode" value="0" @checked(! $testMode)><span>Live</span></label>
                            </div>
                            <p class="hint" id="{{ $provider }}-mode-hint">{{ $c['mode'] }} Live mode and checkout need the {{ $keysNeeded }}.</p>
                        </fieldset>

                        @foreach ($rows as $row)
                            @if ($row['kind'] === 'hook')
                                <div class="hook">
                                    <h3>Webhook</h3>
                                    @if (filled($webhookUrl))
                                        <p class="hint">{{ $c['hook'] }}</p>
                                        <div class="field">
                                            <label class="label" for="{{ $id('webhook_url') }}">Webhook address</label>
                                            <div class="copy-field">
                                                <input class="input" id="{{ $id('webhook_url') }}" type="text" readonly value="{{ $webhookUrl }}" spellcheck="false">
                                                <button class="btn btn--secondary" type="button" data-copy="{{ $id('webhook_url') }}" data-no-pending hidden>{!! $copyIcon !!}<span data-copy-label>Copy</span><span class="sr-only"> webhook address</span></button>
                                            </div>
                                        </div>
                                    @endif
                                @continue
                            @endif
                            @php
                                $field = $row['field'];
                                $fid = $id($field);
                                $err = $bag->first($field);
                            @endphp
                            @if ($row['kind'] === 'extra')
                                @php
                                    $extra = $row['extra'];
                                @endphp
                                <div class="field">
                                    <label class="label" for="{{ $fid }}">{{ $extra['label'] }}</label>
                                    <input class="input" id="{{ $fid }}" name="{{ $row['name'] }}" type="text" @if ($field === 'client_version') pattern="[0-9]{1,3}" data-wrong="Only the version number, like 1" @endif @if ($extra['inputmode']) inputmode="{{ $extra['inputmode'] }}" @endif maxlength="{{ $extra['maxlength'] }}" autocomplete="off" spellcheck="false" value="{{ $mine ? (string) old($field, '') : (string) ($p['extra'][$row['key']] ?? '') }}" aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif @if ($extra['style']) style="{{ $extra['style'] }}" @endif>
                                    @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                                    <p class="hint" id="{{ $fid }}-hint">{{ $extra['hint'] }}</p>
                                </div>
                            @else
                                @php
                                    $type = $field === 'api_key' ? 'text' : 'password';
                                    $optional = $field === 'webhook_secret' && $provider !== 'phonepe';
                                @endphp
                                <div class="field">
                                    <label class="label" for="{{ $fid }}">{{ $row['label'] }}@if ($optional) <span class="opt">(optional)</span>@endif</label>
                                    @if ($p['saved'][$field] ?? false)
                                        <details class="secret" @if ($err) open @endif>
                                            <summary><span class="secret__saved"><span class="secret__dots" aria-hidden="true">••••••••••••</span><span class="badge badge--ok">Saved</span></span><span class="secret__btn"><span class="when-closed">Replace key</span><span class="when-open">Keep saved key</span></span></summary>
                                            <div class="secret__new">
                                                <input class="input" id="{{ $fid }}" name="{{ $field }}" type="{{ $type }}" autocomplete="off" spellcheck="false" maxlength="500" aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif>
                                                @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                                                <p class="hint" id="{{ $fid }}-hint">Paste the new value. Leave empty to keep the saved one.</p>
                                            </div>
                                        </details>
                                    @else
                                        <input class="input" id="{{ $fid }}" name="{{ $field }}" type="{{ $type }}" autocomplete="off" spellcheck="false" maxlength="500" @if (in_array($field, ['api_key', 'api_secret'], true)) data-need-if="is_active=1|is_test_mode=0" data-miss="{{ $p['label'] }} needs this before it is switched on or goes live" @endif @if (isset($c['placeholders'][$field])) placeholder="{{ $c['placeholders'][$field] }}" @endif aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif>
                                        @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                                        <p class="hint" id="{{ $fid }}-hint">{{ $field === 'webhook_secret' ? 'Not saved yet. '.$c['webhook'] : 'Not saved yet. Once saved, it is never shown again.' }}</p>
                                    @endif
                                </div>
                            @endif
                        @endforeach
                        </div>{{-- .hook --}}

                        <div class="form-actions"><button class="btn {{ $loop->first ? '' : 'btn--secondary' }}" type="submit">Save {{ $p['label'] }} settings</button></div>
                    </form>
                </div>
            </section>
        @endforeach
    </div>
@endsection

@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
