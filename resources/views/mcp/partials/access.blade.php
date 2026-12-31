{{-- Connected apps or keys. @include('mcp.partials.access', ['rows' => ..., 'title' => question before removing, 'confirm' => what then happens]) --}}
<div class="ai-table-wrap mcp-table"><table class="ai-table">
    <thead><tr><th scope="col">Name</th><th scope="col">May</th><th scope="col">Sites</th><th scope="col">Works until</th><th scope="col">Last used</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
    <tbody>
    @foreach ($rows as $k)
        <tr><th scope="row">{{ $k->name }}<br>@if ($k->prefix)<code>{{ $k->prefix }}_…</code>@else<span class="hint">{{ str_starts_with($k->client_id, 'https://') ? parse_url($k->client_id, PHP_URL_HOST) : 'Name given by the app' }}</span>@endif</th>
            <td>{{ collect($k->scopes)->map(fn ($s) => \App\Services\Mcp\McpKeys::SCOPES[$s][0] ?? $s)->implode(', ') }}</td>
            <td>{{ $k->site_ids === null ? 'All' : (collect($k->site_ids)->map(fn ($id) => $siteNames[$id] ?? null)->filter()->implode(', ') ?: 'None left') }}</td>
            <td>@if ($k->stopped)<span class="badge badge--bad">{{ $k->stopped }}</span>@else{{ \Illuminate\Support\Carbon::parse($k->expires_at)->format('j M Y') }}@endif</td>
            <td>{{ $k->last_used_at ? \Illuminate\Support\Carbon::parse($k->last_used_at)->diffForHumans() : 'Never' }}@if ($k->last_used_ip)<br><span class="hint">{{ $k->last_used_ip }}</span>@endif</td>
            <td><form method="POST" action="{{ route('mcp.keys.destroy', $k->id) }}" data-confirm-title="{{ $title }}" data-confirm="{{ $confirm }}">@csrf @method('DELETE')<button class="btn btn--ghost">Remove</button></form></td></tr>
    @endforeach
    </tbody>
</table></div>
