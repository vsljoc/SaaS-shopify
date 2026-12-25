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

<section class="sheet cal-sheet cal-feed" id="connected-calendars">
    <h2>Connected calendars</h2>
    <p class="hint">Connect your Google or Outlook calendar. Other appointments there block those times on your booking pages (we only read when you are busy, never the titles), and new bookings are added to it. Moves and cancellations update it too.</p>
    @error('calendar')<div class="alert alert--bad" role="alert">{{ $message }}</div>@enderror
    @foreach ($connections as $c)
        <div class="cal-conn">
            <div class="cal-conn__head">
                <strong>{{ $c->label() }}</strong>@if ($c->account_email)<span class="hint">{{ $c->account_email }}</span>@endif
                @if ($c->isActive())<span class="badge badge--ok">Connected</span>@else<span class="badge badge--bad">Needs reconnecting</span>@endif
            </div>
            @if (! $c->isActive())
                <p class="hint">We can no longer reach this calendar. The busy times we already know still block your booking pages. @if ($syncAvailable && in_array($c->provider, $syncProviders, true))<a class="link" href="{{ route('calendar.connect', ['provider' => $c->provider, 'workspace' => $workspace->id]) }}">Connect it again</a>@endif</p>
            @else
                <p class="hint">{{ $c->last_synced_at ? 'Checked '.$c->last_synced_at->diffForHumans().'.' : 'Reading your busy times…' }}@if ($c->last_error) <span class="cal-warn">Last try failed: {{ $c->last_error }} We will try again.</span>@endif</p>
            @endif
            <form method="POST" action="{{ route('calendar.connections.update', $c->id) }}" class="cal-checks cal-checks-inline">@csrf @method('PATCH')
                <label class="check"><input type="hidden" name="check_busy" value="0"><input type="checkbox" name="check_busy" value="1" @checked($c->check_busy) data-autosubmit> <span>Block times when I am busy there</span></label>
                <label class="check"><input type="hidden" name="add_bookings" value="0"><input type="checkbox" name="add_bookings" value="1" @checked($c->add_bookings) data-autosubmit> <span>Add new bookings to it</span></label>
                <noscript><button class="btn btn--secondary">Save</button></noscript>
            </form>
            <div class="cal-feed-apps">
                @if ($c->isActive())<form method="POST" action="{{ route('calendar.connections.sync', $c->id) }}">@csrf<button class="btn btn--ghost">Check now</button></form>@endif
                <form method="POST" action="{{ route('calendar.connections.destroy', $c->id) }}" data-confirm="Disconnect {{ $c->label() }}? Its busy times stop blocking your booking pages. Events already added there stay." data-confirm-ok-label="Disconnect">@csrf @method('DELETE')<button class="btn btn--ghost">Disconnect</button></form>
            </div>
        </div>
    @endforeach
    @php($missing = array_values(array_diff($syncProviders, $connections->pluck('provider')->all())))
    @if ($syncAvailable && $missing)
        <div class="cal-feed-apps">
            @foreach ($missing as $p)
                <a class="btn btn--primary" href="{{ route('calendar.connect', ['provider' => $p, 'workspace' => $workspace->id]) }}">Connect {{ \App\Models\Calendar\Connection::PROVIDERS[$p] }}</a>
            @endforeach
        </div>
    @elseif (! $syncAvailable && $connections->isEmpty())
        <p class="hint">{{ $syncProviders ? 'Calendar sync appears here once your plan includes it.' : 'Calendar sync is not set up on this platform yet. You can still use the calendar link below.' }}</p>
    @endif
</section>

<section class="sheet cal-sheet cal-feed" id="calendar-feed">
    <h2>See your bookings in your own calendar</h2>
    <p class="hint">Add this private link once to Google Calendar, Outlook or Apple Calendar. New, moved and cancelled bookings show up there by themselves (calendar apps check every few hours). Anyone with the link can see your bookings, so keep it to yourself.</p>
    @if ($feed)
        @php($webcal = preg_replace('#^https?://#', 'webcal://', $feed['url']))
        <div class="cal-feed-link">
            <input class="input" id="feed-url" value="{{ $feed['url'] }}" readonly aria-label="Your private calendar link" onclick="this.select()">
            <button type="button" class="btn btn--secondary" data-copy="#feed-url">Copy link</button>
        </div>
        <div class="cal-feed-apps">
            <a class="btn btn--ghost" href="https://calendar.google.com/calendar/r?cid={{ urlencode($webcal) }}" target="_blank" rel="noopener noreferrer">Add to Google Calendar</a>
            <a class="btn btn--ghost" href="https://outlook.live.com/calendar/0/addfromweb?url={{ urlencode($feed['url']) }}&amp;name={{ urlencode($workspace->name.' bookings') }}" target="_blank" rel="noopener noreferrer">Add to Outlook</a>
            <a class="btn btn--ghost" href="{{ $webcal }}">Add to Apple Calendar</a>
        </div>
        <p class="hint">{{ $feed['used'] ? 'Last fetched by a calendar app '.\Illuminate\Support\Carbon::parse($feed['used'])->diffForHumans().'.' : 'Not fetched by a calendar app yet.' }}</p>
        <div class="cal-feed-apps">
            <form method="POST" action="{{ route('calendar.feed.store') }}" data-confirm="Make a new link? The current one stops working in every calendar app that uses it." data-confirm-ok-label="Make a new link">@csrf<input type="hidden" name="workspace" value="{{ $workspace->id }}"><button class="btn btn--ghost">Make a new link</button></form>
            <form method="POST" action="{{ route('calendar.feed.destroy') }}">@csrf @method('DELETE')<input type="hidden" name="workspace" value="{{ $workspace->id }}"><button class="btn btn--ghost">Turn off</button></form>
        </div>
    @else
        <form method="POST" action="{{ route('calendar.feed.store') }}">@csrf<input type="hidden" name="workspace" value="{{ $workspace->id }}"><button class="btn btn--primary">Get my calendar link</button></form>
    @endif
</section>
@endsection
