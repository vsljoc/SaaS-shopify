@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'My availability')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>When people can book you in this workspace. Meetings you host in other workspaces still block these hours.</p></div></div>
@include('calendar.partials.nav', ['tab' => 'availability'])

<section class="sheet cal-sheet">
    <h2>Working hours</h2>
    @if (! $schedule->exists)<div class="alert" role="note">You have no working hours yet, so nobody can book you. The hours below are a suggestion until you save.</div>@endif
    <form method="POST" action="{{ route('calendar.availability.update') }}" data-dirty-guard>@csrf @method('PUT')
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">
        <div class="field cal-tz"><label class="label" for="av-tz">Time zone</label>
            <select class="select" id="av-tz" name="timezone">@foreach ($zones as $z)<option @selected(old('timezone', $schedule->timezone) === $z)>{{ $z }}</option>@endforeach</select></div>
        <div class="cal-week">
        @foreach (\App\Models\Calendar\Schedule::DAYS as $day)
            @php($ranges = old('days.'.$day.'.ranges', $schedule->weekly[$day] ?? []))
            @php($open = old('days') !== null ? ! empty(old('days.'.$day.'.open')) : ! empty($schedule->weekly[$day] ?? []))
            <div class="cal-day">
                <label class="check cal-day__name"><input type="checkbox" name="days[{{ $day }}][open]" value="1" @checked($open)> {{ ucfirst($day) }}</label>
                <div class="cal-day__ranges">
                    @foreach (array_pad(array_values($ranges), 2, ['start' => '', 'end' => '']) as $i => $r)
                        <div class="cal-range">
                            <input class="input" type="text" inputmode="numeric" pattern="([01]\d|2[0-3]):[0-5]\d" name="days[{{ $day }}][ranges][{{ $i }}][start]" value="{{ $r['start'] ?? '' }}" placeholder="{{ $i === 0 ? '09:00' : '' }}" aria-label="{{ ucfirst($day) }} from{{ $i ? ' (second range)' : '' }}">
                            <span aria-hidden="true">–</span>
                            <input class="input" type="text" inputmode="numeric" pattern="([01]\d|2[0-3]):[0-5]\d|24:00" name="days[{{ $day }}][ranges][{{ $i }}][end]" value="{{ $r['end'] ?? '' }}" placeholder="{{ $i === 0 ? '17:00' : '' }}" aria-label="{{ ucfirst($day) }} until{{ $i ? ' (second range)' : '' }}">
                        </div>
                    @endforeach
                    <span class="hint cal-day__closed">Closed</span>
                </div>
            </div>
        @endforeach
        </div>
        <p class="hint">Use 24-hour times. A second row lets you take a break, such as 09:00–13:00 and 14:00–18:00. Use 24:00 to work until midnight.</p>
        <div class="form-actions"><button class="btn">Save working hours</button><span class="hint" data-save-state></span></div>
    </form>
</section>

<section class="sheet cal-sheet">
    <h2>Days off</h2>
    <form method="POST" action="{{ route('calendar.holidays.store') }}" class="cal-inline">@csrf
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">
        <div class="field"><label class="label" for="h-day">Date</label><input class="input" type="date" id="h-day" name="day" min="{{ now($schedule->timezone)->format('Y-m-d') }}" required></div>
        <div class="field"><label class="label" for="h-name">Name</label><input class="input" id="h-name" name="name" maxlength="80" required placeholder="Diwali"></div>
        <button class="btn btn--secondary">Add day off</button>
    </form>
    @if ($holidays->isNotEmpty())
        <ul class="cal-list">
        @foreach ($holidays as $h)
            <li class="cal-row"><div class="cal-row__what"><strong>{{ \Illuminate\Support\Carbon::parse($h->day)->format('l j F Y') }}</strong><span class="hint">{{ $h->name }}</span></div>
                <form method="POST" action="{{ route('calendar.holidays.destroy', ['holiday' => $h->id, 'workspace' => $workspace->id]) }}">@csrf @method('DELETE')<button class="btn btn--ghost">Remove</button></form></li>
        @endforeach
        </ul>
    @else
        <p class="hint">No days off planned.</p>
    @endif
</section>
@endsection
