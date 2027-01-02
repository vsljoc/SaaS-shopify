{{-- Platform console → Parcels → one person: fee, limit, stop. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-parcels'])
@section('title', $person->name)
@use('App\Support\Money')
@use('App\Support\Rupees')
@section('content')
<div class="page-head"><div><p><a class="link" href="{{ route('platform.parcels.people') }}">People</a></p><h1>{{ $person->name }}</h1><p>{{ $person->email }}. Wallet: {{ Money::format($wallet) }}.</p></div><div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('platform.parcels.all', ['person' => $person->id]) }}">All their parcels</a></div></div>
@if ($errors->any())<div class="alert alert--bad" style="margin-bottom:20px" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif
<form method="POST" action="{{ route('platform.parcels.person.update', $person->id) }}">@csrf @method('PUT')<div class="settings">
<section class="settings__row" aria-labelledby="t-fee"><div class="settings__label"><h2 id="t-fee">Fee for each order</h2><p>Leave a field empty to use the standard fee. 0 means free.</p></div><div class="settings__panel"><div class="field-row">
@foreach (['prepaid' => 'Prepaid order', 'cod' => 'Cash on delivery order'] as $f => $label)<div class="field"><label class="label" for="{{ $f }}">{{ $label }} <span class="opt">(₹)</span></label><input class="input" id="{{ $f }}" name="{{ $f }}" inputmode="decimal" maxlength="14" value="{{ old($f, $saved?->{$f.'_minor'} === null ? '' : Rupees::forInput((int) $saved->{$f.'_minor'})) }}" placeholder="{{ Rupees::forInput($standard[$f]) }}"><p class="hint">Standard: {{ Money::format($standard[$f]) }}</p></div>@endforeach
</div></div></section>
<section class="settings__row" aria-labelledby="t-credit"><div class="settings__label"><h2 id="t-credit">Below zero</h2><p>A wallet never goes below zero. Only for a person you trust, parcel fees may go this far below.</p></div><div class="settings__panel"><div class="field"><label class="label" for="credit">At most this much <span class="opt">(₹)</span></label><input class="input" id="credit" name="credit" inputmode="decimal" maxlength="14" value="{{ old('credit', Rupees::forInput((int) ($saved->credit_minor ?? 0))) }}"><p class="hint">0 means never. You carry the loss if they don’t pay it back.</p></div></div></section>
<section class="settings__row" aria-labelledby="t-stop"><div class="settings__label"><h2 id="t-stop">Stop sending</h2><p>They can’t send new parcels. Those on their way are still followed.</p></div><div class="settings__panel"><label class="check"><input type="checkbox" name="blocked" value="1" @checked(old('_token') ? old('blocked') : ($saved->blocked ?? false))><span>{{ $person->name }} can’t send parcels</span></label>
<div class="field"><label class="label" for="note">Note <span class="opt">(optional)</span></label><textarea class="input" id="note" name="note" rows="2" maxlength="300">{{ old('note', $saved->note ?? '') }}</textarea><p class="hint">Only you and your team read it.</p></div></div></section></div>
<div class="savebar"><span class="state">Counts from the next parcel.</span><div class="form-actions" style="margin:0"><button class="btn">Save</button></div></div></form>
<div class="settings" style="margin-top:40px"><section class="settings__row" aria-labelledby="t-acc"><div class="settings__label"><h2 id="t-acc">Courier accounts</h2></div><div class="settings__panel">@if ($accounts->isEmpty())<p>None connected.</p>@else<ul class="cal-list">@foreach ($accounts as $a)
@php([$colour, $words] = $a->state())
<li class="cal-row"><div class="cal-row__what"><strong>{{ $a->name }}</strong><span class="hint">{{ $sites[$a->tenant_id]->store_name }}{{ $a->last_error ? '. '.$a->last_error : '' }}</span></div><span class="badge {{ $colour ? 'badge--'.$colour : '' }}">{{ $words }}</span></li>@endforeach</ul>@endif</div></section>
<section class="settings__row" aria-labelledby="t-last"><div class="settings__label"><h2 id="t-last">Last parcels</h2></div><div class="settings__panel">@if ($recent->isEmpty())<p>None yet.</p>@else<ul class="cal-list">@foreach ($recent as $p)
@php([$colour, $words] = $p->badge())
<li class="cal-row"><div class="cal-row__what"><a class="cal-row__title" href="{{ route('platform.parcels.show', $p->uid) }}">{{ $p->order_number }}</a><span class="hint">{{ $p->created_at->local()->format('j M, H:i') }}, {{ $p->courierLabel() }}</span></div><span class="badge {{ $colour ? 'badge--'.$colour : '' }}">{{ $words }}</span></li>@endforeach</ul>@endif</div></section></div>
@endsection
