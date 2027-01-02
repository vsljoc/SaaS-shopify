@extends('layouts.admin', ['nav' => 'connect'])
@section('title', 'Connect')
@section('content')
<div class="page-head"><div><h1>Connect</h1><p>Choose which chatbot, booking page and site work together. Visitors see a change straight away.</p></div></div>
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif

@tool('ai.chatbot')
<section class="sheet cal-sheet" aria-labelledby="c-chat">
    <h2 id="c-chat">Chatbots</h2>
    @forelse ($chatbots as $c)
        @php($mine = $pages->where('workspace_id', $c->workspace_id))
        @php($outside = $c->tenant_id === null && $c->origin !== \App\Services\Ai\WidgetDeployments::PAGES_ONLY && $c->verified_at !== null)
        <form class="connect-row" id="chatbot-{{ $c->id }}" method="POST" action="{{ route('connect.chatbot', $c->id) }}" data-dirty-guard>@csrf @method('PUT')
            <div class="connect-row__what"><strong>{{ $c->name }}</strong> <span @class(['badge', 'badge--ok' => $c->enabled])>{{ $c->enabled ? 'On' : 'Off' }}</span>
                <a class="link" href="{{ route('ai.deployments.index', $c->assistant_id) }}">Settings</a></div>
            <div class="field"><label class="label" for="s-{{ $c->id }}">Shows on the site</label>
                <select class="select" id="s-{{ $c->id }}" name="site"><option value="">{{ $outside ? $c->origin : 'No site' }}</option>
                    @foreach ($sites as $s)<option value="{{ $s->id }}" @selected((string) $s->id === (string) $c->tenant_id)>{{ $s->store_name }}</option>@endforeach</select></div>
            @if ($mine->isNotEmpty())
            <fieldset class="cal-fieldset"><legend class="label">Shows on the booking pages</legend>
                @foreach ($mine as $p)<label class="check"><input type="checkbox" name="pages[]" value="{{ $p->id }}" @checked($p->chat_deployment_id === $c->id)> <span>{{ $p->title }}</span></label>@endforeach</fieldset>
            <div class="field"><label class="label" for="b-{{ $c->id }}">Sends people to book at</label>
                <select class="select" id="b-{{ $c->id }}" name="booking"><option value="">Nowhere</option>
                    @foreach ($mine as $p)<option value="page:{{ $p->id }}" @selected((int) $c->booking_page_id === (int) $p->id && ! $c->booking_event_type_id)>{{ $p->title }}</option>
                        @if ((int) $c->booking_page_id === (int) $p->id && $c->booking_event_type_id)<option value="type:{{ $p->id }}:{{ $c->booking_event_type_id }}" selected>{{ $p->title }}, one meeting type</option>@endif
                    @endforeach</select></div>
            @endif
            <div class="form-actions"><button class="btn btn--secondary">Save</button><span class="hint" data-save-state></span></div>
        </form>
    @empty
        <p class="cal-empty">No chatbot yet. <a class="link" href="{{ $assistants->count() === 1 ? route('ai.deployments.index', $assistants->first()->id) : route('ai.assistants.index') }}">Make your first one</a>.</p>
    @endforelse
</section>
@endtool

@tool('calendar')
<section class="sheet cal-sheet" aria-labelledby="c-page">
    <h2 id="c-page">Booking pages</h2>
    @forelse ($pages as $p)
        @php($shown = collect($on[$p->id] ?? [])->pluck('id')->all())
        <form class="connect-row" id="page-{{ $p->id }}" method="POST" action="{{ route('connect.page', $p->id) }}" data-dirty-guard>@csrf @method('PUT')
            <div class="connect-row__what"><strong>{{ $p->title }}</strong> <span @class(['badge', 'badge--ok' => $p->is_active])>{{ $p->is_active ? 'On' : 'Off' }}</span>
                <a class="link" href="{{ \App\Services\Calendar\OwnAddress::link($p, 'book.page', $p->slug) }}" target="_blank" rel="noopener">Open</a></div>
            @if ($sites->isEmpty())
                <p class="hint">You have no site here yet. Share the address of the page, or put it on any website.</p>
            @else
            <fieldset class="cal-fieldset"><legend class="label">Visitors can book on</legend>
                @foreach ($sites as $s)<label class="check"><input type="checkbox" name="sites[]" value="{{ $s->id }}" @checked(in_array((string) $s->id, $shown, true))> <span>{{ $s->store_name }}</span></label>@endforeach</fieldset>
            <div class="form-actions"><button class="btn btn--secondary">Save</button><span class="hint" data-save-state></span></div>
            @endif
        </form>
    @empty
        <p class="cal-empty">No booking page yet. <a class="link" href="{{ route('calendar.pages.index') }}#new-page">Make your first one</a>.</p>
    @endforelse
</section>
@endtool
@endsection
