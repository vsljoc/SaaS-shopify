@extends('layouts.admin', ['console' => true, 'nav' => 'editor-ai'])
@section('title', 'AI providers & credits')
@section('content')
@php($credit = fn ($value) => \App\Services\Ai\AiCredits::display((int) $value))
<div class="page-head"><div><h1>AI providers &amp; credits</h1><p>Manage provider keys, model routing, token prices and customer credits.</p></div>@tool('credits') <a class="btn btn--secondary" href="{{ route('ai.usage') }}">Usage history</a> @endtool </div>
@if(session('status'))<div class="alert" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<nav class="ai-section-nav" aria-label="AI settings"><a href="#providers">Provider keys</a><a href="#models">Models &amp; routing</a><a href="#pricing">Individual pricing</a><a href="#credits">Credits</a><a href="#audit">Audit</a></nav>
@if($legacy)<section class="sheet ai-settings"><h2>Existing editor key</h2><p>Import the encrypted key without displaying it. The imported route stays disabled until you review its rates.</p><form method="POST" action="{{ route('platform.ai.import') }}">@csrf<button class="btn btn--secondary">Import existing configuration</button></form></section>@endif
<section class="sheet ai-settings" id="providers"><h2>Provider keys</h2><p>Keys are encrypted and never displayed. Leave the password field empty to retain an existing key. Disable a key to stop new requests.</p>
@foreach($credentials->concat([null]) as $c)
<details class="ai-setting-card" @if(!$c) open @endif><summary>{{ $c ? $c->label.' · '.$c->provider.' · '.($c->enabled ? 'enabled' : 'disabled').' · '.$c->health : 'Add provider key' }}</summary>
<form method="POST" action="{{ $c ? route('platform.ai.credentials.update', $c->id) : route('platform.ai.credentials.store') }}" class="ai-form-grid" autocomplete="off">@csrf @if($c) @method('PUT') @endif
    <label>Label<input class="input" name="label" value="{{ $c->label ?? '' }}" maxlength="100" required></label>
    <label>Provider<select class="input" name="provider">@foreach(['openai' => 'OpenAI Responses', 'anthropic' => 'Anthropic Messages'] as $key => $name)<option value="{{ $key }}" @selected(($c->provider ?? '') === $key)>{{ $name }}</option>@endforeach</select></label>
    <label>{{ $c ? 'Replace API key (optional)' : 'API key' }}<input class="input" type="password" name="api_key" autocomplete="new-password" minlength="20" maxlength="1000" @required(!$c)></label>
    <label>Timeout per attempt (seconds)<input class="input" type="number" name="timeout_seconds" min="5" max="20" value="{{ $c->timeout_seconds ?? 15 }}" required></label>
    <label><input type="checkbox" name="consent" value="1" @checked($c->consent ?? false)> Allow explicitly submitted editor requests to be processed by this provider, including fallback. Editor requests do not include site page data.</label>
    <label><input type="checkbox" name="knowledge_consent" value="1" @checked($c->knowledge_consent ?? false)> Allow chatbot questions and selected published knowledge excerpts to be sent to this provider, including fallback.</label>
    <label><input type="checkbox" name="enabled" value="1" @checked($c->enabled ?? false)> Enable this credential</label>
    <button class="btn btn--secondary">Save credential</button>
</form></details>@endforeach
</section>
<section class="sheet ai-settings" id="models"><h2>Models, routing &amp; default prices</h2><p>Use a model ID supported by your provider account. Lower priority numbers run first. Up to three enabled routes are tried on transient errors. Both the model and credential must be enabled. Test before enabling customer traffic.</p><p class="hint">Prices below are credits per one million tokens, not INR. Set 0 only for intentionally free use. Output includes provider-billed reasoning tokens. This first release supports text-only structured editor suggestions.</p>
@foreach($models->concat([null]) as $m)
<details class="ai-setting-card" @if(!$m) open @endif><summary>{{ $m ? $m->label.' · '.$m->model.' · priority '.$m->priority.' · '.($m->enabled ? 'enabled' : 'disabled') : 'Add model route' }}</summary>
<form method="POST" action="{{ $m ? route('platform.ai.models.update', $m->id) : route('platform.ai.models.store') }}" class="ai-form-grid">@csrf @if($m) @method('PUT') @endif
    <label>Credential<select class="input" name="credential_id" required>@foreach($credentials as $c)<option value="{{ $c->id }}" @selected(($m->credential_id ?? null) === $c->id)>{{ $c->label }} ({{ $c->provider }})</option>@endforeach</select></label>
    <label>Display label<input class="input" name="label" value="{{ $m->label ?? '' }}" maxlength="100" required></label>
    <label>Provider model ID<input class="input" name="model" value="{{ $m->model ?? '' }}" maxlength="100" placeholder="Exact model ID from your provider" required></label>
    <label>Model group<select class="input" name="model_group"><option value="standard">Standard</option><option value="advanced" @selected(($m->model_group ?? '') === 'advanced')>Advanced plan required</option></select></label>
    <label>Priority<input class="input" type="number" name="priority" min="1" max="999" value="{{ $m->priority ?? 100 }}" required></label>
    <label>Maximum output tokens<input class="input" type="number" name="max_output_tokens" min="256" max="4096" value="{{ $m->max_output_tokens ?? 800 }}" required></label>
    <label>OpenAI reasoning effort<select class="input" name="reasoning_effort"><option value="">Provider default / omit parameter</option>@foreach(['none','minimal','low','medium','high'] as $effort)<option @selected(($m->reasoning_effort ?? '') === $effort)>{{ $effort }}</option>@endforeach</select></label>
    @foreach(['input_rate' => 'Input', 'cached_rate' => 'Cached input', 'output_rate' => 'Output'] as $field => $label)<label>{{ $label }} credits / million tokens<input class="input" type="number" name="{{ $field }}" min="0" max="9999999" step="0.000001" value="{{ $m ? $credit($m->$field) : '' }}" required></label>@endforeach
    <label><input type="checkbox" name="enabled" value="1" @checked($m->enabled ?? false)> Enable model route</label><button class="btn btn--secondary">Save model &amp; rates</button>
</form>
@if($m)<form method="POST" action="{{ route('platform.ai.models.test', $m->id) }}">@csrf<p class="hint">This test sends a fixed sample request and may incur a provider API charge.</p><button class="btn btn--secondary">Run provider test</button></form>@endif
</details>@endforeach
</section>
<section class="sheet ai-settings" id="pricing"><h2>Individual customer pricing</h2><p>An override applies to authenticated requests by this user, before default model pricing. It does not change historical charges.</p>
<form method="POST" action="{{ route('platform.ai.overrides.store') }}" class="ai-form-grid">@csrf
<label>User email<input class="input" type="email" name="email" required></label><label>Model route<select class="input" name="model_id" required>@foreach($models as $m)<option value="{{ $m->id }}">{{ $m->label }}</option>@endforeach</select></label>
@foreach(['input_rate' => 'Input', 'cached_rate' => 'Cached input', 'output_rate' => 'Output'] as $field => $label)<label>{{ $label }} credits / million tokens<input class="input" type="number" name="{{ $field }}" min="0" max="9999999" step="0.000001" required></label>@endforeach<button class="btn btn--secondary">Save individual rates</button></form>
<div class="ai-table-wrap"><table class="ai-table"><thead><tr><th>User / route</th><th>Input / cached / output</th><th>Action</th></tr></thead><tbody>@forelse($overrides as $o)<tr><td>{{ $o->email }}<br>{{ $o->label }}</td><td>{{ $credit($o->input_rate) }} / {{ $credit($o->cached_rate) }} / {{ $credit($o->output_rate) }}</td><td><form method="POST" action="{{ route('platform.ai.overrides.destroy', $o->id) }}">@csrf @method('DELETE')<button class="btn btn--secondary">Restore default rates</button></form></td></tr>@empty<tr><td colspan="3">No individual overrides.</td></tr>@endforelse</tbody></table></div>
</section>
<section class="sheet ai-settings" id="credits"><h2>Grant workspace credits</h2><p>Grants in this first release do not expire. Each grant records your identity and reason.</p><form method="POST" action="{{ route('platform.ai.grants') }}" class="ai-form-grid">@csrf<input type="hidden" name="reference" value="{{ \Illuminate\Support\Str::uuid() }}">
<label>Workspace<select class="input" name="workspace_id" required>@foreach($workspaces as $w)<option value="{{ $w->id }}">{{ $w->name }} · {{ $w->id }}</option>@endforeach</select></label><label>Credits<input class="input" type="number" name="credits" min="0.000001" max="9999999" step="0.000001" required></label><label>Reason<input class="input" name="reason" maxlength="250" required></label><button class="btn">Grant credits</button></form>
<h2>Wallet purchase settings</h2><p>Customers must explicitly confirm a purchase. Wallet security holds remain protected. Keep disabled until your credit pricing and purchase terms are ready.</p><form method="POST" action="{{ route('platform.ai.purchase-settings') }}" class="ai-form-grid">@csrf @method('PUT')<label>Credits per ₹1<input class="input" name="credits_per_rupee" type="number" min="1" max="100000" value="{{ $purchase['credits_per_rupee'] ?? 1 }}" required></label><label><input type="checkbox" name="enabled" value="1" @checked($purchase['enabled'] ?? false)> Enable confirmed wallet purchases</label><button class="btn btn--secondary">Save purchase settings</button></form></section>
<section class="sheet ai-settings" id="audit"><h2>Recent configuration audit</h2><div class="ai-table-wrap"><table class="ai-table"><thead><tr><th>When</th><th>Admin ID</th><th>Action</th><th>Target</th></tr></thead><tbody>@forelse($audits as $a)<tr><td>{{ $a->created_at }}</td><td>{{ $a->actor_id }}</td><td>{{ $a->action }}</td><td>{{ $a->target }}</td></tr>@empty<tr><td colspan="4">No changes yet.</td></tr>@endforelse</tbody></table></div></section>
@endsection
