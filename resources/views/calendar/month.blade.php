@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Bookings in '.$month->format('F Y'))
@section('content')
@php($link = fn (string $m) => route('calendar.bookings.index', ['workspace' => $workspace->id, 'view' => 'month', 'month' => $m] + $filters))
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>Meetings people booked with {{ $manage ? 'your team' : 'you' }}. Times are shown in {{ $timezone }}.</p></div>@if ($manage)<a class="btn" href="{{ route('calendar.bookings.create', ['workspace' => $workspace->id]) }}">Book for a guest</a>@endif</div>
@include('calendar.partials.nav', ['tab' => 'bookings'])
<section class="sheet cal-sheet">
    @include('calendar.partials.booking-tabs')
    @include('calendar.partials.filters')
    <div class="cal-month__head">
        <h2>{{ $month->format('F Y') }}</h2>
        <div class="cal-feed-apps">
            <a class="btn btn--secondary" href="{{ $link($month->subMonth()->format('Y-m')) }}"><x-icon name="arrow-left" /><span class="sr-only">Previous month</span></a>
            <a class="btn btn--secondary" href="{{ $link(substr($today, 0, 7)) }}">This month</a>
            <a class="btn btn--secondary" href="{{ $link($month->addMonth()->format('Y-m')) }}"><x-icon name="arrow-right" /><span class="sr-only">Next month</span></a>
        </div>
    </div>
    <div class="cal-month__names" aria-hidden="true">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $n)<span>{{ $n }}</span>@endforeach</div>
    <ol class="cal-month">
        @foreach ($days as $date => $bookings)
            @php($day = \Illuminate\Support\Carbon::parse($date))
            @php($off = $daysOff[$date] ?? null)
            <li @class(['cal-month__day', 'is-other' => $day->format('Y-m') !== $month->format('Y-m'), 'is-today' => $date === $today, 'is-off' => $off !== null, 'is-empty' => ! $bookings && $off === null])>
                <p class="cal-month__date"><span class="cal-month__num" aria-hidden="true">{{ $day->format('j') }}</span><span class="cal-month__full">{{ $day->format('D j M') }}</span>@if ($date === $today)<span class="sr-only"> (today)</span>@endif</p>
                @if ($off !== null)<p class="cal-month__off">Day off: {{ $off }}</p>@endif
                @if ($bookings)
                    <ul>
                        @foreach ($bookings as $b)
                            @php($people = $b->activeAttendees)
                            <li><a @class(['cal-month__item', 'is-pending' => $b->status === 'pending', 'is-past' => $b->ends_at->isPast()]) href="{{ route('calendar.bookings.show', ['booking' => $b->id]) }}" title="{{ $b->title }}{{ $manage && $b->host ? ' · Host: '.$b->host->name : '' }}">
                                <strong>{{ $b->starts_at->setTimezone($timezone)->format('H:i') }}</strong> {{ $people->count() === 1 ? $people->first()->name : $b->title }}@if ($b->status === 'pending')<span class="sr-only"> (needs approval)</span>@endif</a></li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ol>
    <p class="hint">Dashed meetings wait for approval. Cancelled meetings are not shown here.</p>
</section>
@endsection
