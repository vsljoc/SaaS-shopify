@extends('layouts.booking')
@section('title', 'Move your booking')
@section('noindex', '1')
@section('content')
@php($link = fn (array $q) => route('booking.reschedule', $key).'?'.http_build_query($q))
<div class="bk-card bk-card--wide">
    <header class="bk-intro">
        <a class="bk-back" href="{{ route('booking.manage', $key) }}"><x-icon name="arrow-left" />Your booking</a>
        <h1>Move {{ $booking->title }}</h1>
        <p class="bk-meta">Now: {{ $current->format('l j F, H:i') }} ({{ $tz }}) · {{ $booking->minutes() }} min with {{ $booking->host?->name }}</p>
    </header>
    @if ($movesLeft === 0)
        <div class="alert alert--warn" role="alert">This booking can't be moved again. You can cancel it and book a new time.</div>
    @else
        @error('start')<div class="alert alert--bad" role="alert">{{ $message }}</div>@enderror
        @if ($startGone)<div class="alert alert--warn" role="alert">That time is no longer free. Please pick another one.</div>@endif
        @include('book.partials.week', ['selected' => $start])
        @if ($start)
            <form method="POST" action="{{ route('booking.reschedule.store', $key) }}" class="bk-form" id="bk-form">@csrf
                <input type="hidden" name="start" value="{{ $start }}">
                <h2>Move to {{ $selected->format('l j F, H:i') }} <span class="hint">({{ $tz }})</span></h2>
                <p class="hint">You can move it {{ $movesLeft }} more {{ \Illuminate\Support\Str::plural('time', $movesLeft) }}.</p>
                <div class="form-actions"><button class="btn btn--action">Confirm new time</button><a class="btn btn--ghost" href="{{ $link(['week' => $calendar['week']]) }}">Pick another</a></div>
            </form>
        @endif
    @endif
</div>
@endsection
