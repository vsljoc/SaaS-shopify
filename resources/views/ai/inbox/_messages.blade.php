@foreach ($messages as $m)
<article class="inbox-msg inbox-msg--{{ $m->role }}">
    <small>{{ match ($m->role) { 'visitor' => 'Visitor', 'ai' => 'AI assistant', 'agent' => $names[$m->user_id] ?? 'Team member', default => 'Automatic message' } }} · {{ \Illuminate\Support\Carbon::parse($m->created_at)->format('j M, H:i') }}</small>
    <p>{{ $m->body }}</p>
    @if (($m->action ?? null) === 'booking')<p class="hint">Shown to the visitor with a “Choose a time” button.</p>@endif
    @php($sources = json_decode($m->citations ?? '[]', true) ?: [])
    @if ($sources)<p class="hint">Sources: {{ collect($sources)->pluck('title')->unique()->implode(', ') }}</p>@endif
</article>
@endforeach
