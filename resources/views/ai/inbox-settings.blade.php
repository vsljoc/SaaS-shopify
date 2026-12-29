@extends('layouts.admin', ['nav' => 'ai-inbox'])
@section('title', 'Teams & alerts')
@section('content')
<div class="page-head"><div><a href="{{ route('ai.inbox.index', ['workspace' => $workspace->id]) }}">← Chat inbox</a><h1>Teams &amp; alerts</h1><p>Group people into teams such as Sales or Support, and choose how you hear about new chats.</p></div>
@if ($workspaces->count() > 1)
<form method="GET"><label class="sr-only" for="set-ws">Workspace</label><select class="input" id="set-ws" name="workspace" data-autosubmit>@foreach ($workspaces as $w)<option value="{{ $w->id }}" @selected($w->id === $workspace->id)>{{ $w->name }}</option>@endforeach</select></form>
@endif
</div>
@if (session('status'))<div class="alert alert--ok" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif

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
    <h2 id="teams-title">Teams</h2>
    <p class="hint">Visitors can pick a public team when they ask for a person. Alerts then go to that team's people; if a team has nobody in it, everyone is told, so no chat is missed. You can also move a chat to a team from the inbox.</p>
    @forelse ($teams as $t)
        <details class="ai-setting-card" @if ($errors->any() && old('team_id') === $t->id) open @endif>
            <summary><strong>{{ $t->name }}</strong> · {{ count($t->member_ids) }} {{ \Illuminate\Support\Str::plural('person', count($t->member_ids)) }} · {{ $t->public ? 'Visitors can choose it' : 'Inbox only' }}</summary>
            @if ($manage)
                <form method="POST" action="{{ route('ai.inbox.teams.update', ['team' => $t->id, 'workspace' => $workspace->id]) }}">@csrf @method('PUT')
                    <input type="hidden" name="team_id" value="{{ $t->id }}">
                    @include('ai.inbox._team-fields', ['team' => $t])
                    <button class="btn btn--secondary">Save team</button>
                </form>
                <form method="POST" action="{{ route('ai.inbox.teams.destroy', ['team' => $t->id, 'workspace' => $workspace->id]) }}" data-confirm="Delete the {{ $t->name }} team? Its chats will go to everyone.">@csrf @method('DELETE')<button class="btn btn--secondary">Delete team</button></form>
            @else
                <p>{{ $members->whereIn('id', $t->member_ids)->pluck('name')->implode(', ') ?: 'Nobody yet' }}</p>
            @endif
        </details>
    @empty
        <p class="hint">No teams yet. Without teams, every chat goes to everyone in the workspace.</p>
    @endforelse
    @if ($manage)
        <details class="ai-setting-card" @if ($teams->isEmpty()) open @endif>
            <summary>Add a team</summary>
            <form method="POST" action="{{ route('ai.inbox.teams.store', ['workspace' => $workspace->id]) }}">@csrf
                @include('ai.inbox._team-fields', ['team' => null])
                <button class="btn">Add team</button>
            </form>
        </details>
    @else
        <p class="hint">The workspace owner or an admin can change teams.</p>
    @endif
</section>
@endsection
