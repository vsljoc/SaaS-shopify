{{-- Platform console: one customer, their sites and what they did last. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'people'])
@section('title', $person->name)
@section('content')
<div class="page-head"><div><p><a class="link" href="{{ route('platform.people') }}">Customers and sites</a></p><h1>{{ $person->name }}</h1><p>{{ $person->email }}@if (! $person->hasVerifiedEmail()), not confirmed yet @endif</p></div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
<x-pages :of="['about' => 'About', 'sites' => 'Sites', 'did' => 'Did last', 'lock' => 'Lock the account']" />
<div class="settings">
<section data-page="about" class="settings__row" aria-labelledby="p-about"><div class="settings__label"><h2 id="p-about">About</h2></div>
<div class="settings__panel"><dl class="dl"><dt>Signed up</dt><dd>{{ $person->created_at?->local()->format('j M Y') ?? '—' }}</dd><dt>Last signed in</dt><dd>{{ $facts['seen'] ? \Illuminate\Support\Carbon::parse($facts['seen'])->local()->format('j M Y, H:i') : '—' }}</dd><dt>Wallet</dt><dd>{{ \App\Services\Billing\WalletBilling::money($facts['wallet']) }}</dd><dt>Two-step sign-in</dt><dd>{{ $person->two_step_on_at ? 'On' : 'Off' }}</dd><dt>Where</dt><dd>{{ implode(', ', array_filter([$person->city, $person->state, $person->country])) ?: '—' }}</dd></dl></div></section>
<section data-page="sites" class="settings__row" aria-labelledby="p-sites"><div class="settings__label"><h2 id="p-sites">Sites</h2><p>An offline site shows visitors that it is not available. Nothing in it is deleted.</p></div>
<div class="settings__panel">@if ($sites->isEmpty())<p>No sites.</p>@else<ul class="cal-list" data-short="Find in this list">@foreach ($sites as $site)
<li class="cal-row"><div class="cal-row__what"><strong>{{ $site->store_name }}</strong><span class="hint">{{ $site->platform_host }}, {{ $plans[$site->workspace_id] ?? 'no plan' }}@if ($site->status === 'closed'), gone on {{ $life->goneOn($site)->local()->format('j M Y') }}@endif</span>@if ($site->suspended_reason)<span class="hint">{{ $site->suspended_reason }}</span>@endif</div>
@include('platform.people.state')<div class="cal-row__do">@include('platform.people.site-action')</div></li>
@endforeach</ul>@endif</div></section>
<section data-page="did" class="settings__row" aria-labelledby="p-did"><div class="settings__label"><h2 id="p-did">Did last</h2></div>
<div class="settings__panel">@if ($did->isEmpty())<p>Nothing in the last year.</p>@else<ul class="cal-list" data-short="Find in this list">@foreach ($did as $line)<li class="cal-row"><div class="cal-row__what">{{ $line->summary }}<span class="hint">{{ \Illuminate\Support\Carbon::parse($line->at)->local()->format('j M Y, H:i') }}@if ($line->site), {{ $line->site }}@endif</span></div></li>@endforeach</ul>@endif</div></section>
<section data-page="lock" class="settings__row" aria-labelledby="p-lock"><div class="settings__label"><h2 id="p-lock">{{ $person->suspended_at ? 'Locked' : 'Lock the account' }}</h2><p>{{ $person->suspended_at ? 'Since '.$person->suspended_at->local()->format('j M Y').'.' : 'They are signed out everywhere and can’t sign in. Connected apps stop too.' }}</p></div>
@if ($person->suspended_at)
<form class="settings__panel" method="POST" action="{{ route('platform.people.resume', $person->id) }}">@csrf<p>{{ $person->suspended_reason }}</p><div class="form-actions form-actions--end"><button class="btn">Unlock</button></div></form>
@else
<form class="settings__panel" method="POST" action="{{ route('platform.people.suspend', $person->id) }}" data-confirm="{{ $person->name }} is signed out everywhere now and gets an email with the reason." data-confirm-title="Lock this account?" data-confirm-ok-label="Lock" data-confirm-danger>@csrf
<div class="field"><label class="label" for="reason">Why</label><textarea class="input" id="reason" name="reason" maxlength="300" rows="2" required>{{ old('reason') }}</textarea><p class="hint">They read this.</p></div>
<label class="check"><input type="checkbox" name="sites" value="1"><span>Take their sites offline too</span></label>
<div class="form-actions form-actions--end"><button class="btn btn--danger">Lock the account</button></div></form>
@endif
</section></div>
@endsection
