@extends('layouts.admin', ['console' => true, 'nav' => 'plans'])
@use('App\Billing\FeatureCatalog')
@section('title', 'New plan version')

@php
    $prices = [
        'INR' => ['legend' => 'In India, in rupees', 'sign' => '₹'],
        'USD' => ['legend' => 'Everywhere else, in US dollars', 'sign' => '$'],
    ];
    $had = $from?->features->keyBy('feature_key');
    $next = $latest->mapWithKeys(fn ($p) => [$p->category.'/'.$p->code => $p->version + 1]);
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
        if (preg_match('/^(?:prices|amounts)\.(INR|USD)\.(monthly|annual)$/', $key, $m)) {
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
    $category = old('category', $from->category ?? 'ecommerce');
@endphp

@section('content')
    <div class="page-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('platform.plans.index') }}">Plans</a><span aria-hidden="true">/</span><span aria-current="page">New plan version</span></nav>
        <div>
            <h1>New plan version</h1>
            <p>{{ $from ? 'It starts as a copy of '.$from->name.' version '.$from->version.'. Sites on older versions keep them.' : 'Sites on older versions keep them.' }}</p>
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

    <div data-job-page="{{ $from ? 'New version of '.$from->name : 'New plan' }}" data-job-note="{{ $from ? 'Version '.$from->version.' stays as it is for the sites that have it' : 'What it costs and what is included' }}" data-final data-then="The version is saved with these prices, and they can’t be changed in it|A wrong price means one more version">
    <form class="plan-form" method="POST" action="{{ route('platform.plans.store') }}" data-dirty-guard novalidate>
        @csrf
        <div class="settings">
            <section class="settings__row" aria-labelledby="plan-h" data-step="Name and version">
                <div class="settings__label">
                    <h2 id="plan-h">Plan</h2>
                    <p>A plan keeps its code. To change a price, make its next version: sites that have the old one keep it.</p>
                </div>
                <div class="settings__panel">
                    <div class="field-row">
                        <div class="field">
                            <label class="label" for="code">Code</label>
                            <input class="input" id="code" name="code" maxlength="80" required data-miss="Write a code, for example store-starter" pattern="[a-z0-9][a-z0-9\-]*" data-wrong="Lowercase letters, numbers and hyphens, for example store-starter" autocomplete="off" autocapitalize="off" spellcheck="false" value="{{ old('code', $from->code ?? '') }}" data-next="{{ $next->toJson() }}" placeholder="store-starter" aria-describedby="{{ $errors->has('code') ? 'code-err ' : '' }}code-hint" @error('code') aria-invalid="true" @enderror>
                            @error('code')<p class="error" id="code-err">{{ $message }}</p>@enderror
                            <p class="hint" id="code-hint">Lowercase letters, numbers and hyphens; starts with a letter or number. Up to 80 characters.</p>
                        </div>
                        <div class="field">
                            <label class="label" for="name">Name</label>
                            <input class="input" id="name" name="name" maxlength="120" required data-miss="Write the name site owners will see" value="{{ old('name', $from->name ?? '') }}" placeholder="Store Starter" aria-describedby="{{ $errors->has('name') ? 'name-err ' : '' }}name-hint" @error('name') aria-invalid="true" @enderror>
                            @error('name')<p class="error" id="name-err">{{ $message }}</p>@enderror
                            <p class="hint" id="name-hint">Shown to site owners. Up to 120 characters.</p>
                        </div>
                    </div>
                    <fieldset class="field" style="margin-top:18px" @error('category') aria-describedby="category-err" @enderror>
                        <legend class="label">Category</legend>
                        <div class="choice-grid choice-grid--2">
                            <label class="choice"><input type="radio" id="category-ecommerce" name="category" value="ecommerce" @checked($category === 'ecommerce')><span class="choice__title">Online store</span><span class="choice__text">For sites that sell products</span></label>
                            <label class="choice"><input type="radio" id="category-dynamic" name="category" value="dynamic_website" @checked($category === 'dynamic_website')><span class="choice__title">Business website</span><span class="choice__text">For sites without a shop</span></label>
                        </div>
                        @error('category')<p class="error" id="category-err">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="field" style="margin-top:18px;max-width:200px">
                        <label class="label" for="version">Version</label>
                        <input class="input num-input" id="version" name="version" type="number" min="1" step="1" inputmode="numeric" required data-miss="Write the version number" value="{{ old('version', $from ? $from->version + 1 : 1) }}" aria-describedby="{{ $errors->has('version') ? 'version-err ' : '' }}version-hint" @error('version') aria-invalid="true" @enderror>
                    </div>
                    @error('version')<p class="error" id="version-err" style="margin-top:8px">{{ $message }}</p>@enderror
                    <p class="hint" id="version-hint" style="margin-top:8px">
                        Filled in for you from the code.
                        @if ($latest->isNotEmpty())
                            Latest: {{ $latest->map(fn ($p) => $p->code.' '.$p->version)->implode(', ') }}.
                        @endif
                    </p>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="prices-h" data-step="Prices">
                <div class="settings__label">
                    <h2 id="prices-h">Prices</h2>
                    <p>Four separate prices. Rupees and dollars are never converted. 0 means free.</p>
                </div>
                <div class="settings__panel">
                    @foreach ($prices as $currency => $set)
                        <fieldset class="price-set">
                            <legend>{{ $set['legend'] }}</legend>
                            <div class="price-pair">
                                @foreach (['monthly', 'annual'] as $interval)
                                    @php
                                        $fid = 'p-'.strtolower($currency).'-'.$interval;
                                        $value = old("amounts.$currency.$interval", $from ? \App\Support\Rupees::forInput($from->priceFor($currency, $interval)) : '');
                                        $err = $errors->first("amounts.$currency.$interval") ?: $errors->first("prices.$currency.$interval");
                                    @endphp
                                    <div class="field">
                                        <label class="label" for="{{ $fid }}">{{ ucfirst($interval) }} price</label>
                                        <div class="input-affix money"><span class="affix" aria-hidden="true">{{ $set['sign'] }}</span><input class="input" id="{{ $fid }}" name="amounts[{{ $currency }}][{{ $interval }}]" type="text" inputmode="decimal" autocomplete="off" required data-miss="Write the price, or 0 for free" pattern="(?:0|[1-9][0-9]{0,6}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write an amount like {{ $currency === 'INR' ? '499 or 499.50' : '9 or 9.50' }}" value="{{ $value }}" data-warn-under="0.01" data-warn="0 means free" @if ($err) aria-invalid="true" aria-describedby="{{ $fid }}-err" @endif></div>
                                        @if ($err)<p class="error" id="{{ $fid }}-err">{{ $err }}</p>@endif
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </section>

            <section class="settings__row" aria-labelledby="features-h" data-step="What is included">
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
                                        $limit = old("features.$i.limit", (string) ($had?->get($key)?->limit_quantity ?? ''));
                                        $on = old("features.$i.enabled", $had?->get($key)?->enabled ? '1' : '0') === '1';
                                        $err = $errors->first("features.$i.limit");
                                        $validBytes = $unit === FeatureCatalog::UNIT_BYTES && is_string($limit) && ctype_digit($limit);
                                    @endphp
                                    <tr @class(['has-error' => $err])>
                                        <td><input type="hidden" name="features[{{ $i }}][key]" value="{{ $key }}"><input type="hidden" name="features[{{ $i }}][enabled]" value="0"><label class="check" for="f{{ $i }}"><input type="checkbox" id="f{{ $i }}" name="features[{{ $i }}][enabled]" value="1" @checked($on)><span>{{ FeatureCatalog::label($key) }}</span></label></td>
                                        <td class="limit-cell">
                                            @if ($unit)
                                                <label class="sr-only" for="f{{ $i }}-limit">{{ FeatureCatalog::label($key) }} limit</label>
                                                <div class="input-affix"><input class="input num-input" id="f{{ $i }}-limit" name="features[{{ $i }}][limit]" type="number" min="0" step="1" inputmode="numeric" placeholder="{{ $key === 'ai.monthly_credits' ? 'How many' : 'Unlimited' }}" value="{{ $limit }}" @if ($key === 'ai.monthly_credits') max="9999999" data-need-if="features[{{ $i }}][enabled]=1" data-miss="Write how many credits a month" @endif @if ($unit === FeatureCatalog::UNIT_BYTES) data-bytes data-warn-under="1048576" data-warn="That is less than 1 MB. 1 GB is 1073741824" @endif aria-describedby="{{ $err ? 'f'.$i.'-err ' : '' }}f{{ $i }}-hint" @if ($err) aria-invalid="true" @endif><span class="affix">{{ $unit }}</span></div>
                                                @if ($err)<p class="error" id="f{{ $i }}-err">{{ $err }}</p>@endif
                                                <p class="hint" id="f{{ $i }}-hint">
                                                    @if ($unit === FeatureCatalog::UNIT_BYTES)
                                                        In bytes. 1073741824 is 1 GB.<span class="readout" data-readout-for="f{{ $i }}-limit" @if (! $validBytes) hidden @endif> Reads as <b>{{ $validBytes ? FeatureCatalog::bytes((int) $limit) : '' }}</b>.</span>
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

            <section class="settings__row" aria-labelledby="avail-h" data-step="On or off">
                <div class="settings__label">
                    <h2 id="avail-h">Availability</h2>
                    <p>New sites can only get versions that are on.</p>
                </div>
                <div class="settings__panel">
                    <input type="hidden" name="active" value="0">
                    <label class="check" for="active"><input type="checkbox" id="active" name="active" value="1" aria-describedby="active-hint" @checked(old('active', $from?->active ? '1' : '0') === '1')><span><strong>New sites can get this version</strong></span></label>
                    <p class="hint" id="active-hint" style="margin:6px 0 0 28px">A version can’t be changed or switched on later. Leave this off only for a version you do not want to offer.</p>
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
    </div>
@endsection

@push('scripts')
<script>
/* Reads byte limits out loud, and fills in the next version number of a plan that exists. */
(function () {
  function bytes(n) {
    var units = [['TB', Math.pow(1024, 4)], ['GB', Math.pow(1024, 3)], ['MB', Math.pow(1024, 2)], ['KB', 1024]];
    for (var i = 0; i < units.length; i++) {
      if (n >= units[i][1]) { var v = n / units[i][1]; return (v % 1 === 0 ? v : v.toFixed(1)) + ' ' + units[i][0]; }
    }
    return n + ' bytes';
  }
  document.querySelectorAll('[data-bytes]').forEach(function (input) {
    var out = document.querySelector('[data-readout-for="' + input.id + '"]');
    if (!out) return;
    var sync = function () {
      var v = input.value.trim();
      if (!/^\d+$/.test(v)) { out.hidden = true; return; }
      out.querySelector('b').textContent = bytes(Number(v));
      out.hidden = false;
    };
    input.addEventListener('input', sync);
  });
  var code = document.getElementById('code'), version = document.getElementById('version'), next = JSON.parse(code.dataset.next || '{}'), own = false;
  version.addEventListener('input', function () { own = version.value !== ''; });
  var fill = function () {
    var kind = document.querySelector('input[name="category"]:checked');
    if (!own) version.value = (kind && next[kind.value + '/' + code.value.trim()]) || 1;
  };
  code.addEventListener('input', fill);
  document.querySelectorAll('input[name="category"]').forEach(function (r) { r.addEventListener('change', fill); });
})();
</script>
@endpush
