@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'Contacts')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>Everyone who booked a meeting with you.</p></div></div>
@include('calendar.partials.nav', ['tab' => 'contacts'])
<section class="sheet cal-sheet">
    <div class="cal-head"><h2>Contacts</h2>@if ($contacts->total())<a class="btn btn--secondary" href="{{ route('calendar.contacts.export', array_filter(['workspace' => $workspace->id, 'q' => $q])) }}">Download as CSV</a>@endif</div>
    <form method="GET" class="cal-search" role="search" aria-label="Find a contact">
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">
        <div class="field cal-search__q"><label class="sr-only" for="ct-q">Search</label><input class="input" type="search" id="ct-q" name="q" value="{{ $q }}" maxlength="120" placeholder="Name, email or phone"></div>
        <button class="btn btn--secondary">Search</button>
        @if ($q !== '')<a class="btn btn--ghost" href="{{ route('calendar.contacts.index', ['workspace' => $workspace->id]) }}">Clear</a>@endif
    </form>
    @if ($contacts->isEmpty())
        <p class="cal-empty">{{ $q !== '' ? 'No contact matches.' : 'Nobody has booked yet. Guests appear here after their first booking.' }}</p>
    @else
        <ul class="cal-list">
        @foreach ($contacts as $c)
            <li class="cal-row">
                <div class="cal-row__what"><x-open class="cal-row__title" href="{{ route('calendar.contacts.show', $c->id) }}">{{ $c->name ?: $c->email }}</x-open><span class="hint cal-wrap">{{ $c->email }}@if ($c->phone) · {{ $c->phone }}@endif</span></div>
                <span class="hint">{{ $c->attendances_count }} {{ \Illuminate\Support\Str::plural('meeting', $c->attendances_count) }}@if ($c->last_booked) · last booked {{ \Illuminate\Support\Carbon::parse($c->last_booked)->setTimezone($timezone)->format('j M Y') }}@endif</span>
            </li>
        @endforeach
        </ul>
        {{ $contacts->links() }}
    @endif
</section>
@endsection
