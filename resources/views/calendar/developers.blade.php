@extends('layouts.admin', ['nav' => 'calendar'])
@section('title', 'API & webhooks')
@section('content')
<div class="page-head"><div><h1>Calendar &amp; bookings</h1><p>Connect your own apps: book and read meetings with an API key, and get told about changes by webhook.</p></div></div>
@include('calendar.partials.nav', ['tab' => 'developers'])

@if (! $enabled)
    <div class="alert" role="note">The booking API and webhooks are not part of your plan. Existing keys and webhooks stay paused until the plan includes them.</div>
@endif

<x-pages :of="['keys' => 'API keys', 'webhooks' => 'Webhooks', 'deliveries' => 'Recent deliveries']" />
<section data-page="keys" class="sheet cal-sheet" id="api-keys">
    <h2>API keys</h2>
    @if ($newKey)
        <div class="alert alert--ok" role="status">
            <p><strong>Your new key.</strong> Copy it now and keep it secret. It will not be shown again.</p>
            <div class="cal-feed-link"><input class="input" id="new-key" value="{{ $newKey }}" readonly aria-label="New API key" onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#new-key">Copy key</button></div>
        </div>
    @endif
    <p class="hint">Send the key as <code>Authorization: Bearer &lt;key&gt;</code> to <code class="cal-wrap">{{ url('/api/v1') }}</code>. Each key can make {{ \App\Services\Calendar\ApiKeys::PER_MINUTE }} requests a minute. A key acts as the person who made it and stops working if they stop managing this workspace.</p>
    @if ($keys->isNotEmpty())
    <div class="ai-table-wrap"><table class="ai-table">
        <thead><tr><th scope="col">Name</th><th scope="col">Key starts with</th><th scope="col">Rights</th><th scope="col">Last used</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
        <tbody>
        @foreach ($keys as $k)
            <tr><th scope="row">{{ $k->name }}</th><td><code>{{ $k->prefix }}_…</code></td>
                <td>{{ collect(json_decode($k->scopes, true))->map(fn ($s) => $scopes[$s] ?? $s)->implode(', ') }}</td>
                <td>{{ $k->last_used_at ? \Illuminate\Support\Carbon::parse($k->last_used_at)->diffForHumans() : 'Never' }}</td>
                <td><form method="POST" action="{{ route('calendar.developers.keys.destroy', ['id' => $k->id, 'workspace' => $workspace->id]) }}" data-confirm="Apps that use &quot;{{ $k->name }}&quot; stop working at once. A revoked key can't be switched on again." data-confirm-title="Revoke this key?" data-confirm-danger data-confirm-ok-label="Revoke key">@csrf @method('DELETE')<button class="btn btn--ghost">Revoke</button></form></td></tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
    @if ($enabled)
    <div class="cal-hook__actions"><a class="btn btn--secondary" href="#add-key">New API key</a></div>
    <div id="add-key" data-job="New API key" data-job-note="For your own app or website" data-then="You see the key once. Copy it and keep it secret|Your app can use it straight away" @if ($errors->has('scopes') || $errors->has('name')) data-job-open @endif>
        @if ($keys->count() >= \App\Services\Calendar\ApiKeys::MAX_KEYS)<x-needs :items="[['ok' => false, 'text' => 'There are '.$keys->count().' keys in use, the most there can be. Revoke one you no longer use.', 'fix' => ['See your keys', '#api-keys']]]" />@endif
        <form method="POST" action="{{ route('calendar.developers.keys.store', ['workspace' => $workspace->id]) }}" class="cal-form">@csrf
            <div class="field"><label class="label" for="key-name">Name</label><input class="input" id="key-name" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="For example: Website booking form" data-miss="Name the app that will use it"></div>
            <fieldset class="cal-fieldset" data-need-one="Choose at least one right for this key"><legend class="label">Rights</legend>
                @foreach ($scopes as $s => $label)
                    <label class="check"><input type="checkbox" data-say="{{ $label }}" name="scopes[]" value="{{ $s }}" @checked(in_array($s, old('scopes', ['event_types:read', 'bookings:read']), true))> {{ $label }} <code>{{ $s }}</code></label>
                @endforeach
            </fieldset>
            <div class="form-actions"><button class="btn">Create key</button></div>
        </form>
    </div>
    @endif
</section>

<section data-page="webhooks" class="sheet cal-sheet" id="webhooks">
    <h2>Webhooks</h2>
    <p class="hint">We send a signed POST to your address when a booking changes. Check the <code>X-Signature</code> header: <code>t=&lt;unix time&gt;,v1=&lt;HMAC-SHA256 of "time.body" with your signing secret&gt;</code>, and refuse times more than 5 minutes old. Failed sends are tried again after 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours. Then the webhook is switched off and the owner gets an email.</p>
    @foreach ($endpoints as $e)
        <div class="cal-hook">
            <div class="cal-head">
                <strong class="cal-wrap">{{ $e->url }}</strong>
                <span @class(['badge', 'badge--ok' => $e->active, 'badge--bad' => ! $e->active && $e->disabled_reason && ! str_starts_with($e->disabled_reason, 'Switched off by')])>{{ $e->active ? 'On' : 'Off' }}</span>
            </div>
            <p class="hint">{{ collect(json_decode($e->events, true))->implode(', ') }}@if ($e->last_success_at) · last delivered {{ \Illuminate\Support\Carbon::parse($e->last_success_at)->diffForHumans() }}@endif</p>
            @if (! $e->active && $e->disabled_reason)<p class="hint">{{ $e->disabled_reason }}</p>@endif
            @if ($newSecret && (int) $newSecret['id'] === (int) $e->id)
                <div class="alert alert--ok" role="status"><p><strong>Signing secret.</strong> Copy it now. It will not be shown again.</p>
                    <div class="cal-feed-link"><input class="input" id="new-secret" value="{{ $newSecret['secret'] }}" readonly aria-label="Signing secret" onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#new-secret">Copy secret</button></div></div>
            @endif
            <div class="cal-hook__actions">
                <form method="POST" action="{{ route('calendar.developers.webhooks.toggle', ['id' => $e->id, 'workspace' => $workspace->id]) }}">@csrf @method('PATCH')<input type="hidden" name="active" value="{{ $e->active ? 0 : 1 }}"><button class="btn btn--secondary" @disabled(! $e->active && ! $enabled)>{{ $e->active ? 'Switch off' : 'Switch on' }}</button></form>
                @if ($enabled)<form method="POST" action="{{ route('calendar.developers.webhooks.ping', ['id' => $e->id, 'workspace' => $workspace->id]) }}">@csrf<button class="btn btn--secondary">Send test event</button></form>@endif
                <form method="POST" action="{{ route('calendar.developers.webhooks.secret', ['id' => $e->id, 'workspace' => $workspace->id]) }}" data-confirm="The old secret stops working now. Your app refuses our messages until you give it the new one." data-confirm-title="Make a new signing secret?" data-confirm-danger data-confirm-ok-label="Make a new secret">@csrf<button class="btn btn--ghost">New secret</button></form>
                <form method="POST" action="{{ route('calendar.developers.webhooks.destroy', ['id' => $e->id, 'workspace' => $workspace->id]) }}" data-confirm="{{ $e->url }} is not told about bookings any more. Messages still waiting are dropped." data-confirm-title="Remove this webhook?" data-confirm-danger data-confirm-ok-label="Remove webhook">@csrf @method('DELETE')<button class="btn btn--ghost">Remove</button></form>
            </div>
        </div>
    @endforeach
    @if ($enabled)
    <div class="cal-hook__actions"><a class="btn btn--secondary" href="#add-webhook">Add a webhook</a></div>
    <div id="add-webhook" data-job="Add a webhook" data-job-note="We tell your app when a booking changes" data-then="You see the signing secret once. Copy it|Then send a test event to see that it arrives" @if ($errors->has('url') || $errors->has('events')) data-job-open @endif>
        @if ($endpoints->count() >= \App\Services\Calendar\Webhooks::MAX_ENDPOINTS)<x-needs :items="[['ok' => false, 'text' => 'There are '.$endpoints->count().' webhooks, the most there can be. Remove one you no longer use.', 'fix' => ['See your webhooks', '#webhooks']]]" />@endif
        <form method="POST" action="{{ route('calendar.developers.webhooks.store', ['workspace' => $workspace->id]) }}" class="cal-form">@csrf
            <div class="field"><label class="label" for="hook-url">Address</label><input class="input" id="hook-url" name="url" type="url" maxlength="500" required value="{{ old('url') }}" placeholder="https://example.com/hooks/bookings" pattern="https://.+\..+" data-miss="Where should we send them?" data-wrong="A full public address that starts with https://">
                <p class="hint">Must start with https:// and be reachable on the public internet. Redirects are not followed.</p></div>
            <fieldset class="cal-fieldset" data-need-one="Choose at least one event"><legend class="label">Events</legend>
                @foreach ($events as $ev => $label)
                    <label class="check"><input type="checkbox" data-say="{{ $label }}" name="events[]" value="{{ $ev }}" @checked(in_array($ev, old('events', array_keys($events)), true))> <code>{{ $ev }}</code> {{ $label }}</label>
                @endforeach
            </fieldset>
            <div class="form-actions"><button class="btn">Add webhook</button></div>
        </form>
    </div>
    @endif
</section>

@if ($recent->isNotEmpty())
<section data-page="deliveries" class="sheet cal-sheet">
    <h2>Recent deliveries</h2>
    <div class="ai-table-wrap"><table class="ai-table">
        <thead><tr><th scope="col">When</th><th scope="col">Event</th><th scope="col">Address</th><th scope="col">Result</th></tr></thead>
        <tbody>
        @foreach ($recent as $d)
            <tr><td>{{ \Illuminate\Support\Carbon::parse($d->created_at)->diffForHumans() }}</td><td><code>{{ $d->event }}</code></td>
                <td class="cal-wrap">{{ \Illuminate\Support\Str::limit($endpoints->firstWhere('id', $d->endpoint_id)?->url, 50) }}</td>
                <td>@if ($d->delivered_at) Delivered{{ $d->last_status ? ' ('.$d->last_status.')' : '' }}
                    @elseif ($d->gave_up_at) Not delivered: {{ $d->last_error }}
                    @elseif ($d->attempts) Failed {{ $d->attempts }}×, trying again {{ \Illuminate\Support\Carbon::parse($d->next_attempt_at)->diffForHumans() }}: {{ $d->last_error }}
                    @else Waiting to send @endif</td></tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@endif
@endsection
