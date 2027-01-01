@extends('layouts.admin', ['nav' => 'home'])
@section('title', $setup['name'])
@section('content')
@php($inPerson = ($setup['meeting'][2] ?? '') === 'in_person' && in_array('booking', $parts, true))
@php($chosen = (array) old('parts', $parts))
<div class="page-head"><div><a href="{{ route('start') }}">← Make something new</a><h1>{{ $setup['name'] }}</h1><p>{{ $setup['about'] }} You can change everything afterwards.</p></div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<form class="sheet cal-sheet make-form" method="POST" action="{{ route('start.make', $key) }}">@csrf
    <div class="field"><label class="label" for="st-name">Name of your business</label><input class="input" id="st-name" name="name" value="{{ old('name') }}" minlength="3" maxlength="80" autocomplete="organization" required data-miss="What is your business called?"></div>
    <fieldset class="cal-fieldset"><legend class="label">What to make</legend>
        @if (in_array('booking', $parts, true))<label class="check"><input type="checkbox" name="parts[]" value="booking" @checked(in_array('booking', $chosen, true))> <span>Booking page <span class="hint">{{ $setup['meeting'][0] }}, {{ $setup['meeting'][1] }} minutes, in your working hours</span></span></label>@endif
        @if (in_array('chatbot', $parts, true))<label class="check"><input type="checkbox" name="parts[]" value="chatbot" @checked(in_array('chatbot', $chosen, true))> <span>Chatbot <span class="hint">It answers once you have taught it about your business</span></span></label>@endif
        @if (in_array('site', $parts, true))<label class="check"><input type="checkbox" name="parts[]" value="site" @checked(in_array('site', $chosen, true))> <span>{{ $setup['site'] === 'makecommerce' ? 'Online store' : 'Website' }} <span class="hint">You choose the design and the address in the next step</span></span></label>@endif
    </fieldset>
    @if ($inPerson)<div class="field"><label class="label" for="st-address">Where people come to you</label><input class="input" id="st-address" name="address" value="{{ old('address') }}" maxlength="255" autocomplete="street-address"><span class="hint">Shown to people who book. Needed for the booking page.</span></div>@endif
    @if (in_array('chatbot', $parts, true))<label class="check"><input type="checkbox" name="consent" value="1" @checked(old('consent'))> <span>Questions of visitors, and what the chatbot knows, may be sent to the AI provider to write an answer. Needed for the chatbot.</span></label>@endif
    <div class="form-actions"><button class="btn">Make it</button></div>
</form>
@endsection
