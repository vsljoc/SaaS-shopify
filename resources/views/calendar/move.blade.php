@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Move '.$booking->title)
@section('content')
@php($link = fn (array $q) => route('calendar.bookings.move', ['booking' => $booking->id]).'?'.http_build_query($q))
@php($now = $booking->starts_at->setTimezone($timezone))
<div class="page-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('calendar.bookings.index', ['workspace' => $workspace->id]) }}">Bookings</a><span aria-hidden="true">/</span><a href="{{ route('calendar.bookings.show', ['booking' => $booking->id]) }}">{{ $booking->title }}</a><span aria-hidden="true">/</span><span>Move</span></nav>
    <div><h1>Move {{ $booking->title }}</h1><p>Now {{ $now->format('l j F, H:i') }} ({{ $timezone }}) with {{ $booking->activeAttendees->first()?->name ?? 'a guest' }}, {{ $booking->minutes() }} min.</p></div>
</div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
@if ($startGone)<div class="alert alert--warn" role="alert">That time is no longer free. Please pick another one.</div>@endif
<section class="sheet cal-sheet" data-job-page="Move {{ $booking->title }}" data-job-note="Now {{ $now->format('l j F, H:i') }}. The guest gets an email with the new time.">
    @include('book.partials.week', ['selected' => $start])
    @if ($start)
        <form method="POST" action="{{ route('calendar.bookings.move.store', ['booking' => $booking->id]) }}" class="bk-form" id="bk-form">@csrf
            <input type="hidden" name="start" value="{{ $start }}">
            <h2>Move to {{ $selected->format('l j F, H:i') }} <span class="hint">({{ $timezone }})</span></h2>
            <div class="form-actions"><button class="btn">Move and email the guest</button><a class="btn btn--ghost" href="{{ $link(['week' => $calendar['week']]) }}">Pick another</a></div>
        </form>
    @else
        <p class="hint">Choose a free time. Only times inside the working hours are shown; your minimum notice and daily limits do not apply to you.</p>
    @endif
</section>
@endsection
