@extends('layouts.admin', ['nav' => 'mcp'])
@section('title', 'Connect AI')
@section('content')
@php($ago = fn ($at) => \Illuminate\Support\Carbon::parse($at)->diffForHumans())
<div class="page-head"><div><h1>Connect AI</h1><p>Let your own AI app, such as Claude or Cursor, build and edit your sites and templates.</p></div></div>

<p class="mcp-rules">Whatever you connect only opens your own sites and templates, and only does what you ticked. Orders, inventory and wallet can be read at most. Everything stops when you change your password.</p>
<x-needs :items="$room" />
<section class="sheet cal-sheet" id="connect">
    <h2>Connect an app</h2>
    <p>Give your AI app this address. It opens a page here on which you log in and choose what it may do.</p>
    <div class="field"><label class="label" for="mcp-url">Server address</label>
        <div class="cal-feed-link"><input class="input" id="mcp-url" value="{{ $endpoint }}" readonly onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#mcp-url">Copy address</button></div></div>
    <details class="cal-more"><summary>Claude (web, desktop and phone)</summary>
        <p>Open Customize, then Connectors, and add a custom connector with the server address. Choose <strong>Connect</strong> and approve it on the page that opens.</p>
    </details>
    <details class="cal-more"><summary>Claude Code</summary>
        <textarea class="input mcp-code" id="mcp-claude-code" rows="2" readonly aria-label="Command for Claude Code">claude mcp add --transport http site-builder {{ $endpoint }}</textarea>
        <button type="button" class="btn btn--secondary" data-copy="#mcp-claude-code">Copy command</button>
        <p>Then type <code>/mcp</code> in Claude Code, choose site-builder and log in.</p>
    </details>
    <details class="cal-more"><summary>Cursor</summary>
        <p>In <code>~/.cursor/mcp.json</code>. Cursor then offers to log in:</p>
        <textarea class="input mcp-code" id="mcp-cursor" rows="7" readonly aria-label="Settings for Cursor">{{ json_encode(['mcpServers' => ['site-builder' => ['url' => $endpoint]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</textarea>
        <button type="button" class="btn btn--secondary" data-copy="#mcp-cursor">Copy settings</button>
    </details>
    <details class="cal-more"><summary>VS Code</summary>
        <p>In <code>.vscode/mcp.json</code> or your user settings for MCP. VS Code then asks you to log in:</p>
        <textarea class="input mcp-code" id="mcp-vscode" rows="8" readonly aria-label="Settings for VS Code">{{ json_encode(['servers' => ['site-builder' => ['type' => 'http', 'url' => $endpoint]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</textarea>
        <button type="button" class="btn btn--secondary" data-copy="#mcp-vscode">Copy settings</button>
    </details>
    <p class="hint">Then ask, for example: “Copy the boutique template, make it dark green, and start a new store with it.”</p>
</section>
@if ($apps->isNotEmpty())
<section class="sheet cal-sheet" id="apps">
    <h2>Connected apps</h2>
    @include('mcp.partials.access', ['rows' => $apps, 'title' => 'Remove this app?', 'confirm' => 'It stops working at once.'])
</section>
@endif
<section class="sheet cal-sheet" id="keys">
    <h2>Keys</h2>
    @if ($newKey)
        <div class="alert alert--ok" role="status"><div class="mcp-new">
            <p><strong>Your new key.</strong> Copy it now and keep it secret, like a password. It will not be shown again.</p>
            <div class="cal-feed-link"><input class="input" id="new-key" value="{{ $newKey }}" readonly aria-label="New key" onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#new-key">Copy key</button></div>
        </div></div>
    @endif
    <p class="hint">For an app that cannot log in, or for your own scripts. It sends the key as <code>Authorization: Bearer YOUR_KEY</code>. Never paste a key into a chat, and never put yours in a connector that others use too.</p>
    @includeWhen($keys->isNotEmpty(), 'mcp.partials.access', ['rows' => $keys, 'title' => 'Remove this key?', 'confirm' => 'Apps using it stop working at once.'])
    @if ($room === [])<details class="cal-more" @if($errors->any()) open @endif>
        <summary>New key</summary>
        <form method="POST" action="{{ route('mcp.keys.store') }}" class="cal-form">@csrf
            <div class="field"><label class="label" for="key-name">Name</label><input class="input" id="key-name" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="For example: Claude on my laptop">@error('name')<p class="error">{{ $message }}</p>@enderror</div>
            @include('mcp.partials.rights', ['scopes' => array_keys(\App\Services\Mcp\McpKeys::SCOPES), 'who' => 'The key'])
            <div class="form-actions"><button class="btn">Create key</button></div>
        </form>
    </details>@endif
</section>

<section class="sheet cal-sheet" id="templates">
    <h2>My templates</h2>
    @if ($templates->isEmpty())
        <p class="hint">None yet. Ask your AI app to copy a template from the gallery or to save one of your sites as a template. Only you can see them.</p>
    @else
        <p class="hint">Only you can see these. Your AI app can change them and use them for your sites.</p>
        <div class="ai-table-wrap mcp-table"><table class="ai-table">
            <thead><tr><th scope="col">Name</th><th scope="col">For</th><th scope="col">Changed</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
            @foreach ($templates as $t)
                <tr><th scope="row">{{ $t->name }}@if ($t->description !== '')<br><span class="hint">{{ $t->description }}</span>@endif</th>
                    <td>{{ $t->kind === 'ecommerce' ? 'Online stores' : 'Websites' }}</td><td>{{ $t->updated_at?->diffForHumans() }}</td>
                    <td><div class="mcp-actions"><a class="btn btn--secondary" href="{{ route('mcp.templates.preview', $t->id) }}">Preview</a>
                        <form method="POST" action="{{ route('mcp.templates.destroy', $t->id) }}" data-confirm-title="Delete this template?" data-confirm="Delete this template for good? Sites made with it stay as they are.">@csrf @method('DELETE')<button class="btn btn--ghost">Delete</button></form></div></td></tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</section>

@if ($activity->isNotEmpty())
<section class="sheet cal-sheet" id="activity">
    <h2>Last used</h2>
    <p class="hint">What your apps and keys were used for. If you do not recognise something, remove the app or key.</p>
    <div class="ai-table-wrap mcp-table"><table class="ai-table">
        <thead><tr><th scope="col">When</th><th scope="col">App or key</th><th scope="col">Tool</th><th scope="col">Site</th><th scope="col">Result</th><th scope="col">From</th></tr></thead>
        <tbody>
        @foreach ($activity as $a)
            <tr><td>{{ $ago($a->created_at) }}</td><td>{{ $a->key_name }}</td><td><code>{{ $a->tool }}</code></td><td>{{ $a->site_id ? ($siteNames[$a->site_id] ?? 'A site you no longer manage') : '' }}</td><td>{{ $a->ok ? 'Done' : 'Refused' }}</td><td>{{ $a->ip }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@endif
@endsection
