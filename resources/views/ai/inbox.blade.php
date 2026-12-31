@extends('layouts.admin', ['nav' => 'ai-inbox'])
@section('title', 'Chat inbox')
@section('content')
<div class="page-head"><div><h1>Chat inbox</h1><p>Chats from your website chatbots. The AI answers first; anything it cannot answer, or where the visitor asks for a person, waits here for your team.</p></div>
<div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('ai.inbox.settings', ['workspace' => $workspace->id]) }}">Teams &amp; alerts</a>
@if ($workspaces->count() > 1)
<form method="GET" action="{{ route('ai.inbox.index') }}"><label class="sr-only" for="inbox-workspace">Workspace</label><select class="input" id="inbox-workspace" name="workspace" data-autosubmit>@foreach ($workspaces as $w)<option value="{{ $w->id }}" @selected($w->id === $workspace->id)>{{ $w->name }}</option>@endforeach</select></form>
@endif
</div></div>

<div class="inbox @if ($chat) inbox--open @endif" data-inbox
    data-list-url="{{ route('ai.inbox.list', ['workspace' => $workspace->id, 'filter' => $filter, 'q' => $search, 'chat' => $chat?->id]) }}"
    @if ($chat) data-poll-url="{{ route('ai.inbox.poll', $chat->id) }}" data-last="{{ (int) $messages->max('id') }}" @endif>
    <aside class="inbox__side" aria-label="Chats">
        <form method="GET" action="{{ route('ai.inbox.index') }}" class="inbox__search" role="search">
            <input type="hidden" name="workspace" value="{{ $workspace->id }}"><input type="hidden" name="filter" value="{{ $filter }}">
            <label class="sr-only" for="inbox-q">Search chats</label><input class="input" id="inbox-q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search name, email or message">
        </form>
        <nav class="inbox__filters" aria-label="Filter chats">
            @foreach (\App\Http\Controllers\AiInboxController::FILTERS as $key => $label)
            <a href="{{ route('ai.inbox.index', ['workspace' => $workspace->id, 'filter' => $key, 'q' => $search]) }}" @if ($filter === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div data-inbox-list>@include('ai.inbox._list')</div>
    </aside>

    <section class="inbox__chat" aria-label="Conversation">
        @if ($chat)
        <a class="inbox__back" href="{{ route('ai.inbox.index', ['workspace' => $workspace->id, 'filter' => $filter, 'q' => $search]) }}">← All chats</a>
        <header class="inbox__head">
            <div><h2>{{ $chat->visitor_name ?: ($chat->visitor_email ?: 'Visitor') }}</h2><p class="hint">{{ $bot }} · started {{ \Illuminate\Support\Carbon::parse($chat->created_at)->diffForHumans() }}</p></div>
            <div data-inbox-state>@include('ai.inbox._state', ['chat' => $chat, 'members' => $members, 'teams' => $teams])</div>
        </header>
        <div class="inbox__messages" data-inbox-messages role="log" aria-live="polite">@include('ai.inbox._messages')</div>
        <p class="inbox__typing" data-inbox-typing @if (! $typing) hidden @endif>The AI is writing a reply…</p>
        <p class="inbox__presence" data-inbox-presence role="status" @if (! $presence) hidden @endif>{{ $presence }}</p>
        @if ($canBook)<form method="POST" action="{{ route('ai.inbox.booking', $chat->id) }}" id="inbox-booking" hidden>@csrf</form>@endif
        <form method="POST" action="{{ route('ai.inbox.reply', $chat->id) }}" class="inbox__reply" data-inbox-reply data-unchecked>@csrf
            <label class="sr-only" for="inbox-reply">Your reply</label>
            <textarea class="input" id="inbox-reply" name="text" rows="3" maxlength="5000" required placeholder="Write a reply…"></textarea>
            <div><button class="btn">Send</button>@if ($canBook)<button class="btn btn--secondary" type="submit" form="inbox-booking">Send booking link</button>@endif<span class="hint" data-inbox-error role="status">@if ($chat->mode === 'ai') Replying takes the chat over from the AI. @endif</span></div>
        </form>
        @else
        <div class="inbox__empty"><x-icon name="chat" /><p>{{ $list->isEmpty() ? 'No chats here yet. They appear when visitors write to your website chatbot.' : 'Choose a chat to read it and reply.' }}</p></div>
        @endif
    </section>

    @if ($chat)
    <aside class="inbox__info" aria-label="Visitor">
        <h3>Visitor</h3>
        <dl>
            <dt>Name</dt><dd>{{ $chat->visitor_name ?: '—' }}</dd>
            <dt>Email</dt><dd>@if ($chat->visitor_email)<a href="mailto:{{ $chat->visitor_email }}">{{ $chat->visitor_email }}</a>@else — @endif</dd>
            @if ($chat->visitor_phone)<dt>Phone</dt><dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $chat->visitor_phone) }}">{{ $chat->visitor_phone }}</a></dd>@endif
            @foreach (json_decode($chat->visitor_fields ?? '[]', true) ?: [] as $question => $answer)<dt>{{ $question }}</dt><dd>{{ $answer }}</dd>@endforeach
            <dt>Page</dt><dd>@if ($chat->page_url)<span class="inbox__url">{{ $chat->page_url }}</span>@else — @endif</dd>
            <dt>Website</dt><dd>{{ $chat->origin }}</dd>
            <dt>Team</dt><dd>{{ $teams->firstWhere('id', $chat->team_id)?->name ?? '—' }}</dd>
            <dt>AI cost</dt><dd>{{ $aiCost['replies'] }} {{ \Illuminate\Support\Str::plural('reply', $aiCost['replies']) }} · {{ $aiCost['credits'] }} credits</dd>
        </dl>
        <form method="POST" action="{{ route('ai.inbox.destroy', $chat->id) }}" data-confirm="All its messages, and what the visitor filled in, are erased and can’t be brought back." data-confirm-title="Delete this chat?" data-confirm-ok-label="Delete chat" data-confirm-danger>@csrf @method('DELETE')<button class="btn btn--secondary">Delete chat</button></form>
        <p class="hint">Chats are deleted automatically {{ config('ai_widget.chat_retention_days') }} days after the last message.</p>
    </aside>
    @endif
</div>
@endsection
