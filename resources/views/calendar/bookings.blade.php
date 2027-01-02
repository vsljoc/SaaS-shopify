@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Bookings')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>Meetings people booked with {{ $manage ? 'your team' : 'you' }}. Times are shown in {{ $timezone }}.</p></div>@if ($manage)<a class="btn" href="{{ route('calendar.bookings.create', ['workspace' => $workspace->id]) }}" data-job-link>Book for a guest</a>@endif</div>
@include('calendar.partials.nav', ['tab' => 'bookings'])
<section class="sheet cal-sheet">
    @include('calendar.partials.booking-tabs')
    @include('calendar.partials.filters')
    @if ($bookings->isEmpty() && $filters)
        <p class="cal-empty">No meeting matches here. Look in the other tabs, or clear the search.</p>
    @elseif ($bookings->isEmpty())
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
                    <x-open class="cal-row__title" href="{{ route('calendar.bookings.show', ['booking' => $b->id]) }}">{{ $b->title }}</x-open>
                    <span class="hint">
                        @if ($b->activeAttendees->count() === 1){{ $b->activeAttendees->first()->name }} · {{ $b->activeAttendees->first()->email }}
                        @else{{ $b->activeAttendees->count() }} people booked @endif
                        @if ($manage && $b->host) · Host: {{ $b->host->name }}@endif
                    </span>
                </div>
                @include('calendar.partials.status', ['status' => $b->status])
            </li>
        @endforeach
        </ul>
        {{ $bookings->links() }}
    @endif
</section>
@endsection
