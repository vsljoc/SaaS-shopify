@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'connections'])

@section('title', 'Booking & chat')

@section('content')
@php($chosen = array_map('intval', old('_sent') ? (array) old('pages', []) : $links->keys()->all()))
@php($buttonPage = (int) (old('_sent') ? old('button_page') : ($button->booking_page_id ?? 0)))
@php($side = old('button_side', $button->button_side ?? $any->button_side ?? 'left'))
<div class="page-head"><div><h1>Booking &amp; chat</h1><p>Let visitors of {{ $site->store_name }} book a time and chat with you. Changes show on the live site straight away; there is nothing to publish.</p></div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif

@tool('calendar')
<section class="sheet cal-sheet">
    <h2>Booking pages</h2>
    @if ($pages->isEmpty())
        <p class="hint">You have no booking page yet. Set your hours, create a meeting type and a booking page, then come back here.</p>
        <p><a class="btn btn--secondary" href="{{ route('calendar.pages.index') }}#new-page">Create a booking page</a></p>
    @else
    <form method="POST" action="{{ route('sites.connections.update', $site->id) }}" data-dirty-guard>@csrf @method('PUT')
        <input type="hidden" name="_sent" value="1">
        <fieldset class="cal-fieldset">
            <legend class="label">Booking pages of this site</legend>
            @foreach ($pages as $p)
                <label class="check"><input type="checkbox" name="pages[]" value="{{ $p->id }}" @checked(in_array((int) $p->id, $chosen, true))> <span>{{ $p->title }}
                    <span class="hint">{{ $p->workspace_name === null ? '· connected by a colleague' : ($p->workspace_name === '' ? '' : '· '.$p->workspace_name) }}{{ $p->is_active ? '' : ' · off' }}</span></span></label>
            @endforeach
            <span class="hint">The Booking section lists the meeting types of the ticked pages. Add it to any page under Design.</span>
        </fieldset>
        <div class="field-row cal-hours-pick">
            <div class="field"><label class="label" for="cn-button">Floating button opens</label>
                <select class="select" id="cn-button" name="button_page" data-among="pages[]" data-wrong="Tick this booking page above as well, or the button would open nothing"><option value="">No floating button</option>
                    @foreach ($pages as $p)<option value="{{ $p->id }}" @selected((int) $p->id === $buttonPage)>{{ $p->title }}</option>@endforeach
                </select></div>
            <div class="field"><label class="label" for="cn-label">Button text</label><input class="input" id="cn-label" name="button_label" maxlength="24" value="{{ old('button_label', $button->button_label ?? $any->button_label ?? \App\Services\SiteConnections::DEFAULT_LABEL) }}" placeholder="{{ \App\Services\SiteConnections::DEFAULT_LABEL }}"></div>
            <div class="field"><label class="label" for="cn-side">Button place</label>
                <select class="select" id="cn-side" name="button_side">@foreach (\App\Services\SiteConnections::SIDES as $key => $label)<option value="{{ $key }}" @selected($side === $key)>{{ $label }}</option>@endforeach</select></div>
        </div>
        <div class="form-actions"><button class="btn">Save booking</button><span class="hint" data-save-state></span></div>
    </form>
    @endif
</section>
@endtool

@tool('ai.chatbot')
<section class="sheet cal-sheet">
    <h2>Chatbot</h2>
    @if ($chat)
        @php($editable = $assistants->contains('id', $chat->assistant_id))
        <div class="cal-row"><div class="cal-row__what">
            <strong>{{ $chat->name }}</strong>
            <span class="hint">Assistant: {{ $chat->assistant }} · {{ $chat->position === 'left' ? 'Bottom left' : 'Bottom right' }}</span>
            @if (! $chat->live)<span class="hint">{{ $chat->enabled ? 'Visitors do not see it yet: the assistant needs to be active with published knowledge.' : 'Paused. Enable it in the chatbot settings to show it.' }}</span>@endif
        </div><span @class(['badge', 'badge--ok' => $chat->live])>{{ $chat->live ? 'On the site' : 'Not showing' }}</span></div>
        <div class="cal-feed-apps">
            @if ($editable)<a class="btn btn--secondary" href="{{ route('ai.deployments.index', $chat->assistant_id) }}">Chatbot settings and hours</a>@endif
            <form method="POST" action="{{ route('sites.connections.chat.destroy', $site->id) }}" data-confirm="Visitors of {{ $site->store_name }} no longer see it. It is paused, and its settings and chats are kept." data-confirm-title="Take the chatbot off this site?" data-confirm-ok-label="Take off">@csrf @method('DELETE')<button class="btn btn--ghost">Take off this site</button></form>
        </div>
    @elseif ($assistants->isEmpty())
        <p class="hint">You have no AI assistant yet. Create one, teach it about your business, then choose this site in its deployment settings.</p>
        <p><a class="btn btn--secondary" href="{{ route('ai.assistants.index') }}">Go to AI assistants</a></p>
    @else
        <p class="hint">No chatbot on this site. Open an assistant's deployments and choose {{ $site->store_name }} under "Show it on". There is no script to copy.</p>
        <div class="cal-feed-apps">@foreach ($assistants as $a)<a class="btn btn--secondary" href="{{ route('ai.deployments.index', $a->id) }}">{{ $a->name }}</a>@endforeach</div>
    @endif
</section>
@endtool
@endsection
