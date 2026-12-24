@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'Deployments · '.$assistant->name)
@section('content')
<div class="page-head"><div><a href="{{ route('ai.playground.index', $assistant->id) }}">← Playground</a><h1>{{ $assistant->name }} deployments</h1><p>Add a chatbot to your website. Visitors can use only published public knowledge.</p></div></div>
<section class="sheet ai-settings"><h2>Connect your website</h2><p>Register its exact HTTPS origin, verify the DNS record, then enable chat and copy the script. Subdomains such as www are separate origins. Chat uses the latest published public release.</p><p>Visitor requests use workspace credits at platform model rates; individual user discounts do not apply. Failed provider attempts release credits but still consume their estimated spending allowance to limit abuse.</p><p class="hint">Platform ceilings: {{ config('ai_widget.workspace_daily_credits') }} credits/workspace/day, {{ config('ai_widget.workspace_monthly_credits') }}/month, {{ config('ai_widget.request_credits') }}/request. Up to {{ config('ai_widget.concurrent_requests') }} simultaneous requests. Budget periods use {{ config('app.timezone') }}. Domain restrictions do not authenticate visitors.</p></section>
@foreach($deployments->concat([null]) as $d)
<section class="sheet ai-settings"><h2>{{ $d?->name ?? 'New deployment' }}</h2>
@if($d)<p>{{ $d->enabled ? 'Enabled, subject to plan and usage limits' : 'Paused' }} · {{ $d->verified_at ? 'Origin verified' : 'Verification required' }}</p>@endif
<form method="POST" action="{{ $d ? route('ai.deployments.update', [$assistant->id, $d->id]) : route('ai.deployments.store', $assistant->id) }}">@csrf @if($d) @method('PUT') @endif
<div class="ai-form-grid">
<label>Name<input class="input" name="name" maxlength="100" value="{{ $d?->name }}" required></label>
<label>Exact website origin<input class="input" name="origin" maxlength="255" value="{{ $d?->origin }}" required placeholder="https://www.example.com"></label>
<label>Greeting<input class="input" name="greeting" maxlength="250" value="{{ $d?->greeting ?? 'Hello! Ask me about this business.' }}" required></label>
<label>Colour palette<select class="input" name="theme">@foreach(['teal' => 'Teal', 'blue' => 'Blue', 'plum' => 'Plum'] as $key => $label)<option value="{{ $key }}" @selected(($d?->theme ?? 'teal') === $key)>{{ $label }}</option>@endforeach</select></label>
<label>Position<select class="input" name="position"><option value="right" @selected(($d?->position ?? 'right') === 'right')>Bottom right</option><option value="left" @selected($d?->position === 'left')>Bottom left</option></select></label>
<label>Daily credits cap<input class="input" name="daily_limit" type="number" step="0.000001" min="1" max="{{ config('ai_widget.workspace_daily_credits') }}" value="{{ $d ? \App\Services\Ai\AiCredits::display($d->daily_limit) : 10 }}" required></label>
<label>Monthly credits cap<input class="input" name="monthly_limit" type="number" step="0.000001" min="1" max="{{ config('ai_widget.workspace_monthly_credits') }}" value="{{ $d ? \App\Services\Ai\AiCredits::display($d->monthly_limit) : 100 }}" required></label>
</div>
<p><label><input type="checkbox" name="enabled" value="1" @checked($d?->enabled)> Enable visitor chat after verification</label></p>
<p><label><input type="checkbox" name="consent" value="1" required> I authorize visitor questions and published public excerpts to be sent to configured AI providers and charged to this workspace within these caps.</label></p>
<button class="btn">Save deployment</button><p class="hint">Saving revokes existing sessions. Changing the origin requires verification again. Uncheck Enable and save to pause.</p></form>
@if($d)
<details class="ai-setting-card" @if(!$d->verified_at) open @endif><summary>Verify website ownership</summary><p>Create this DNS TXT record:</p><p>Name: <code>_studio-chat.{{ parse_url($d->origin, PHP_URL_HOST) }}</code></p><p>Value: <code class="ai-embed-code">studio-chat={{ $d->id }}.{{ $d->verification_token }}</code></p><p class="hint">Your DNS provider may ask for a name relative to your domain. Local development allows localhost/127.0.0.1 verification without DNS.</p><form method="POST" action="{{ route('ai.deployments.verify', [$assistant->id, $d->id]) }}">@csrf<button class="btn btn--secondary">Check DNS verification</button></form></details>
<label for="embed-{{ $d->id }}">Copy this script before your website's &lt;/body&gt;</label>
<textarea id="embed-{{ $d->id }}" class="input ai-embed-code" rows="4" readonly spellcheck="false">&lt;script async src="{{ url('/widget/v1.js') }}" data-chatbot="{{ $d->id }}" data-position="{{ $d->position }}"&gt;&lt;/script&gt;</textarea>
<p class="hint">Studio must have a publicly reachable HTTPS URL. Localhost only works on your computer. For Content Security Policy, allow {{ request()->getSchemeAndHttpHost() }} in script-src and frame-src. The launcher uses inline styles.</p>
<form method="POST" action="{{ route('ai.deployments.destroy', [$assistant->id, $d->id]) }}">@csrf @method('DELETE')<label><input type="checkbox" name="confirm" value="1" required> Remove this deployment and revoke all its sessions</label> <button class="btn btn--secondary">Remove deployment</button></form>
@endif
</section>
@endforeach
@endsection
