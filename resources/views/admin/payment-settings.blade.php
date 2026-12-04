@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'payments'])
@section('title', 'Payments · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    $copy = [
        'razorpay' => [
            'about' => 'For payments in rupees. Copy the keys from API keys in your Razorpay dashboard. Saved keys are never shown again.',
            'mode' => 'Use keys that start with rzp_test in test mode and rzp_live in live mode.',
            'placeholders' => ['api_key' => 'rzp_test_…'],
            'webhook' => 'The secret you chose when you created the webhook in Razorpay.',
        ],
        'stripe' => [
            'about' => 'For card payments. Copy the keys from Developers, API keys in your Stripe dashboard. Saved keys are never shown again.',
            'mode' => 'Test keys start with pk_test and sk_test; live keys with pk_live and sk_live.',
            'placeholders' => ['api_key' => 'pk_test_…', 'webhook_secret' => 'whsec_…'],
            'webhook' => 'Shown as the signing secret on the webhook endpoint in Stripe.',
        ],
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Payments</h1>
            <p>How shoppers pay at checkout on <span class="nowrap">{{ $tenant->platform_host }}</span>, and the gateway keys you have saved.</p>
        </div>
    </div>

    <div class="alert alert--warn pay-notice" role="note">
        <x-icon name="alert" />
        <div>
            <p><strong>Online payments are simulated.</strong> Shoppers choose cash on delivery or pay online through Studio's test gateway, which marks the order paid straight away without charging anyone.</p>
            <p>Razorpay and Stripe keys saved below are stored encrypted, but checkout does not use them yet.</p>
        </div>
    </div>

    <div class="settings">
        <section class="settings__row" aria-labelledby="checkout-h">
            <div class="settings__label">
                <h2 id="checkout-h">At checkout today</h2>
                <p>What shoppers can pick when they place an order. Both are always offered.</p>
            </div>
            <div class="settings__panel">
                <ul class="list-rows method-list" role="list">
                    <li>
                        <div class="grow"><strong>Cash on delivery</strong><span class="sub">The order arrives as Pending and Unpaid. You confirm it in Orders and mark it paid when the cash is in.</span></div>
                        <span class="badge badge--ok">On</span>
                    </li>
                    <li>
                        <div class="grow"><strong>Pay online</strong><span class="sub">The test gateway marks the order Paid and Confirmed at once. No money moves.</span></div>
                        <span class="badge badge--warn">Simulated</span>
                    </li>
                </ul>
            </div>
        </section>

        @foreach ($providers as $provider => $p)
            @php
                $bag = $errors->getBag($provider);
                $mine = old('provider') === $provider;
                $active = $mine ? (bool) old('is_active') : $p['is_active'];
                $testMode = $mine ? old('is_test_mode', '1') === '1' : $p['is_test_mode'];
                $c = $copy[$provider];
                $id = fn (string $field): string => $provider.'-'.str_replace('_', '-', $field);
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
                                        <li>@if (isset($p['fields'][$field]))<a href="#{{ $id($field) }}">{{ $p['fields'][$field] }}</a>: @endif{{ $bag->first($field) }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="provider-state">
                            @if ($p['saved_count'] === 0 && ! $p['is_active'])
                                <span class="badge badge--plain">Not set up</span>
                            @else
                                <span class="badge {{ $p['is_test_mode'] ? 'badge--info' : 'badge--warn' }}">{{ $p['is_test_mode'] ? 'Test mode' : 'Live mode' }}</span>
                                <span class="badge badge--plain">{{ $p['saved_count'] }} of 3 keys saved</span>
                                <span class="badge badge--plain">{{ $p['is_active'] ? 'On' : 'Off' }} at checkout</span>
                            @endif
                        </div>

                        <div class="switch-row">
                            <div><label class="label" for="{{ $id('is_active') }}">Offer {{ $p['label'] }} at checkout</label><p class="hint" id="{{ $id('is_active') }}-hint">Saved for when Studio connects to {{ $p['label'] }}. Checkout ignores it today.</p></div>
                            <span class="switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" id="{{ $id('is_active') }}" name="is_active" value="1" aria-describedby="{{ $id('is_active') }}-hint" @checked($active)><span></span></span>
                        </div>

                        <fieldset class="field" aria-describedby="{{ $provider }}-mode-hint">
                            <legend class="label">Mode</legend>
                            <div class="seg-radio">
                                <label><input type="radio" name="is_test_mode" value="1" @checked($testMode)><span>Test</span></label>
                                <label><input type="radio" name="is_test_mode" value="0" @checked(! $testMode)><span>Live</span></label>
                            </div>
                            <p class="hint" id="{{ $provider }}-mode-hint">{{ $c['mode'] }} Live mode and checkout need the {{ mb_strtolower($p['fields']['api_key']) }} and {{ mb_strtolower($p['fields']['api_secret']) }}.</p>
                        </fieldset>

                        @foreach ($p['fields'] as $field => $label)
                            @php
                                $fid = $id($field);
                                $err = $bag->first($field);
                                $type = $field === 'api_key' ? 'text' : 'password';
                                $optional = $field === 'webhook_secret';
                            @endphp
                            <div class="field">
                                <label class="label" for="{{ $fid }}">{{ $label }}@if ($optional) <span class="opt">(optional)</span>@endif</label>
                                @if ($p['saved'][$field])
                                    <details class="secret" @if ($err) open @endif>
                                        <summary><span class="secret__saved"><span class="secret__dots" aria-hidden="true">••••••••••••</span><span class="badge badge--ok">Saved</span></span><span class="secret__btn"><span class="when-closed">Replace key</span><span class="when-open">Keep saved key</span></span></summary>
                                        <div class="secret__new">
                                            <input class="input" id="{{ $fid }}" name="{{ $field }}" type="{{ $type }}" autocomplete="off" spellcheck="false" maxlength="500" aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif>
                                            @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                                            <p class="hint" id="{{ $fid }}-hint">Paste the new value. Leave empty to keep the saved one.</p>
                                        </div>
                                    </details>
                                @else
                                    <input class="input" id="{{ $fid }}" name="{{ $field }}" type="{{ $type }}" autocomplete="off" spellcheck="false" maxlength="500" @if (isset($c['placeholders'][$field])) placeholder="{{ $c['placeholders'][$field] }}" @endif aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif>
                                    @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                                    <p class="hint" id="{{ $fid }}-hint">{{ $optional ? 'Not saved yet. '.$c['webhook'] : 'Not saved yet. Once saved, it is never shown again.' }}</p>
                                @endif
                            </div>
                        @endforeach

                        <div class="form-actions"><button class="btn {{ $loop->first ? '' : 'btn--secondary' }}" type="submit">Save {{ $p['label'] }} settings</button></div>
                    </form>
                </div>
            </section>
        @endforeach
    </div>
@endsection
