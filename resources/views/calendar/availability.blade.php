@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'My availability')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>When people can book you. Meetings you host for other people block these hours too.</p></div><a class="btn btn--secondary" href="#new-day-off">Add a day off</a></div>
@include('calendar.partials.nav', ['tab' => 'availability'])

<x-pages :of="['hours' => 'Working hours', 'dates' => 'Special dates', 'days-off' => 'Days off'] + (app(\App\Services\ToolSwitches::class)->on('calendar.sync') || $meetOn || $connections->isNotEmpty() ? ['calendars' => 'Connected calendars'] : []) + ['feed' => 'Your own calendar app']" />
<section data-page="hours" class="sheet cal-sheet" id="hours">
    <div class="cal-head"><h2>Working hours</h2>@if ($schedules->count() > 1)<span class="hint">{{ $schedules->count() }} sets of hours</span>@endif</div>
    <p class="hint">Keep several sets of hours, such as "Working hours", "Evenings" or "Saturday clinic". Choose one for a meeting type, a booking page or a chatbot. Where none is chosen, your default applies.</p>
    @if ($schedules->isNotEmpty())
        <nav class="cal-sets" aria-label="Your sets of hours">
            @foreach ($schedules as $s)
                <a class="cal-set" href="{{ route('calendar.availability', ['workspace' => $workspace->id, 'schedule' => $s->id]) }}" @if ($s->id === $schedule->id) aria-current="true" @endif>{{ $s->name }}@if ($s->is_default) <span class="badge">Default</span>@endif</a>
            @endforeach
        </nav>
    @endif
    @if (! $schedule->exists)<div class="alert" role="note">You have no working hours yet, so nobody can book you. The hours below are a suggestion until you save.</div>@endif
    <form method="POST" action="{{ route('calendar.availability.update') }}" data-dirty-guard>@csrf @method('PUT')
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">
        @if ($schedule->exists)<input type="hidden" name="schedule" value="{{ $schedule->id }}">@endif
        <div class="field-row">
            <div class="field"><label class="label" for="av-name">Name</label><input class="input" id="av-name" name="name" value="{{ old('days') !== null ? old('name', $schedule->name) : $schedule->name }}" minlength="2" maxlength="80" required data-taken="{{ $schedules->where('id', '!=', $schedule->id)->pluck('name')->values()->toJson() }}"></div>
            <div class="field"><label class="label" for="av-tz">Time zone</label>
                <select class="select" id="av-tz" name="timezone">@foreach ($zones as $z)<option @selected(old('timezone', $schedule->timezone) === $z)>{{ $z }}</option>@endforeach</select></div>
        </div>
        <div class="cal-week">
        @foreach (['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'] as $day => $dayName)
            @php($ranges = old('days') !== null ? old('days.'.$day.'.ranges', []) : ($schedule->weekly[$day] ?? []))
            @php($open = old('days') !== null ? ! empty(old('days.'.$day.'.open')) : ! empty($schedule->weekly[$day] ?? []))
            <div class="cal-day">
                <label class="check cal-day__name"><input type="checkbox" name="days[{{ $day }}][open]" value="1" @checked($open)> {{ $dayName }}</label>
                <div class="cal-day__ranges">
                    @include('calendar.partials.ranges', ['name' => 'days['.$day.'][ranges]', 'ranges' => $ranges, 'label' => $dayName, 'empty' => 'Open, but without hours. Add them, or untick '.$dayName])
                    <span class="hint cal-day__closed">Closed</span>
                </div>
            </div>
        @endforeach
        </div>
        <p class="hint">Use 24-hour times. Add hours to a day for breaks or split shifts, such as 09:00–13:00 and 14:00–18:00. Use 24:00 to work until midnight.</p>
        <div class="form-actions"><button class="btn">Save working hours</button><span class="hint" data-save-state></span></div>
    </form>
    @if ($schedule->exists)
        <div class="cal-set-foot">
            <p class="hint">
                @if ($uses)Used by {{ implode(', ', $uses) }}.@elseif ($schedule->is_default)Used wherever no other hours are chosen.@else Not used yet. Choose it on a meeting type, a booking page or a chatbot.@endif
            </p>
            @unless ($schedule->is_default)
                <div class="cal-feed-apps">
                    <form method="POST" action="{{ route('calendar.schedules.default', ['schedule' => $schedule->id, 'workspace' => $workspace->id]) }}" data-confirm="&quot;{{ $schedule->name }}&quot; then applies everywhere no other hours are chosen, straight away." data-confirm-title="Make these your default hours?" data-confirm-ok-label="Make default">@csrf<button class="btn btn--ghost">Make default</button></form>
                    @if ($uses)
                        <span class="hint">Choose other hours there before you can delete these.</span>
                    @else
                    <form method="POST" action="{{ route('calendar.schedules.destroy', ['schedule' => $schedule->id, 'workspace' => $workspace->id]) }}" data-confirm-title="Delete these hours?" data-confirm="Delete &quot;{{ $schedule->name }}&quot;? This cannot be undone." data-confirm-danger data-confirm-ok-label="Delete hours">@csrf @method('DELETE')<button class="btn btn--ghost">Delete</button></form>
                    @endif
                </div>
            @endunless
        </div>
        <div class="cal-hook__actions"><a class="btn btn--secondary" href="#new-hours">Add another set of hours</a></div>
        <div id="new-hours" data-job="Another set of hours" data-job-note="Such as evenings or a Saturday clinic" @if ($errors->has('name') && old('_new')) data-job-open @endif>
            @if ($schedules->count() >= \App\Services\Calendar\Schedules::MAX)<x-needs :items="[['ok' => false, 'text' => 'You have '.$schedules->count().' sets of hours, the most there can be. Delete one you no longer use.']]" />@endif
            <form method="POST" action="{{ route('calendar.schedules.store') }}" class="cal-inline">@csrf
                <input type="hidden" name="workspace" value="{{ $workspace->id }}"><input type="hidden" name="_new" value="1">
                <div class="field"><label class="label" for="set-name">Name</label><input class="input" id="set-name" name="name" value="{{ old('_new') ? old('name') : '' }}" required minlength="2" maxlength="80" placeholder="Evenings" data-miss="Give these hours a name" data-taken="{{ $schedules->pluck('name')->values()->toJson() }}"></div>
                <div class="field"><label class="label" for="set-copy">Start with</label>
                    <select class="select" id="set-copy" name="copy"><option value="">Monday to Friday, 09:00–17:00</option>
                        @foreach ($schedules as $s)<option value="{{ $s->id }}">A copy of {{ $s->name }}</option>@endforeach
                    </select></div>
                <button class="btn btn--secondary">Create hours</button>
            </form>
        </div>
    @endif
</section>

@if ($schedule->exists)
<section data-page="dates" class="sheet cal-sheet" id="dates">
    <h2>Special dates @if ($schedules->count() > 1)for {{ $schedule->name }}@endif</h2>
    <p class="hint">Give one date its own hours, or close it. That day's weekly hours are ignored. This applies only to this set of hours; to block a date everywhere, add a day off.</p>
    @if ($dates->isNotEmpty())
        <ul class="cal-list" data-short="Find in this list">
        @foreach ($dates as $date => $value)
            <li class="cal-row"><div class="cal-row__what"><strong>{{ \Illuminate\Support\Carbon::parse($date)->format('l j F Y') }}</strong><span class="hint">@if (! empty($value['closed']))Closed @else{{ collect($value['ranges'] ?? [])->map(fn ($r) => $r['start'].'–'.$r['end'])->implode(', ') }}@endif</span></div>
                <form method="POST" action="{{ route('calendar.schedules.dates.destroy', ['schedule' => $schedule->id, 'date' => $date, 'workspace' => $workspace->id]) }}" data-confirm="{{ \Illuminate\Support\Carbon::parse($date)->format('l j F') }} follows your weekly hours again, and people can book it like any other day." data-confirm-title="Remove this special date?" data-confirm-ok-label="Remove date">@csrf @method('DELETE')<button class="btn btn--ghost">Remove<span class="sr-only"> {{ $date }}</span></button></form></li>
        @endforeach
        </ul>
    @endif
    <div class="cal-hook__actions"><a class="btn btn--secondary" href="#new-date">Add a special date</a></div>
    <div id="new-date" data-job="Special date" data-job-note="Its own hours, or closed, for {{ $schedule->name }}" @if ($errors->any() && old('date')) data-job-open @endif>
    @if ($dates->count() >= \App\Services\Calendar\Schedules::MAX_DATES)<x-needs :items="[['ok' => false, 'text' => 'There are '.$dates->count().' special dates, the most there can be. Remove one first.']]" />@endif
    <form method="POST" action="{{ route('calendar.schedules.dates.store', ['schedule' => $schedule->id, 'workspace' => $workspace->id]) }}" class="cal-date-form">@csrf
        <div class="field"><label class="label" for="sd-date">Date</label><input class="input" type="date" id="sd-date" name="date" value="{{ old('date') }}" min="{{ now($schedule->timezone)->format('Y-m-d') }}" max="{{ now($schedule->timezone)->addYears(3)->subDays(2)->format('Y-m-d') }}" required data-miss="Which date?" data-warn-if="{{ $dates->keys()->toJson() }}" data-warn="This date has its own hours already. Saving replaces them."></div>
        <fieldset class="cal-date-kind"><legend class="label">On this date</legend>
            <label class="check"><input type="radio" name="kind" value="hours" @checked(old('kind', 'hours') === 'hours')> Open at these hours</label>
            @include('calendar.partials.ranges', ['name' => 'ranges', 'ranges' => old('date') ? old('ranges', []) : [], 'label' => 'special date', 'empty' => 'Add the hours, or choose Closed'])
            <label class="check"><input type="radio" name="kind" value="closed" @checked(old('kind') === 'closed')> Closed</label>
        </fieldset>
        <button class="btn btn--secondary">Save date</button>
    </form>
    </div>
</section>
@endif

<section data-page="days-off" class="sheet cal-sheet">
    <h2>Days off</h2>
    <p class="hint">Nobody can book you on these dates, whichever hours a page uses.</p>
    <div id="new-day-off" data-job="Day off" data-job-note="Nobody can book you on this date" @if ($errors->has('day')) data-job-open @endif>
    <form method="POST" action="{{ route('calendar.holidays.store') }}" class="cal-inline">@csrf
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">
        <div class="field"><label class="label" for="h-day">Date</label><input class="input" type="date" id="h-day" name="day" value="{{ old('day') }}" min="{{ now($schedule->timezone)->format('Y-m-d') }}" required data-miss="Which date?" data-warn-if="{{ json_encode($bookedDays) }}" data-warn="You have meetings on this day. They stay booked: move or cancel them yourself."></div>
        <div class="field"><label class="label" for="h-name">Name</label><input class="input" id="h-name" name="name" value="{{ old('day') ? old('name') : '' }}" maxlength="80" required placeholder="Diwali" data-miss="Give it a name, such as Diwali"></div>
        <button class="btn btn--secondary">Add day off</button>
    </form>
    </div>
    <div class="cal-hook__actions"><a class="btn btn--secondary" href="#new-day-off">Add a day off</a></div>
    @if ($holidays->isNotEmpty())
        <ul class="cal-list" data-short="Find in this list">
        @foreach ($holidays as $h)
            <li class="cal-row"><div class="cal-row__what"><strong>{{ \Illuminate\Support\Carbon::parse($h->day)->format('l j F Y') }}</strong><span class="hint">{{ $h->name }}</span></div>
                <form method="POST" action="{{ route('calendar.holidays.destroy', ['holiday' => $h->id, 'workspace' => $workspace->id]) }}" data-confirm="People can book you again on {{ \Illuminate\Support\Carbon::parse($h->day)->format('l j F') }}." data-confirm-title="Remove this day off?" data-confirm-ok-label="Remove day off">@csrf @method('DELETE')<button class="btn btn--ghost">Remove</button></form></li>
        @endforeach
        </ul>
    @else
        <p class="hint">No days off planned.</p>
    @endif
</section>

@php($syncOn = app(\App\Services\ToolSwitches::class)->on('calendar.sync'))
@if ($syncOn || $meetOn || $connections->isNotEmpty())
<section data-page="calendars" class="sheet cal-sheet cal-feed" id="connected-calendars">
    <h2>Connected calendars</h2>
    @if ($syncAvailable || ! $meetOn)<p class="hint">Connect your Google or Outlook calendar. Other appointments there block those times on your booking pages (we only read when you are busy, never the titles), and new bookings are added to it. Moves and cancellations update it too.</p>@endif
    @if ($meetOn)<p class="hint">With a Google account connected, you can choose Google Meet in your meeting types: every booking gets its own Meet link, and the guest gets it in the confirmation.{{ $syncAvailable ? '' : ' Blocking the times you are busy there is part of higher plans.' }}</p>@endif
    @error('calendar')<div class="alert alert--bad" role="alert">{{ $message }}</div>@enderror
    @foreach ($connections as $c)
        <div class="cal-conn">
            <div class="cal-conn__head">
                <strong>{{ $c->label() }}</strong>@if ($c->account_email)<span class="hint">{{ $c->account_email }}</span>@endif
                @if ($c->isActive())<span class="badge badge--ok">Connected</span>@else<span class="badge badge--bad">Needs reconnecting</span>@endif
            </div>
            @if (! $c->isActive() && $meetOn && ! $syncAvailable && $c->provider === 'google')
                <p class="hint">We can no longer reach this account, so new bookings get no Meet link. <a class="link" href="{{ route('calendar.connect', ['provider' => 'google', 'workspace' => $workspace->id]) }}">Connect it again</a></p>
            @elseif ($meetOn && ! $syncAvailable && $c->provider === 'google' && ! $c->check_busy)
                <p class="hint">Used for Google Meet links.</p>
            @elseif (! $syncOn)
                <p class="hint">Calendar sync is switched off, so this calendar is not checked any more. The busy times we already know still block your booking pages until you disconnect it.</p>
            @elseif (! $c->isActive())
                <p class="hint">We can no longer reach this calendar. The busy times we already know still block your booking pages. @if ($syncAvailable && in_array($c->provider, $syncProviders, true))<a class="link" href="{{ route('calendar.connect', ['provider' => $c->provider, 'workspace' => $workspace->id]) }}">Connect it again</a>@endif</p>
            @else
                <p class="hint">{{ $c->last_synced_at ? 'Checked '.$c->last_synced_at->diffForHumans().'.' : 'Reading your busy times…' }}@if ($c->last_error) <span class="cal-warn">Last try failed: {{ $c->last_error }} We will try again.</span>@endif</p>
            @endif
            @if ($syncOn && ($syncAvailable || $c->check_busy || $c->add_bookings))
            <form method="POST" action="{{ route('calendar.connections.update', $c->id) }}" class="cal-checks cal-checks-inline">@csrf @method('PATCH')
                <label class="check"><input type="hidden" name="check_busy" value="0"><input type="checkbox" name="check_busy" value="1" @checked($c->check_busy) data-autosubmit> <span>Block times when I am busy there</span></label>
                <label class="check"><input type="hidden" name="add_bookings" value="0"><input type="checkbox" name="add_bookings" value="1" @checked($c->add_bookings) data-autosubmit> <span>Add new bookings to it</span></label>
                <noscript><button class="btn btn--secondary">Save</button></noscript>
            </form>
            @endif
            <div class="cal-feed-apps">
                @if ($syncOn && $c->isActive() && $c->check_busy)<form method="POST" action="{{ route('calendar.connections.sync', $c->id) }}">@csrf<button class="btn btn--ghost">Check now</button></form>@endif
                <form method="POST" action="{{ route('calendar.connections.destroy', $c->id) }}" data-confirm-title="Disconnect this calendar?" data-confirm="Disconnect {{ $c->label() }}? Its busy times stop blocking your booking pages. Events already added there stay.{{ $c->provider === 'google' ? ' New bookings get no Google Meet link from you any more.' : '' }}" data-confirm-ok-label="Disconnect">@csrf @method('DELETE')<button class="btn btn--ghost">Disconnect</button></form>
            </div>
        </div>
    @endforeach
    @php($missing = array_values(array_diff($syncProviders, $connections->pluck('provider')->all())))
    @php($missing = $syncAvailable ? $missing : ($meetOn ? array_values(array_intersect($missing, ['google'])) : []))
    @if ($missing)
        <div class="cal-feed-apps">
            @foreach ($missing as $p)
                <a class="btn btn--primary" href="{{ route('calendar.connect', ['provider' => $p, 'workspace' => $workspace->id]) }}">Connect {{ $p === 'google' && $meetOn ? ($syncAvailable ? 'Google Calendar and Meet' : 'your Google account') : \App\Models\Calendar\Connection::PROVIDERS[$p] }}</a>
            @endforeach
        </div>
    @elseif (! $syncAvailable && $connections->isEmpty())
        <p class="hint">{{ $syncProviders ? 'Calendar sync appears here once your plan includes it.' : 'Calendar sync is not set up on this platform yet. You can still use the calendar link below.' }}</p>
    @endif
</section>
@endif

<section data-page="feed" class="sheet cal-sheet cal-feed" id="calendar-feed">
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
            <a class="btn btn--ghost" href="https://outlook.live.com/calendar/0/addfromweb?url={{ urlencode($feed['url']) }}&amp;name={{ urlencode(config('platform.name').' bookings') }}" target="_blank" rel="noopener noreferrer">Add to Outlook</a>
            <a class="btn btn--ghost" href="{{ $webcal }}">Add to Apple Calendar</a>
        </div>
        <p class="hint">{{ $feed['used'] ? 'Last fetched by a calendar app '.\Illuminate\Support\Carbon::parse($feed['used'])->diffForHumans().'.' : 'Not fetched by a calendar app yet.' }}</p>
        <div class="cal-feed-apps">
            <form method="POST" action="{{ route('calendar.feed.store') }}" data-confirm-title="Make a new link?" data-confirm="The current one stops working in every calendar app that uses it." data-confirm-ok-label="Make a new link">@csrf<input type="hidden" name="workspace" value="{{ $workspace->id }}"><button class="btn btn--ghost">Make a new link</button></form>
            <form method="POST" action="{{ route('calendar.feed.destroy') }}" data-confirm="Your bookings stop showing in every calendar app that uses the link." data-confirm-title="Turn this link off?" data-confirm-ok-label="Turn off">@csrf @method('DELETE')<input type="hidden" name="workspace" value="{{ $workspace->id }}"><button class="btn btn--ghost">Turn off</button></form>
        </div>
    @else
        <form method="POST" action="{{ route('calendar.feed.store') }}">@csrf<input type="hidden" name="workspace" value="{{ $workspace->id }}"><button class="btn btn--primary">Get my calendar link</button></form>
    @endif
</section>
@endsection
