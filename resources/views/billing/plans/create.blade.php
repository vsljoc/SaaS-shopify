@extends('layouts.admin', ['console' => true, 'nav' => 'plans'])
@use('App\Billing\FeatureCatalog')
@use('App\Support\Money')
@section('title', 'New plan version')

@php
    $prices = [
        'INR' => ['legend' => 'Indian rupees (INR), in paise', 'unit' => 'paise', 'example' => ['monthly' => [49900, '₹499'], 'annual' => [499000, '₹4,990']]],
        'USD' => ['legend' => 'US dollars (USD), in cents', 'unit' => 'cents', 'example' => ['monthly' => [900, '$9'], 'annual' => [9000, '$90']]],
    ];
    $intervalWord = ['monthly' => 'a month', 'annual' => 'a year'];
    $unitHint = [
        'assistants' => 'Number of active AI assistants in the workspace.',
        'sources' => 'Number of documents, pages and texts the assistants can learn from.',
        'deployments' => 'Number of websites a chatbot can be shown on.',
        'credits' => 'AI credits added to the workspace each month.',
        'event_types' => 'Number of active meeting types people can book.',
        FeatureCatalog::UNIT_PRODUCTS => 'Number of products the site can publish.',
        FeatureCatalog::UNIT_SEATS => 'Number of staff accounts on the site.',
        FeatureCatalog::UNIT_DOMAINS => 'Custom domains the site can connect.',
        FeatureCatalog::UNIT_BACKUPS => 'How many backups. The catalogue does not define the period yet.',
    ];

    // Error summary: each message with a link to its field.
    $fieldFor = function (string $key): array {
        if (preg_match('/^prices\.(INR|USD)\.(monthly|annual)$/', $key, $m)) {
            return ['p-'.strtolower($m[1]).'-'.$m[2], $m[1].' '.$m[2].' price'];
        }
        if (preg_match('/^features\.(\d+)\.limit$/', $key, $m)) {
            return ['f'.$m[1].'-limit', FeatureCatalog::label(FeatureCatalog::KEYS[(int) $m[1]] ?? '').' limit'];
        }

        return match ($key) {
            'code' => ['code', 'Code'], 'name' => ['name', 'Name'], 'version' => ['version', 'Version'],
            'category' => ['category-ecommerce', 'Category'], 'active' => ['active', 'Availability'],
            default => [null, null],
        };
    };
    $category = old('category', 'ecommerce');
@endphp

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('platform.plans.index') }}">Plans</a><span aria-hidden="true">/</span><span aria-current="page">New plan version</span></nav>
        <div>
            <h1>New plan version</h1>
            <p>Prices are whole numbers in minor units: paise for INR, cents for USD. Sites on older versions keep them.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="errors-summary" role="alert" tabindex="-1" id="errors" style="margin-bottom:24px">
            <p><strong>Fix {{ count($errors->keys()) === 1 ? 'this field' : count($errors->keys()).' fields' }} before creating this version.</strong></p>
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

    <form class="plan-form" method="POST" action="{{ route('platform.plans.store') }}" data-dirty-guard novalidate>
        @csrf
        <div class="settings">
            <section class="settings__row" aria-labelledby="plan-h">
                <div class="settings__label">
                    <h2 id="plan-h">Plan</h2>
                    <p>Code, category and version together must be new. To change prices for an existing plan, use its code with the next version number.</p>
                </div>
                <div class="settings__panel">
                    <div class="field-row">
                        <div class="field">
                            <label class="label" for="code">Code</label>
                            <input class="input" id="code" name="code" maxlength="80" required autocomplete="off" spellcheck="false" value="{{ old('code') }}" placeholder="store-starter" aria-describedby="{{ $errors->has('code') ? 'code-err ' : '' }}code-hint" @error('code') aria-invalid="true" @enderror>
                            @error('code')<p class="error" id="code-err">{{ $message }}</p>@enderror
                            <p class="hint" id="code-hint">Lowercase letters, numbers and hyphens; starts with a letter or number. Up to 80 characters.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="name">Name</label>
                            <input class="input" id="name" name="name" maxlength="120" required value="{{ old('name') }}" placeholder="Store Starter" aria-describedby="{{ $errors->has('name') ? 'name-err ' : '' }}name-hint" @error('name') aria-invalid="true" @enderror>
                            @error('name')<p class="error" id="name-err">{{ $message }}</p>@enderror
                            <p class="hint" id="name-hint">Shown to site owners. Up to 120 characters.</p>
                        </div>
                    </div>
                    <fieldset class="field" style="margin-top:18px" @error('category') aria-describedby="category-err" @enderror>
                        <legend class="label">Category</legend>
                        <div class="choice-grid choice-grid--2">
                            <label class="choice"><input type="radio" id="category-ecommerce" name="category" value="ecommerce" @checked($category === 'ecommerce')><span class="choice__title">Online store</span><span class="choice__text">For ecommerce sites</span></label>
                            <label class="choice"><input type="radio" id="category-dynamic" name="category" value="dynamic_website" @checked($category === 'dynamic_website')><span class="choice__title">Business website</span><span class="choice__text">For dynamic_website sites</span></label>
                        </div>
                        @error('category')<p class="error" id="category-err">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="field" style="margin-top:18px;max-width:200px">
                        <label class="label" for="version">Version</label>
                        <input class="input num-input" id="version" name="version" type="number" min="1" step="1" inputmode="numeric" required value="{{ old('version', 1) }}" aria-describedby="{{ $errors->has('version') ? 'version-err ' : '' }}version-hint" @error('version') aria-invalid="true" @enderror>
                    </div>
                    @error('version')<p class="error" id="version-err" style="margin-top:8px">{{ $message }}</p>@enderror
                    <p class="hint" id="version-hint" style="margin-top:8px">
                        A whole number from 1.
                        @if ($latest->isNotEmpty())
                            Latest: {{ $latest->map(fn ($p) => $p->code.' '.$p->version)->implode(', ') }}.
                        @endif
                    </p>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="prices-h">
                <div class="settings__label">
                    <h2 id="prices-h">Prices</h2>
                    <p>Four separate prices. Rupees and dollars are never converted or added together.</p>
                </div>
                <div class="settings__panel">
                    @foreach ($prices as $currency => $set)
                        <fieldset class="price-set">
                            <legend>{{ $set['legend'] }}</legend>
                            <div class="price-pair">
                                @foreach (['monthly', 'annual'] as $interval)
                                    @php
                                        $fid = 'p-'.strtolower($currency).'-'.$interval;
                                        $value = old("prices.$currency.$interval");
                                        $err = $errors->first("prices.$currency.$interval");
                                        $valid = is_string($value) && ctype_digit($value);
                                        [$exMinor, $exMajor] = $set['example'][$interval];
                                    @endphp
                                    <div class="field">
                                        <label class="label" for="{{ $fid }}">{{ ucfirst($interval) }} price</label>
                                        <div class="input-affix"><input class="input num-input" id="{{ $fid }}" name="prices[{{ $currency }}][{{ $interval }}]" type="number" min="0" step="1" inputmode="numeric" required value="{{ $value }}" data-minor="{{ $currency }}" aria-describedby="{{ $err ? $fid.'-err ' : '' }}{{ $fid }}-hint" @if ($err) aria-invalid="true" @endif><span class="affix">{{ $set['unit'] }}</span></div>
                                        @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                                        <p class="hint" id="{{ $fid }}-hint"><span class="readout" data-readout-for="{{ $fid }}" @if (! $valid) hidden @endif>Reads as <b>{{ $valid ? Money::format((int) $value, $currency) : '' }}</b> <span>{{ $intervalWord[$interval] }}</span>. </span>In {{ $set['unit'] }}: {{ $exMinor }} = {{ $exMajor }}.</p>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </section>

            <section class="settings__row" aria-labelledby="features-h">
                <div class="settings__label">
                    <h2 id="features-h">Features</h2>
                    <p>Every version carries all {{ count(FeatureCatalog::KEYS) }} catalogue features. Tick the ones this plan grants. An empty limit means unlimited; a feature that is off ignores its limit.</p>
                </div>
                <div class="settings__panel">
                    <table class="feature-table">
                        <caption class="sr-only">Feature grants and limits</caption>
                        <thead><tr><th scope="col">Feature</th><th scope="col">Limit</th></tr></thead>
                        <tbody>
                            @foreach ($groups as $group => $keys)
                                <tr class="group-row"><th colspan="2" scope="rowgroup">{{ $group }}</th></tr>
                                @foreach ($keys as $key)
                                    @php
                                        $i = FeatureCatalog::index($key);
                                        $unit = FeatureCatalog::unit($key);
                                        $limit = old("features.$i.limit");
                                        $err = $errors->first("features.$i.limit");
                                        $validBytes = $unit === FeatureCatalog::UNIT_BYTES && is_string($limit) && ctype_digit($limit);
                                    @endphp
                                    <tr @class(['has-error' => $err])>
                                        <td><input type="hidden" name="features[{{ $i }}][key]" value="{{ $key }}"><input type="hidden" name="features[{{ $i }}][enabled]" value="0"><label class="check" for="f{{ $i }}"><input type="checkbox" id="f{{ $i }}" name="features[{{ $i }}][enabled]" value="1" @checked(old("features.$i.enabled") === '1')><span>{{ FeatureCatalog::label($key) }}<small>{{ $key }}</small></span></label></td>
                                        <td class="limit-cell">
                                            @if ($unit)
                                                <label class="sr-only" for="f{{ $i }}-limit">{{ FeatureCatalog::label($key) }} limit</label>
                                                <div class="input-affix"><input class="input num-input" id="f{{ $i }}-limit" name="features[{{ $i }}][limit]" type="number" min="0" step="1" inputmode="numeric" placeholder="Unlimited" value="{{ $limit }}" @if ($unit === FeatureCatalog::UNIT_BYTES) data-bytes @endif aria-describedby="{{ $err ? 'f'.$i.'-err ' : '' }}f{{ $i }}-hint" @if ($err) aria-invalid="true" @endif><span class="affix">{{ $unit }}</span></div>
                                                @if ($err)<p class="error" id="f{{ $i }}-err">{{ $err }}</p>@endif
                                                <p class="hint" id="f{{ $i }}-hint">
                                                    @if ($unit === FeatureCatalog::UNIT_BYTES)
                                                        In bytes: 1073741824 = 1 GB.<span class="readout" data-readout-for="f{{ $i }}-limit" @if (! $validBytes) hidden @endif> Reads as <b>{{ $validBytes ? FeatureCatalog::bytes((int) $limit) : '' }}</b>.</span>
                                                    @else
                                                        {{ $unitHint[$unit] ?? '' }}
                                                    @endif
                                                </p>
                                            @else
                                                <span class="no-limit">On or off only</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="avail-h">
                <div class="settings__label">
                    <h2 id="avail-h">Availability</h2>
                    <p>Only active versions are meant for new sites.</p>
                </div>
                <div class="settings__panel">
                    <input type="hidden" name="active" value="0">
                    <label class="check" for="active"><input type="checkbox" id="active" name="active" value="1" aria-describedby="active-hint" @checked(old('active') === '1')><span><strong>Make this version active</strong></span></label>
                    <p class="hint" id="active-hint" style="margin:6px 0 0 28px">Versions can't be edited or switched on after they are created, so check the prices first.</p>
                </div>
            </section>
        </div>

        <div class="savebar">
            <span class="state" data-save-state>{{ $errors->any() ? 'Not created. Fix the fields above.' : 'Not created yet' }}</span>
            <div class="form-actions" style="margin:0">
                <a class="btn btn--ghost" href="{{ route('platform.plans.index') }}">Cancel</a>
                <button class="btn" type="submit">Create plan version</button>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
/* Live "Reads as" readouts for minor-unit prices and byte limits. */
(function () {
  var symbols = { INR: '₹', USD: '$' };
  function money(minor, currency) {
    var whole = Math.floor(minor / 100), cents = minor % 100;
    return symbols[currency] + whole.toLocaleString(currency === 'INR' ? 'en-IN' : 'en-US') + (cents ? '.' + String(cents).padStart(2, '0') : '');
  }
  function bytes(n) {
    var units = [['TB', Math.pow(1024, 4)], ['GB', Math.pow(1024, 3)], ['MB', Math.pow(1024, 2)], ['KB', 1024]];
    for (var i = 0; i < units.length; i++) {
      if (n >= units[i][1]) { var v = n / units[i][1]; return (v % 1 === 0 ? v : v.toFixed(1)) + ' ' + units[i][0]; }
    }
    return n + ' bytes';
  }
  document.querySelectorAll('[data-minor], [data-bytes]').forEach(function (input) {
    var out = document.querySelector('[data-readout-for="' + input.id + '"]');
    if (!out) return;
    var sync = function () {
      var v = input.value.trim();
      if (!/^\d+$/.test(v)) { out.hidden = true; return; }
      out.querySelector('b').textContent = input.dataset.minor ? money(Number(v), input.dataset.minor) : bytes(Number(v));
      out.hidden = false;
    };
    input.addEventListener('input', sync);
  });
})();
</script>
@endpush
