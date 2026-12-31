@extends('layouts.admin', ['nav' => 'ai-inbox'])
@section('title', 'Teams & alerts')
@section('content')
<div class="page-head"><div><a href="{{ route('ai.inbox.index', ['workspace' => $workspace->id]) }}">← Chat inbox</a><h1>Teams &amp; alerts</h1><p>Group people into teams such as Sales or Support, and choose how you hear about new chats.</p></div>
@if ($workspaces->count() > 1)
<form method="GET"><label class="sr-only" for="set-ws">Workspace</label><select class="input" id="set-ws" name="workspace" data-autosubmit>@foreach ($workspaces as $w)<option value="{{ $w->id }}" @selected($w->id === $workspace->id)>{{ $w->name }}</option>@endforeach</select></form>
@endif
</div>
@if ($errors->any() && ! $errors->hasAny(['name', 'members', 'members.*']))<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif

<section class="sheet cal-sheet" aria-labelledby="alerts-title">
    <h2 id="alerts-title">Your alerts</h2>
    <p class="hint">You hear about chats assigned to you, chats for your teams, and chats with no team. These choices are yours alone and apply in every workspace.</p>
    <form method="POST" action="{{ route('ai.inbox.alerts') }}">@csrf @method('PUT')
        <p><input type="hidden" name="email" value="0"><label><input type="checkbox" name="email" value="1" @checked($alerts['email'])> Email me when a visitor asks for a person or writes in a chat I answer</label></p>
        <p><input type="hidden" name="push" value="0"><label><input type="checkbox" name="push" value="1" @checked($alerts['push'])> Send push notifications to browsers I turn them on in</label></p>
        <button class="btn btn--secondary">Save alerts</button>
    </form>
    <div class="inbox-push" data-push data-key="{{ $vapid }}" data-subscribe="{{ route('ai.inbox.push.subscribe') }}" data-sw="{{ asset('inbox-sw.js') }}" data-csrf="{{ csrf_token() }}">
        <h3 class="cal-sub">This browser</h3>
        <p data-push-state class="hint">Checking whether this browser can show notifications…</p>
        <button type="button" class="btn" data-push-on hidden>Turn on notifications here</button>
        <button type="button" class="btn btn--secondary" data-push-off hidden>Turn off notifications here</button>
        <p class="hint">Notifications are on in {{ $devices }} {{ \Illuminate\Support\Str::plural('browser', $devices) }} for you. They need the site to open over HTTPS (or on localhost).</p>
    </div>
</section>

<section class="sheet cal-sheet" aria-labelledby="teams-title">
    <div class="cal-head"><h2 id="teams-title">Teams</h2>@if ($manage)<a class="btn btn--secondary btn--sm" href="#new-team">Add a team</a>@endif</div>
    <p class="hint">Visitors can pick a public team when they ask for a person. Alerts then go to that team's people. You can also move a chat to a team from the inbox.</p>
    @if ($teams->isEmpty())
        <p class="cal-empty">No teams yet. Without teams, every chat goes to everyone in the workspace.</p>
    @else
        <ul class="cal-list">
        @foreach ($teams as $t)
            @php($people = $members->whereIn('id', $t->member_ids)->pluck('name'))
            <li class="cal-row" id="team-row-{{ $t->id }}">
                <div class="cal-row__what">
                    @if ($manage)<a class="cal-row__title" href="#team-{{ $t->id }}">{{ $t->name }}</a>@else<span class="cal-row__title">{{ $t->name }}</span>@endif
                    <span class="hint">{{ $people->implode(', ') ?: '' }}</span>
                    @if ($people->isEmpty())<span class="error">Nobody is in it, so its chats go to everyone.</span>@endif
                </div>
                <span class="cal-tags"><span class="badge badge--plain">{{ $t->public ? 'Visitors can choose it' : 'Inbox only' }}</span></span>
                @if ($manage)
                    <div class="cal-row__do">
                        <a class="btn btn--secondary btn--sm" href="#team-{{ $t->id }}">Change<span class="sr-only"> {{ $t->name }}</span></a>
                        <form method="POST" action="{{ route('ai.inbox.teams.destroy', ['team' => $t->id, 'workspace' => $workspace->id]) }}" data-confirm="Its chats stay, and go to everyone from now on." data-confirm-title="Delete the {{ $t->name }} team?" data-confirm-ok-label="Delete team" data-confirm-danger>@csrf @method('DELETE')<button class="btn btn--ghost btn--sm">Delete<span class="sr-only"> {{ $t->name }}</span></button></form>
                    </div>
                @endif
            </li>
        @endforeach
        </ul>
    @endif
    @if (! $manage)<p class="hint">The workspace owner or an admin can change teams.</p>@endif
</section>
@if ($manage)
@php($wrong = $errors->hasAny(['name', 'members', 'members.*']) ? (string) old('team_id', 'new') : null)
<section class="sheet cal-sheet" id="new-team" data-job="Add a team" data-job-note="Such as Sales or Support" @if ($wrong === 'new') data-job-open @endif>
    <h2 data-job-hide>Add a team</h2>
    <x-needs :items="$teams->count() >= \App\Services\Ai\ChatTeams::MAX_TEAMS ? [['ok' => false, 'text' => 'There are '.$teams->count().' teams, the most there can be. Delete one first.']] : []" />
    @if ($wrong === 'new')<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('ai.inbox.teams.store', ['workspace' => $workspace->id]) }}">@csrf
        @include('ai.inbox._team-fields', ['team' => null])
        <div class="form-actions"><button class="btn">Add team</button></div>
    </form>
</section>
@foreach ($teams as $t)
<section class="sheet cal-sheet" id="team-{{ $t->id }}" data-job="{{ $t->name }}" data-job-note="Who is in this team" data-job-edit @if ($wrong === (string) $t->id) data-job-open @endif>
    <h2 data-job-hide>{{ $t->name }}</h2>
    @if ($wrong === (string) $t->id)<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('ai.inbox.teams.update', ['team' => $t->id, 'workspace' => $workspace->id]) }}">@csrf @method('PUT')
        <input type="hidden" name="team_id" value="{{ $t->id }}">
        @include('ai.inbox._team-fields', ['team' => $t])
        <div class="form-actions"><button class="btn">Save team</button></div>
    </form>
</section>
@endforeach
@endif
@endsection
