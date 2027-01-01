{{--
    Platform console: the payment accounts customers pay the platform with, and what a gateway checks before it approves
    the website. Needs $providers (App\Services\Billing\PlatformGateways::overview), $who (company details), $checks
    (list of {ok, text, url}) and $live (is this the live site?). Secrets are never shown.
--}}
@extends('layouts.admin', ['console' => true, 'nav' => 'gateways'])
@section('title', 'Payment gateways')
@section('content')
@php
    $done = collect($checks)->where('ok', true)->count();
    $fields = [
        'legal_name' => ['Legal name', 'As on your PAN, GST or company papers.', 120, true], 'address' => ['Address', 'Full postal address with PIN code.', 300, true],
        'city' => ['City', 'For “courts of …” in the terms.', 80, false], 'email' => ['Email address for customers', '', 120, true], 'phone' => ['Phone number for customers', '', 20, true],
        'hours' => ['When somebody answers', 'Like Monday to Saturday, 10:00 to 18:00.', 120, false], 'gstin' => ['GSTIN', 'Shown on the contact page and on invoices.', 15, false],
        'officer' => ['Person for complaints', 'Name and title, if you have one.', 120, false], 'story' => ['About the company', 'One or two sentences for the About page.', 400, false],
    ];
@endphp
<div class="page-head"><div><h1>Payment gateways</h1><p>Where money for plans, add-ons and wallets arrives. Enter the keys of one or more gateways; customers choose among those that are on.</p></div></div>

<div class="settings">
    <section class="settings__row" aria-labelledby="ready-h">
        <div class="settings__label"><h2 id="ready-h">Ready for approval</h2><p>What Razorpay, PhonePe, Paytm and Stripe look for on a website before they switch on live payments. {{ $done }} of {{ count($checks) }} done.</p></div>
        <div class="settings__panel"><ul class="list-rows method-list" role="list">
            @foreach ($checks as $check)
                <li><div class="grow"><strong>{{ $check['text'] }}</strong>@if ($check['url'])<span class="sub"><a class="link" href="{{ $check['url'] }}">{{ $check['url'] }}</a></span>@elseif ($check['hint'])<span class="sub">{{ $check['hint'] }}</span>@endif</div>
                    <span class="badge {{ $check['ok'] ? 'badge--ok' : 'badge--warn' }}">{{ $check['ok'] ? 'Done' : 'To do' }}</span></li>
            @endforeach
        </ul></div>
    </section>

    <section class="settings__row" id="company" aria-labelledby="company-h">
        <div class="settings__label"><h2 id="company-h">Your business</h2><p>Fills in the terms, privacy, refund, delivery and contact pages and the footer. They appear once the name, address, email and phone are here. Read them before you apply. A page you publish on your own website at the same address is shown instead.</p></div>
        <div class="settings__panel">
            <form method="POST" action="{{ route('platform.gateways.company') }}" data-dirty-guard>@csrf @method('PUT')
                @if ($errors->company->any())<div class="alert alert--bad" role="alert" style="margin-bottom:16px">{{ $errors->company->first() }}</div>@endif
                @foreach ($fields as $name => [$label, $hint, $max, $must])
                    <div class="field"><label class="label" for="co-{{ $name }}">{{ $label }}@unless ($must) <span class="opt">(optional)</span>@endunless</label>
                        @if (in_array($name, ['address', 'story'], true))<textarea class="textarea" id="co-{{ $name }}" name="{{ $name }}" rows="3" maxlength="{{ $max }}" @if ($must) required @endif>{{ old($name, $who[$name] ?? '') }}</textarea>
                        @else<input class="input" id="co-{{ $name }}" name="{{ $name }}" type="{{ $name === 'email' ? 'email' : ($name === 'phone' ? 'tel' : 'text') }}" maxlength="{{ $max }}" value="{{ old($name, $who[$name] ?? '') }}" @if ($must) required @endif>@endif
                        @if ($hint)<p class="hint">{{ $hint }}</p>@endif</div>
                @endforeach
                <div class="field"><label class="label" for="co-refund">Money back in the first days</label><input class="input" style="max-width:120px" id="co-refund" name="refund_days" type="number" min="0" max="90" required value="{{ old('refund_days', $who['refund_days'] ?? 7) }}"><p class="hint">Days after the first payment for a plan. Your refund page promises this. 0 for none.</p></div>
                <div class="form-actions"><button class="btn" type="submit">Save business details</button></div>
            </form>
        </div>
    </section>

    @foreach ($providers as $provider => $p)
        @include('partials.gateway-form', ['action' => route('platform.gateways.update', $provider), 'check' => route('platform.gateways.check', $provider), 'first' => false, 'payers' => 'Customers'])
    @endforeach
</div>
<p class="hint" style="margin-top:24px">{{ $live ? 'On the live site a gateway in test mode is shown only to you, so nobody can fill a wallet with test money.' : 'This is not the live site: gateways in test mode are shown to everybody here.' }}@if ($providers['razorpay']['from_file']) Razorpay uses the keys of the server’s settings file until you save it here.@endif</p>
@endsection
@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
