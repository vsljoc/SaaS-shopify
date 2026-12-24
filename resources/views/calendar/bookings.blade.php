@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Bookings')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>Meetings people booked with {{ $manage ? 'your team' : 'you' }}. Times are shown in {{ $timezone }}.</p></div></div>
@include('calendar.partials.nav', ['tab' => 'bookings'])
<section class="sheet cal-sheet">
    <nav class="tabs cal-subtabs" aria-label="Filter bookings">
        @foreach (\App\Http\Controllers\CalendarBookingController::VIEWS as $key => $label)
            <a href="{{ route('calendar.bookings.index', ['workspace' => $workspace->id, 'view' => $key]) }}" @if($view === $key) aria-current="page" @endif>{{ $label }}@if($key === 'pending' && $pendingCount) <span class="count">{{ $pendingCount }}</span>@endif</a>
        @endforeach
    </nav>
    @if ($bookings->isEmpty())
        <div class="cal-empty">
            <p><strong>{{ ['upcoming' => 'No upcoming meetings.', 'pending' => 'Nothing waits for approval.', 'past' => 'No past meetings yet.', 'cancelled' => 'No cancelled meetings.'][$view] }}</strong></p>
            @if ($view === 'upcoming' && $manage)<p class="hint">Create a meeting type, add it to a booking page, then share the page link.</p>
                <a class="btn btn--secondary" href="{{ route('calendar.event-types.index', ['workspace' => $workspace->id]) }}">Set up meeting types</a>@endif
        </div>
    @else
        <ul class="cal-list">
        @foreach ($bookings as $b)
            @php($start = $b->starts_at->setTimezone($timezone))
            <li class="cal-row">
                <div class="cal-row__when"><strong>{{ $start->format('D j M') }}</strong><span>{{ $start->format('H:i') }}–{{ $b->ends_at->setTimezone($timezone)->format('H:i') }}</span></div>
                <div class="cal-row__what">
                    <a class="cal-row__title" href="{{ route('calendar.bookings.show', ['booking' => $b->id]) }}">{{ $b->title }}</a>
                    <span class="hint">
                        @if ($b->activeAttendees->count() === 1){{ $b->activeAttendees->first()->name }} · {{ $b->activeAttendees->first()->email }}
                        @else{{ $b->activeAttendees->count() }} people booked @endif
                        @if ($manage && $b->host) · Host: {{ $b->host->name }}@endif
                    </span>
                </div>
                <span @class(['badge', 'badge--ok' => $b->status === 'confirmed', 'badge--warn' => $b->status === 'pending', 'badge--bad' => in_array($b->status, ['cancelled', 'no_show'], true), 'badge--info' => $b->status === 'completed'])>{{ \App\Models\Calendar\Booking::LABELS[$b->status] }}</span>
            </li>
        @endforeach
        </ul>
        {{ $bookings->links() }}
    @endif
</section>
@endsection
