@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Book for a guest')
@section('content')
@php($base = array_filter(['workspace' => $workspace->id, 'type' => $type?->id, 'duration' => $minutes, 'contact' => $contact?->id]))
@php($link = fn (array $q) => route('calendar.bookings.create', array_merge($base, $q)))
<div class="page-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('calendar.bookings.index', ['workspace' => $workspace->id]) }}">Bookings</a><span aria-hidden="true">/</span><span>Book for a guest</span></nav>
    <div><h1>Book for a guest</h1><p>For someone who called, wrote or walked in. It is confirmed at once and they get the usual email.</p></div>
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
@if ($startGone)<div class="alert alert--warn" role="alert">That time is no longer free. Please pick another one.</div>@endif
<section class="sheet cal-sheet" data-job-page="Book for a guest" data-job-note="It is confirmed at once, and the guest gets the usual email">
@if (! $type)
    <x-needs :items="[['ok' => false, 'text' => 'No meeting type is taking bookings.', 'fix' => ['Set up a meeting type', route('calendar.event-types.index', ['workspace' => $workspace->id])]]]" />
@else
    <form method="GET" class="bk-options">
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">
        @if ($contact)<input type="hidden" name="contact" value="{{ $contact->id }}">@endif
        <div class="field"><label class="label" for="nb-type">Meeting type</label><select class="select" id="nb-type" name="type" data-autosubmit>@foreach ($types as $t)<option value="{{ $t->id }}" @selected($t->id === $type->id)>{{ $t->title }}</option>@endforeach</select></div>
        @if (count($type->durations) > 1)<div class="field"><label class="label" for="nb-duration">Length</label><select class="select" id="nb-duration" name="duration" data-autosubmit>@foreach ($type->durations as $d)<option value="{{ $d }}" @selected((int) $d === $minutes)>{{ $d }} minutes</option>@endforeach</select></div>@endif
        <noscript><button class="btn btn--secondary">Show times</button></noscript>
    </form>
    <p class="hint">Times are shown in {{ $timezone }}. Your minimum notice and daily limits do not apply here.@if ($type->isPaid()) This meeting type costs {{ $type->priceLabel() }}; a booking you make yourself takes no payment.@endif</p>
    @include('book.partials.week', ['selected' => $start])
    @if ($start)
    <form method="POST" action="{{ route('calendar.bookings.store') }}" class="bk-form" id="bk-form">@csrf
        <h2>{{ $selected->format('l j F, H:i') }} <span class="hint">({{ $timezone }})</span></h2>
        <input type="hidden" name="workspace" value="{{ $workspace->id }}"><input type="hidden" name="type" value="{{ $type->id }}">
        <input type="hidden" name="duration" value="{{ $minutes }}"><input type="hidden" name="start" value="{{ $start }}">
        <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
        <div class="field-row">
            <div class="field"><label class="label" for="nb-name">Guest name</label><input class="input" id="nb-name" name="name" value="{{ old('name', $contact?->name) }}" required maxlength="120" data-miss="Who is coming?"></div>
            <div class="field"><label class="label" for="nb-email">Email</label><input class="input" type="email" id="nb-email" name="email" value="{{ old('email', $contact?->email) }}" required maxlength="255" data-miss="Where should the confirmation go?"></div>
        </div>
        <div class="field-row">
            <div class="field"><label class="label" for="nb-phone">Phone <span class="opt">(optional)</span></label><input class="input" type="tel" id="nb-phone" name="phone" value="{{ old('phone', $contact?->phone) }}" maxlength="32"></div>
            <div class="field"><label class="label" for="nb-tz">Guest's time zone</label><select class="select" id="nb-tz" name="tz">@foreach ($zones as $z)<option @selected($z === old('tz', $timezone))>{{ $z }}</option>@endforeach</select></div>
        </div>
        @include('book.partials.questions', ['enforce' => false])
        <div class="field"><label class="label" for="nb-notes">Notes <span class="opt">(optional, the guest does not see them in the email)</span></label><textarea class="textarea" id="nb-notes" name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea></div>
        <div class="form-actions"><button class="btn">Book and email the guest</button><a class="btn btn--ghost" href="{{ $link(['week' => $calendar['week']]) }}">Pick another time</a></div>
    </form>
    @endif
@endif
</section>
@endsection
