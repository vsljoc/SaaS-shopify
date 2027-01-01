@extends('layouts.admin', ['console' => true, 'nav' => 'plans'])
@use('App\Billing\FeatureCatalog')
@use('App\Http\Requests\BillingAddonRequest')
@use('App\Support\Rupees')
@php
    $title = $addon ? 'Edit '.$addon->name : 'New add-on';
    $counted = array_values(array_filter(FeatureCatalog::addable(), fn ($key) => FeatureCatalog::unit($key) !== null));
    $switched = array_values(array_diff(FeatureCatalog::addable(), $counted));
    $sizes = array_values(array_filter($counted, fn ($key) => FeatureCatalog::unit($key) === FeatureCatalog::UNIT_BYTES));
    $gives = old('gives', $addon ? ($addon->feature_key ?? BillingAddonRequest::SERVICE) : '');
    $amount = old('amount', $addon?->amount === null ? '' : (FeatureCatalog::unit($addon->feature_key) === FeatureCatalog::UNIT_BYTES ? FeatureCatalog::bytesForInput($addon->amount) : (string) $addon->amount));
    if (in_array($gives, $sizes, true) && is_numeric($amount)) {
        $amount = FeatureCatalog::bytesForInput((int) $amount);
    }
    $pay = old('pay', $addon && ! $addon->repeats ? 'once' : 'period');
    $any = fn (array $keys): string => implode('|', array_map(fn ($key) => 'gives='.$key, $keys));
    $service = 'gives='.BillingAddonRequest::SERVICE;
    $price = fn (string $name): string => (string) old($name, $addon ? Rupees::forInput($addon->{$name.'_minor'}) : '');
@endphp
@section('title', $title)
@section('content')
<div class="page-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('platform.plans.index') }}">Plans &amp; add-ons</a><span aria-hidden="true">/</span><span aria-current="page">{{ $title }}</span></nav>
    <div><h1>{{ $title }}</h1><p>{{ $buyers > 0 ? 'Who has it keeps the price and the size they bought. New buyers get what you save.' : 'More of one thing, or a service you do yourself, on top of any plan.' }}</p></div>
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert" style="margin-bottom:20px">{{ $errors->first() }}</div>@endif
<div data-job-page="{{ $title }}" data-job-note="Sold on top of any plan" @if ($addon) data-job-edit @endif data-then="{{ $buyers > 0 ? 'Who has it keeps what they bought|New buyers get what you saved' : 'You can change, switch off or copy it at any time' }}">
<form method="POST" action="{{ $addon ? route('platform.plans.addons.update', $addon->id) : route('platform.plans.addons.store') }}" data-dirty-guard novalidate>
    @csrf @if ($addon) @method('PUT') @endif
    <div class="settings">
        <section class="settings__row" aria-labelledby="ad-what" data-step="What it gives">
            <div class="settings__label"><h2 id="ad-what">What it gives</h2><p>Buyers get it on top of what their plan has.</p></div>
            <div class="settings__panel">
                <div class="field"><label class="label" for="gives">What do buyers get?</label>
                    <select class="select" id="gives" name="gives" required data-miss="Choose what buyers get" @error('gives') aria-invalid="true" @enderror>
                        <option value="">Choose</option>
                        <optgroup label="More of something">@foreach ($counted as $key)<option value="{{ $key }}" @selected($gives === $key)>{{ FeatureCatalog::label($key) }}</option>@endforeach</optgroup>
                        <optgroup label="Something switched on">@foreach ($switched as $key)<option value="{{ $key }}" @selected($gives === $key)>{{ FeatureCatalog::label($key) }}</option>@endforeach</optgroup>
                        <optgroup label="Your own work"><option value="{{ BillingAddonRequest::SERVICE }}" @selected($gives === BillingAddonRequest::SERVICE)>A service you do by hand</option></optgroup>
                    </select>@error('gives')<p class="error">{{ $message }}</p>@enderror</div>
                <div class="field" data-when="{{ $any($counted) }}"><label class="label" for="amount">How much does one of it add?</label>
                    <input class="input" id="amount" name="amount" value="{{ $amount }}" autocomplete="off" data-need-if="{{ $any($counted) }}" data-miss="Write how much one of it adds" pattern="\s*(?:\d{1,6}(?:\.\d{1,3})?\s*(?:[KkMmGgTt][Bb])|\d+)\s*" data-wrong="Write a number, or a size like 10 GB for storage" @error('amount') aria-invalid="true" @enderror>
                    @error('amount')<p class="error">{{ $message }}</p>@enderror<p class="hint">A number like 1 or 500. For storage a size like 10 GB.</p></div>
                <p class="hint" data-when="gives=calendar.video">Everybody in a meeting counts: 30 minutes with 2 people use 60. It also switches video meetings on in plans without them.{{ app(\App\Services\Calendar\Video\LiveKit::class)->enabled() ? '' : ' Buyers do not see it yet: no video server is connected.' }}</p>
                <p class="hint" data-when="{{ $service }}">When somebody buys it, you get an email and it waits under “To do for customers”.</p>
            </div>
        </section>
        <section class="settings__row" aria-labelledby="ad-name" data-step="Name">
            <div class="settings__label"><h2 id="ad-name">Name</h2><p>What buyers read.</p></div>
            <div class="settings__panel">
                <div class="field"><label class="label" for="name">Name</label><input class="input" id="name" name="name" maxlength="120" required data-miss="Write the name buyers will see" value="{{ old('name', $addon->name ?? '') }}" placeholder="10 GB more storage" @error('name') aria-invalid="true" @enderror>@error('name')<p class="error">{{ $message }}</p>@enderror</div>
                <div class="field"><label class="label" for="summary">Line under the name <span class="hint">if you like</span></label><input class="input" id="summary" name="summary" maxlength="200" value="{{ old('summary', $addon->summary ?? '') }}" placeholder="Room for more pictures." @error('summary') aria-invalid="true" @enderror>@error('summary')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
        </section>
        <section class="settings__row" aria-labelledby="ad-price" data-step="Price">
            <div class="settings__label"><h2 id="ad-price">Price</h2><p>In rupees. Buyers pay for a month or a year, as they do for their plan.</p></div>
            <div class="settings__panel">
                <fieldset class="field" data-when="{{ $service }}" data-when-only><legend class="label">How is it paid?</legend>
                    <div class="choice-grid choice-grid--2">
                        <label class="choice choice--radio"><input type="radio" name="pay" value="once" @checked($pay === 'once')><span class="choice__title">Once</span><span class="choice__text">Like setting up a store</span></label>
                        <label class="choice choice--radio"><input type="radio" name="pay" value="period" @checked($pay !== 'once')><span class="choice__title">With the plan</span><span class="choice__text">Every month or year</span></label>
                    </div></fieldset>
                <div class="price-pair" data-when="gives!={{ BillingAddonRequest::SERVICE }}|pay=period">
                    @foreach (['monthly' => 'For a month', 'annual' => 'For a year'] as $name => $word)
                    <div class="field"><label class="label" for="{{ $name }}">{{ $word }}</label><div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="{{ $name }}" name="{{ $name }}" type="text" inputmode="decimal" autocomplete="off" data-need-if="gives!={{ BillingAddonRequest::SERVICE }}|pay=period" data-miss="Write the price" pattern="(?:0|[1-9][0-9]{0,6}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write an amount like 99 or 99.50" value="{{ $price($name) }}" @error($name) aria-invalid="true" @enderror></div>@error($name)<p class="error">{{ $message }}</p>@enderror</div>
                    @endforeach
                </div>
                <div class="field" data-when="{{ $service }}&pay=once"><label class="label" for="once">Price</label><div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="once" name="once" type="text" inputmode="decimal" autocomplete="off" data-need-if="{{ $service }}&pay=once" data-miss="Write the price" pattern="(?:0|[1-9][0-9]{0,6}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write an amount like 4,999" value="{{ $price('once') }}" @error('once') aria-invalid="true" @enderror></div>@error('once')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
        </section>
        <section class="settings__row" aria-labelledby="ad-sale" data-step="On sale">
            <div class="settings__label"><h2 id="ad-sale">On sale</h2><p>You can switch it on and off in the list at any time.</p></div>
            <div class="settings__panel">
                <div class="field-row">
                    <div class="field"><label class="label" for="category">For which sites?</label><select class="select" id="category" name="category"><option value="">All of them</option><option value="ecommerce" @selected(old('category', $addon->category ?? '') === 'ecommerce')>Only online stores</option><option value="dynamic_website" @selected(old('category', $addon->category ?? '') === 'dynamic_website')>Only business websites</option></select></div>
                    <div class="field"><label class="label" for="most">How many can one person have?</label><input class="input" id="most" name="most" type="number" min="1" max="1000" step="1" inputmode="numeric" required data-miss="Write how many at most" value="{{ old('most', $addon->most ?? 10) }}" @error('most') aria-invalid="true" @enderror>@error('most')<p class="error">{{ $message }}</p>@enderror<p class="hint">At most. What is only switched on is had once.</p></div>
                </div>
                <input type="hidden" name="active" value="0">
                <label class="check" for="active"><input type="checkbox" id="active" name="active" value="1" @checked(old('active', $addon?->active ? '1' : '0') === '1')><span><strong>People can buy it</strong></span></label>
            </div>
        </section>
    </div>
    <div class="savebar">
        <span class="state" data-save-state>{{ $errors->any() ? 'Not saved. Fix the fields above.' : ($addon ? 'No changes yet' : 'Not saved yet') }}</span>
        <div class="form-actions" style="margin:0"><a class="btn btn--ghost" href="{{ route('platform.plans.index') }}#add-ons">Cancel</a><button class="btn" type="submit">{{ $addon ? 'Save' : 'Make the add-on' }}</button></div>
    </div>
</form>
</div>
@endsection
