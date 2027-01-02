@extends('layouts.admin', ['console' => true, 'nav' => 'plans'])
@use('App\Billing\FeatureCatalog')
@use('App\Support\Rupees')
@php
    $title = $plan ? 'Edit '.$plan->name : 'New plan';
    $prices = ['INR' => ['In India, in rupees', '₹'], 'USD' => ['Everywhere else, in US dollars', '$']];
    $had = $plan?->features->keyBy('feature_key');
    $unitHint = [
        'assistants' => 'How many chatbots can be on.', 'sources' => 'Documents, pages and texts a chatbot can learn from.', 'deployments' => 'Websites a chatbot can be shown on.',
        'credits' => 'Given every month.', 'event_types' => 'Kinds of meetings people can book.',
        'minutes' => 'Everybody in a meeting counts: 30 minutes with 2 people use 60.'.(app(\App\Services\Calendar\Video\LiveKit::class)->enabled() ? '' : ' Buyers do not see it yet: no video server is connected.'),
        'marketplaces' => 'Counted over all sites of the owner. Only marketplaces you have switched on can be connected.',
        'orders' => 'In a calendar month. Above it orders still count, but no marketplace can be added.',
        'places' => 'Warehouses and shops. The first one is always there.',
        FeatureCatalog::UNIT_PRODUCTS => 'Drafts and samples count too.', FeatureCatalog::UNIT_SEATS => 'The owner and open invitations count too.',
        FeatureCatalog::UNIT_BYTES => 'Like 500 MB or 2 GB.',
    ];
    $fieldFor = function (string $key): array {
        if (preg_match('/^(?:prices|amounts)\.(INR|USD)\.(monthly|annual)$/', $key, $m)) {
            return ['p-'.strtolower($m[1]).'-'.$m[2], ($m[1] === 'INR' ? 'Rupees' : 'Dollars').' for a '.($m[2] === 'annual' ? 'year' : 'month')];
        }
        if (preg_match('/^features\.(\d+)\.limit$/', $key, $m)) {
            return ['f'.$m[1].'-limit', FeatureCatalog::label(FeatureCatalog::KEYS[(int) $m[1]] ?? '')];
        }

        return ['code' => ['code', 'Code'], 'name' => ['name', 'Name'], 'summary' => ['summary', 'Line under the name'], 'category' => ['category-all', 'Who it is for']][$key] ?? [null, null];
    };
    $category = old('category', $plan->category ?? 'all');
    $groups = collect($groups);
    $checked = $groups->map(fn ($keys) => array_values(array_intersect($keys, FeatureCatalog::WORKS)))->filter();
    $unread = array_values(array_diff(array_keys(FeatureCatalog::DEFINITIONS), FeatureCatalog::WORKS));
    $then = $plan === null ? 'You can change, switch off or copy it at any time'
        : ($buyers > 0 ? ($buyers === 1 ? 'The site that has' : 'The '.$buyers.' sites that have').' it now '.($buyers === 1 ? 'keeps' : 'keep').' the old price and limits|New buyers get what you saved' : 'Nobody has it now, so it simply changes');
@endphp
@section('title', $title)
@section('content')
<div class="page-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('platform.plans.index') }}">Plans &amp; add-ons</a><span aria-hidden="true">/</span><span aria-current="page">{{ $title }}</span></nav>
    <div><h1>{{ $title }}</h1><p>{{ $buyers > 0 ? 'Who has it now keeps the old price and limits. New buyers get what you save.' : 'What it costs and what is included.' }}</p></div>
</div>

@if ($errors->any())
<div class="errors-summary" role="alert" tabindex="-1" id="errors" style="margin-bottom:24px">
    <p><strong>Fix {{ count($errors->keys()) === 1 ? 'this field' : count($errors->keys()).' fields' }}, then save again.</strong></p>
    <ul>
        @foreach ($errors->keys() as $key)
            @php
                [$target, $label] = $fieldFor($key);
            @endphp
            <li>@if ($target)<a href="#{{ $target }}">{{ $label }}</a>: @endif{{ $errors->first($key) }}</li>
        @endforeach
    </ul>
</div>
@endif

<div data-job-page="{{ $title }}" data-job-note="What it costs and what is included" data-then="{{ $then }}" @if ($plan) data-job-edit @endif>
<x-pages :of="['name' => 'Name', 'prices' => 'Prices', 'features' => 'What is included', 'sale' => 'On sale']" />
<form class="plan-form" method="POST" action="{{ $plan ? route('platform.plans.update', $plan->id) : route('platform.plans.store') }}" data-dirty-guard novalidate>
    @csrf @if ($plan) @method('PUT') @endif
    <div class="settings">
        <section data-page="name" class="settings__row" aria-labelledby="plan-h" data-step="Name">
            <div class="settings__label"><h2 id="plan-h">Name</h2><p>What buyers read on the plans page.</p></div>
            <div class="settings__panel">
                @unless ($plan)
                <fieldset class="field" @error('category') aria-describedby="category-err" @enderror>
                    <legend class="label">Who is it for?</legend>
                    <div class="choice-grid choice-grid--2">
                        @foreach (['all' => 'Sites, stores, chatbots and bookings', 'ecommerce' => 'People who sell products', 'dynamic_website' => 'People who need a website', 'chatbot' => 'People who only want a chatbot', 'booking' => 'People who only want bookings'] as $kind => $text)
                        <label class="choice"><input type="radio" id="category-{{ $kind }}" name="category" value="{{ $kind }}" @checked($category === $kind)><span class="choice__title">{{ \App\Services\Billing\WalletBilling::KINDS[$kind] }}</span><span class="choice__text">{{ $text }}</span></label>
                        @endforeach
                    </div>
                    @error('category')<p class="error" id="category-err">{{ $message }}</p>@enderror
                </fieldset>
                @endunless
                <div class="field-row">
                    <div class="field">
                        <label class="label" for="name">Name</label>
                        <input class="input" id="name" name="name" maxlength="120" required data-miss="Write the name buyers will see" value="{{ old('name', $plan->name ?? '') }}" placeholder="Growth" @error('name') aria-invalid="true" aria-describedby="name-err" @enderror>
                        @error('name')<p class="error" id="name-err">{{ $message }}</p>@enderror
                    </div>
                    @unless ($plan)
                    <div class="field">
                        <label class="label" for="code">Code</label>
                        <input class="input" id="code" name="code" maxlength="80" required data-miss="Write a code, for example store-growth" pattern="[a-z0-9][a-z0-9\-]*" data-wrong="Lowercase letters, numbers and hyphens, for example store-growth" autocomplete="off" autocapitalize="off" spellcheck="false" value="{{ old('code') }}" placeholder="store-growth" aria-describedby="{{ $errors->has('code') ? 'code-err ' : '' }}code-hint" @error('code') aria-invalid="true" @enderror>
                        @error('code')<p class="error" id="code-err">{{ $message }}</p>@enderror
                        <p class="hint" id="code-hint">Only you see it. It can’t be changed later.</p>
                    </div>
                    @endunless
                </div>
                <div class="field">
                    <label class="label" for="summary">Line under the name <span class="hint">if you like</span></label>
                    <input class="input" id="summary" name="summary" maxlength="200" value="{{ old('summary', $plan->summary ?? '') }}" placeholder="For a shop that also sells on marketplaces." @error('summary') aria-invalid="true" aria-describedby="summary-err" @enderror>
                    @error('summary')<p class="error" id="summary-err">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section data-page="prices" class="settings__row" aria-labelledby="prices-h" data-step="Prices">
            <div class="settings__label"><h2 id="prices-h">Prices</h2><p>Rupees and dollars are never converted. 0 means free.</p></div>
            <div class="settings__panel">
                @foreach ($prices as $currency => [$legend, $sign])
                <fieldset class="price-set"><legend>{{ $legend }}</legend>
                    <div class="price-pair">
                        @foreach (['monthly' => 'For a month', 'annual' => 'For a year'] as $interval => $word)
                            @php
                                $fid = 'p-'.strtolower($currency).'-'.$interval;
                                $err = $errors->first("amounts.$currency.$interval") ?: $errors->first("prices.$currency.$interval");
                            @endphp
                            <div class="field">
                                <label class="label" for="{{ $fid }}">{{ $word }}</label>
                                <div class="input-affix money"><span class="affix" aria-hidden="true">{{ $sign }}</span><input class="input" id="{{ $fid }}" name="amounts[{{ $currency }}][{{ $interval }}]" type="text" inputmode="decimal" autocomplete="off" required data-miss="Write the price, or 0 for free" pattern="(?:0|[1-9][0-9]{0,6}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write an amount like {{ $currency === 'INR' ? '499 or 499.50' : '9 or 9.50' }}" value="{{ old("amounts.$currency.$interval", $plan ? Rupees::forInput($plan->priceFor($currency, $interval)) : '') }}" data-warn-under="0.01" data-warn="0 means free" @if ($err) aria-invalid="true" aria-describedby="{{ $fid }}-err" @endif></div>
                                @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                            </div>
                        @endforeach
                    </div>
                </fieldset>
                @endforeach
            </div>
        </section>

        <section data-page="features" class="settings__row" aria-labelledby="features-h" data-step="What is included">
            <div class="settings__label"><h2 id="features-h">What is included</h2><p>Tick what this plan has. An empty limit means no limit.</p></div>
            <div class="settings__panel">
                <table class="feature-table">
                    <caption class="sr-only">What the plan has, and how much of it</caption>
                    <thead><tr><th scope="col">Feature</th><th scope="col">How much</th></tr></thead>
                    <tbody>
                    @foreach ($checked as $group => $keys)
                        <tr class="group-row"><th colspan="2" scope="rowgroup">{{ $group }}</th></tr>
                        @foreach ($keys as $key)
                            @php
                                $i = FeatureCatalog::index($key);
                                $unit = FeatureCatalog::unit($key);
                                $saved = $had?->get($key)?->limit_quantity;
                                $limit = old("features.$i.limit", $unit === FeatureCatalog::UNIT_BYTES ? FeatureCatalog::bytesForInput($saved) : (string) ($saved ?? ''));
                                if ($unit === FeatureCatalog::UNIT_BYTES && is_numeric($limit)) {
                                    $limit = FeatureCatalog::bytesForInput((int) $limit);
                                }
                                // A plan from before this feature did not limit it, and keeps it so until someone says otherwise.
                                $was = $had?->get($key)?->enabled ?? ($had !== null && in_array($key, FeatureCatalog::LATER, true));
                                $on = old("features.$i.enabled", $was ? '1' : '0') === '1';
                                $err = $errors->first("features.$i.limit");
                            @endphp
                            <tr @class(['has-error' => $err])>
                                <td><input type="hidden" name="features[{{ $i }}][key]" value="{{ $key }}"><input type="hidden" name="features[{{ $i }}][enabled]" value="0"><label class="check" for="f{{ $i }}"><input type="checkbox" id="f{{ $i }}" name="features[{{ $i }}][enabled]" value="1" @checked($on)><span>{{ FeatureCatalog::label($key) }}</span></label></td>
                                <td class="limit-cell">
                                    @if ($unit)
                                        <label class="sr-only" for="f{{ $i }}-limit">{{ FeatureCatalog::label($key) }}: how much</label>
                                        <input class="input num-input" id="f{{ $i }}-limit" name="features[{{ $i }}][limit]" value="{{ $limit }}" autocomplete="off" aria-describedby="{{ $err ? 'f'.$i.'-err ' : '' }}f{{ $i }}-hint" @if ($err) aria-invalid="true" @endif
                                            @if ($unit === FeatureCatalog::UNIT_BYTES) type="text" pattern="\s*(?:\d{1,6}(?:\.\d{1,3})?\s*(?:[KkMmGgTt][Bb])|\d+)\s*" data-wrong="Write a size like 500 MB or 2 GB" @else type="number" min="0" step="1" inputmode="numeric" @endif
                                            @if ($key === 'ai.monthly_credits') placeholder="How many" max="9999999" data-need-if="features[{{ $i }}][enabled]=1" data-miss="Write how many credits a month" @else placeholder="No limit" @endif>
                                        @if ($err)<p class="error" id="f{{ $i }}-err">{{ $err }}</p>@endif
                                        <p class="hint" id="f{{ $i }}-hint">{{ $unitHint[$unit] ?? '' }}</p>
                                    @else
                                        <span class="no-limit">On or off</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                </table>
                <details class="pl-unread"><summary>{{ count($unread) }} features the tool does not check yet</summary>
                    <p class="hint">Buyers don’t see these, and switching them on or off changes nothing today. Limits you set before stay saved.</p>
                    <ul role="list">
                    @foreach ($unread as $key)
                        @php
                            $i = FeatureCatalog::index($key);
                            $on = old("features.$i.enabled", $had?->get($key)?->enabled || ($plan === null && in_array($key, ['site.ecommerce', 'site.dynamic_website', 'builder.visual_editor'], true)) ? '1' : '0') === '1';
                        @endphp
                        <li><input type="hidden" name="features[{{ $i }}][key]" value="{{ $key }}"><input type="hidden" name="features[{{ $i }}][enabled]" value="0">@if (FeatureCatalog::unit($key))<input type="hidden" name="features[{{ $i }}][limit]" value="{{ old("features.$i.limit", (string) ($had?->get($key)?->limit_quantity ?? '')) }}">@endif<label class="check" for="f{{ $i }}"><input type="checkbox" id="f{{ $i }}" name="features[{{ $i }}][enabled]" value="1" @checked($on)><span>{{ FeatureCatalog::label($key) }}</span></label></li>
                    @endforeach
                    </ul>
                </details>
            </div>
        </section>

        <section data-page="sale" class="settings__row" aria-labelledby="avail-h" data-step="On sale">
            <div class="settings__label"><h2 id="avail-h">On sale</h2><p>You can switch it on and off in the list at any time.</p></div>
            <div class="settings__panel">
                <input type="hidden" name="active" value="0"><input type="hidden" name="highlighted" value="0">
                <label class="check" for="active"><input type="checkbox" id="active" name="active" value="1" @checked(old('active', $plan?->active ? '1' : '0') === '1')><span><strong>People can buy it</strong></span></label>
                <label class="check" for="highlighted" style="margin-top:12px"><input type="checkbox" id="highlighted" name="highlighted" value="1" @checked(old('highlighted', $plan?->highlighted ? '1' : '0') === '1')><span><strong>Recommend it</strong></span></label>
                <p class="hint" style="margin:4px 0 0 28px">It gets a badge and is chosen when the plans page opens. Only one plan for each kind of site.</p>
            </div>
        </section>
    </div>

    <div class="savebar">
        <span class="state" data-save-state>{{ $errors->any() ? 'Not saved. Fix the fields above.' : ($plan ? 'No changes yet' : 'Not saved yet') }}</span>
        <div class="form-actions" style="margin:0"><a class="btn btn--ghost" href="{{ route('platform.plans.index') }}">Cancel</a><button class="btn" type="submit">{{ $plan ? 'Save' : 'Make the plan' }}</button></div>
    </div>
</form>
</div>
@endsection
