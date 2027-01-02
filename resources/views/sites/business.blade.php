{{--
    Business details of a site (SiteBusinessController). Needs $site, $who, $store, $missing (names of what the legal
    pages still need), $pages (address => title) and $zone.
--}}
@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'business'])
@section('title', 'Business details')
@section('content')
@php
    $v = fn (string $k) => old($k, $who[$k] ?? '');
    $field = function (string $name, string $label, string $hint = '', array $attr = [], bool $must = false) use ($v) {
        return compact('name', 'label', 'hint', 'attr', 'must') + ['value' => $v($name)];
    };
@endphp
<div class="page-head"><div><h1>Business details</h1><p>Who runs this {{ $store ? 'store' : 'site' }}. Buyers, payment gateways and the law want to know.</p></div></div>
<x-pages :of="['who' => 'Who you are', 'zone' => 'Time zone', 'gst' => 'GST', 'returns' => 'Returns and delivery', 'legal' => 'Legal pages']" />
<form class="settings" method="POST" action="{{ route('sites.business.update', $site->id) }}" data-dirty-guard novalidate>@csrf @method('PUT')
    <section data-page="who" class="settings__row" aria-labelledby="who-h">
        <div class="settings__label"><h2 id="who-h">Who you are</h2><p>Shown on your legal pages{{ $store ? ' and invoices' : '' }}.</p></div>
        <div class="settings__panel">
            @foreach ([
                $field('legal_name', 'Legal name', 'As on your PAN, GST or company papers.', ['maxlength' => 120], true), $field('address', 'Address', 'Full postal address with PIN code.', ['maxlength' => 300], true),
                $field('city', 'City', 'Disputes go to the courts of this city.', ['maxlength' => 80]), $field('email', 'Email address for customers', '', ['type' => 'email', 'maxlength' => 120], true),
                $field('phone', 'Phone number for customers', '', ['type' => 'tel', 'maxlength' => 20], true), $field('hours', 'When somebody answers', 'Like Monday to Saturday, 10:00 to 18:00.', ['maxlength' => 120]),
                $field('officer', 'Person for complaints', 'Name and title, if you have one.', ['maxlength' => 120]),
            ] as $f)
                <div class="field"><label class="label" for="b-{{ $f['name'] }}">{{ $f['label'] }}@unless ($f['must']) <span class="opt">(optional)</span>@endunless</label>
                    <input class="input" id="b-{{ $f['name'] }}" name="{{ $f['name'] }}" value="{{ $f['value'] }}" @foreach ($f['attr'] as $a => $x){{ $a }}="{{ $x }}" @endforeach @if ($f['must']) required @endif @error($f['name']) aria-invalid="true" @enderror>
                    @error($f['name'])<p class="error">{{ $message }}</p>@enderror @if ($f['hint'])<p class="hint">{{ $f['hint'] }}</p>@endif</div>
            @endforeach
        </div>
    </section>

    <section data-page="zone" class="settings__row" aria-labelledby="zone-h">
        <div class="settings__label"><h2 id="zone-h">Time zone</h2><p>Times of orders, messages and changes are shown in it.</p></div>
        <div class="settings__panel"><div class="field"><label class="label" for="b-zone">Time zone</label>
            <select class="select" id="b-zone" name="timezone">@foreach (\DateTimeZone::listIdentifiers() as $z)<option @selected(old('timezone', $zone) === $z)>{{ $z }}</option>@endforeach</select>@error('timezone')<p class="error">{{ $message }}</p>@enderror</div></div>
    </section>

    @if ($store)
    <section data-page="gst" class="settings__row" aria-labelledby="gst-h">
        <div class="settings__label"><h2 id="gst-h">GST</h2><p>Your prices include GST. When it is on, orders show how much of the price is tax and you get GST invoices. Ask your accountant which rate each product has.</p></div>
        <div class="settings__panel">
            <label class="check"><input type="hidden" name="gst_on" value="0"><input type="checkbox" name="gst_on" value="1" @checked(old('gst_on', $who['gst_on']))> <span>I am registered for GST</span></label>
            <div class="field" style="margin-top:16px"><label class="label" for="b-gstin">GSTIN <span class="opt">(needed when GST is on)</span></label><input class="input" id="b-gstin" name="gstin" value="{{ $v('gstin') }}" maxlength="15" autocapitalize="characters" spellcheck="false" @error('gstin') aria-invalid="true" @enderror>@error('gstin')<p class="error">{{ $message }}</p>@enderror</div>
            <div class="field"><label class="label" for="b-rate">Usual rate</label><select class="select" id="b-rate" name="gst_rate">@foreach (\App\Support\Gst::RATES as $rate)<option value="{{ $rate }}" @selected((int) $v('gst_rate') === $rate)>{{ \App\Support\Gst::percent($rate) }}</option>@endforeach</select><p class="hint">For products without a rate of their own. Delivery is taxed like the highest rate in the order.</p></div>
        </div>
    </section>

    <section data-page="returns" class="settings__row" aria-labelledby="ret-h">
        <div class="settings__label"><h2 id="ret-h">Returns and delivery</h2><p>Your refund and delivery pages promise this.</p></div>
        <div class="settings__panel">
            <div class="field-row">
                @foreach (['return_days' => 'Days to return', 'dispatch_days' => 'Days until you ship', 'delivery_days' => 'Days on the way'] as $name => $label)
                    <div class="field"><label class="label" for="b-{{ $name }}">{{ $label }}</label><input class="input" id="b-{{ $name }}" name="{{ $name }}" type="number" min="0" max="90" required value="{{ $v($name) }}">@error($name)<p class="error">{{ $message }}</p>@enderror</div>
                @endforeach
            </div>
            <p class="hint">0 days to return means you take back only faulty or wrong items.</p>
            <div class="field"><label class="label" for="b-paidby">Who pays for a return</label><select class="select" id="b-paidby" name="return_paid_by"><option value="buyer" @selected($v('return_paid_by') === 'buyer')>The buyer, unless the item is faulty</option><option value="seller" @selected($v('return_paid_by') === 'seller')>You</option></select></div>
        </div>
    </section>
    @endif

    <section data-page="legal" class="settings__row" aria-labelledby="legal-h">
        <div class="settings__label"><h2 id="legal-h">Legal pages</h2><p>Payment gateways look for these before they approve {{ $store ? 'a store' : 'a website' }}. They are linked in your footer. A page you publish in Design at the same address is shown instead. Read them, and have a lawyer check them if you can.</p></div>
        <div class="settings__panel"><ul class="list-rows" role="list">
            @foreach ($pages as $slug => $title)
                <li><div class="grow"><strong>{{ $title }}</strong><span class="sub">@if ($missing === [])<a class="link" href="{{ $site->publicUrl('/'.$slug) }}" target="_blank" rel="noopener">{{ $site->publicUrl('/'.$slug) }}</a>@else Needs: {{ implode(', ', $missing) }}@endif</span></div>
                    <span class="badge {{ $missing === [] ? 'badge--ok' : 'badge--warn' }}">{{ $missing === [] ? 'Ready' : 'Waiting' }}</span></li>
            @endforeach
        </ul></div>
    </section>
    <div class="form-actions"><button class="btn" type="submit">Save business details</button></div>
</form>
@endsection
@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
