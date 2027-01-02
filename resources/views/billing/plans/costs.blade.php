{{-- What things cost the platform, and the free trial. Data: App\Http\Controllers\PlatformCostsController::edit(). --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'plans'])
@use('App\Billing\FeatureCatalog')
@use('App\Support\Money')
@use('App\Support\Rupees')
@section('title', 'Costs & free trial')
@section('content')
<div class="page-head"><div><h1>Costs &amp; free trial</h1><p>A plan or add-on that would lose money when a buyer uses all of it cannot go on sale. These numbers decide that.</p></div>
    <div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('platform.plans.index') }}">Plans &amp; add-ons</a></div></div>
@include('billing.plans.losses')
<div class="settings">
    <section class="settings__row" aria-labelledby="costs-h">
        <div class="settings__label"><h2 id="costs-h">What it costs you</h2><p>For a month, in rupees. We filled in careful guesses; replace them with your own bills.</p><p>AI models: write at least <strong>{{ number_format($perDollar) }} credits</strong> for each dollar the provider takes for a million tokens. Then a credit never costs you more than you write here.</p></div>
        <div class="settings__panel"><form method="POST" action="{{ route('platform.plans.costs.update') }}" data-dirty-guard>@csrf @method('PUT')
            @if ($errors->costs->any())<div class="alert alert--bad" role="alert" style="margin-bottom:16px">{{ $errors->costs->first() }}</div>@endif
            @foreach ($fields as $name => [$label, $hint])
                <div class="field"><label class="label" for="c-{{ $name }}">{{ $label }} ({{ in_array($name, $percent, true) ? '%' : '₹' }})</label>
                    <input class="input" style="max-width:160px" id="c-{{ $name }}" name="{{ $name }}" inputmode="decimal" required value="{{ old($name, Rupees::forInput($costs[$name])) }}" @if ($hint) aria-describedby="c-{{ $name }}-h" @endif>@if ($hint)<p class="hint" id="c-{{ $name }}-h">{{ $hint }}</p>@endif</div>
            @endforeach
            <div class="form-actions"><button class="btn" type="submit">Save costs</button></div>
        </form></div>
    </section>
    <section class="settings__row" id="trial" aria-labelledby="trial-h">
        <div class="settings__label"><h2 id="trial-h">Free trial</h2><p>Once for a person, without a card. It ends by itself. One that uses everything costs you about <strong>{{ Money::format($trialCost) }}</strong>.</p><p>The reminders before and after the end are under <a class="link" href="{{ route('platform.mail') }}#trial_ending">Mail</a>.</p></div>
        <div class="settings__panel"><form method="POST" action="{{ route('platform.plans.trial.update') }}" data-dirty-guard>@csrf @method('PUT')
            @if ($errors->trial->any())<div class="alert alert--bad" role="alert" style="margin-bottom:16px">{{ $errors->trial->first() }}</div>@endif
            <input type="hidden" name="on" value="0"><div class="field"><label class="check" for="t-on"><input type="checkbox" id="t-on" name="on" value="1" @checked((string) old('on', $trial['on'] ? '1' : '0') === '1')><span><strong>People can try a plan</strong></span></label></div>
            <div class="field"><label class="label" for="t-days">Days</label><input class="input" style="max-width:120px" id="t-days" name="days" type="number" min="1" max="90" required value="{{ old('days', $trial['days']) }}"></div>
            <h3>At most during a trial</h3><p class="hint" style="margin-bottom:12px">Also when the plan has more.</p>
            @foreach ($trial['caps'] as $key => $cap)
                @php($bytes = FeatureCatalog::unit($key) === FeatureCatalog::UNIT_BYTES)
                <div class="field"><label class="label" for="t-{{ $loop->index }}">{{ FeatureCatalog::label($key) }}</label><input class="input" style="max-width:160px" id="t-{{ $loop->index }}" name="caps[{{ $key }}]" required value="{{ is_array(old('caps')) ? ($bytes && is_numeric(old('caps')[$key] ?? null) ? FeatureCatalog::bytes((int) old('caps')[$key]) : (old('caps')[$key] ?? '')) : ($bytes ? FeatureCatalog::bytes($cap) : $cap) }}"></div>
            @endforeach
            <div class="form-actions"><button class="btn" type="submit">Save the trial</button></div>
        </form></div>
    </section>
</div>
@endsection
