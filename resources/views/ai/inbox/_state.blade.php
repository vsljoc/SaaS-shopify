<div class="inbox__actions">
    @if ($chat->status === 'closed')<span class="badge">Closed</span>
    @elseif ($chat->mode === 'ai')<span class="badge badge--info">The AI is answering</span>
    @elseif ($chat->needs_person_at)<span class="badge badge--warn">Waiting for a person</span>
    @else<span class="badge badge--ok">A person is answering</span>@endif

    <form method="POST" action="{{ route('ai.inbox.assign', $chat->id) }}">@csrf
        <label class="sr-only" for="assign-{{ $chat->id }}">Assigned to</label>
        <select class="input" id="assign-{{ $chat->id }}" name="user_id" data-inbox-autosubmit>
            <option value="">Unassigned</option>
            @foreach ($members as $m)<option value="{{ $m->id }}" @selected((int) $chat->assigned_user_id === (int) $m->id)>{{ $m->name }}</option>@endforeach
        </select>
    </form>
    @if (($teams ?? collect())->isNotEmpty())
    <form method="POST" action="{{ route('ai.inbox.team', $chat->id) }}">@csrf
        <label class="sr-only" for="team-{{ $chat->id }}">Team</label>
        <select class="input" id="team-{{ $chat->id }}" name="team_id" data-inbox-autosubmit>
            <option value="">No team</option>
            @foreach ($teams as $t)<option value="{{ $t->id }}" @selected($chat->team_id === $t->id)>{{ $t->name }}</option>@endforeach
        </select>
    </form>
    @endif
    @if ($chat->status === 'open')
        <form method="POST" action="{{ route('ai.inbox.mode', $chat->id) }}">@csrf
            @if ($chat->mode === 'ai')<input type="hidden" name="mode" value="human"><button class="btn btn--secondary">Take over</button>
            @else<input type="hidden" name="mode" value="ai"><button class="btn btn--secondary">Hand back to AI</button>@endif
        </form>
        <form method="POST" action="{{ route('ai.inbox.status', $chat->id) }}">@csrf<input type="hidden" name="status" value="closed"><button class="btn btn--secondary">Close</button></form>
    @else
        <form method="POST" action="{{ route('ai.inbox.status', $chat->id) }}">@csrf<input type="hidden" name="status" value="open"><button class="btn btn--secondary">Open again</button></form>
    @endif
</div>
