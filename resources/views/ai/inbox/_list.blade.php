<ul class="inbox__list">
@forelse ($list as $c)
@php($waiting = $c->status === 'open' && $c->mode === 'human' && $c->needs_person_at)
<li><a href="{{ route('ai.inbox.index', ['workspace' => $workspace->id, 'filter' => $filter, 'q' => $search, 'chat' => $c->id]) }}" @if (($chat->id ?? null) === $c->id) aria-current="true" @endif class="@if ($waiting) is-waiting @endif">
    <span class="inbox__row"><strong>{{ $c->visitor_name ?: ($c->visitor_email ?: 'Visitor') }}</strong>
        @if ($waiting)<span class="badge badge--warn">Waiting {{ \Illuminate\Support\Carbon::parse($c->needs_person_at)->diffForHumans(null, true, true) }}</span>
        @elseif ($c->status === 'closed')<span class="badge">Closed</span>
        @elseif ($c->mode === 'ai')<span class="badge badge--info">AI</span>
        @else<span class="badge badge--ok">Person</span>@endif
        @if ($c->unanswered ?? 0)<span class="inbox__count" title="Messages without a reply">{{ $c->unanswered }}</span>@endif
    </span>
    <span class="inbox__preview">@if ($c->preview){{ $c->preview->role === 'visitor' ? '' : ($c->preview->role === 'agent' ? 'Team: ' : ($c->preview->role === 'ai' ? 'AI: ' : '')) }}{{ \Illuminate\Support\Str::limit($c->preview->body, 80) }}@endif</span>
    <span class="hint">{{ $c->bot }}@if ($c->team_name ?? null) · {{ $c->team_name }}@endif · {{ \Illuminate\Support\Carbon::parse($c->last_message_at ?? $c->created_at)->diffForHumans() }}</span>
</a></li>
@empty
<li class="inbox__none">No chats match.</li>
@endforelse
</ul>
