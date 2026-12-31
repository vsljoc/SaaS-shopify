{{-- One model. Needs $m (null for a new one), $credentials, $providers and $credit. --}}
@php($form = 'model-'.($m->id ?? 'new'))
@php($openai = $credentials->where('provider', 'openai')->map(fn ($c) => 'credential_id='.$c->id)->implode('|'))
@include('partials.form-errors', ['form' => $form])
<form method="POST" action="{{ $m ? route('platform.ai.models.update', $m->id) : route('platform.ai.models.store') }}">@csrf @if ($m) @method('PUT') @endif<input type="hidden" name="_form" value="{{ $form }}">
<div data-step="Which model"><div class="ai-form-grid">
<label>Key<select class="input" name="credential_id" required data-miss="Choose a key" data-warn-if="{{ json_encode($credentials->where('enabled', false)->map(fn ($c) => (string) $c->id)->values()->all()) }}" data-warn="This key is off, so the model stays silent until you switch the key on">@foreach ($credentials as $c)<option value="{{ $c->id }}" @selected(($m->credential_id ?? null) === $c->id)>{{ $c->label }} ({{ $providers[$c->provider] ?? $c->provider }}{{ $c->enabled ? '' : ', off' }})</option>@endforeach</select></label>
<label>Name<input class="input" name="label" value="{{ $m->label ?? '' }}" maxlength="100" required data-miss="Give the model a name"></label>
<label class="ai-form-grid__wide">Model ID <span class="hint">Exactly as your provider writes it.</span><input class="input" name="model" value="{{ $m->model ?? '' }}" maxlength="100" pattern="[a-zA-Z0-9._:\-]+" autocapitalize="off" spellcheck="false" required data-miss="Copy the model ID from your provider" data-wrong="Only letters, numbers, dots, colons, hyphens and underscores"></label>
<label>Who can use it<select class="input" name="model_group"><option value="standard">Everybody</option><option value="advanced" @selected(($m->model_group ?? '') === 'advanced')>Plans with advanced AI</option></select></label>
<label>Number in the order <span class="hint">1 is asked first.</span><input class="input" type="number" name="priority" min="1" max="999" step="1" value="{{ $m->priority ?? 100 }}" required></label>
<label>Longest answer <span class="hint">Tokens, from 256 to 4096.</span><input class="input" type="number" name="max_output_tokens" min="256" max="4096" step="1" value="{{ $m->max_output_tokens ?? 800 }}" required></label>
@if ($openai !== '')<label data-when="{{ $openai }}">How long it thinks<select class="input" name="reasoning_effort"><option value="">As the model does by itself</option>@foreach (['none' => 'Not at all', 'minimal' => 'Very short', 'low' => 'Short', 'medium' => 'Medium', 'high' => 'Long'] as $effort => $say)<option value="{{ $effort }}" @selected(($m->reasoning_effort ?? '') === $effort)>{{ $say }}</option>@endforeach</select></label>@endif
</div></div>
<div data-step="Prices">@include('platform.partials.ai-rates', ['of' => $m])</div>
<div data-step="On or off"><div class="ai-form-grid"><label class="ai-form-grid__wide"><input type="checkbox" name="enabled" value="1" data-say="On" @checked($m->enabled ?? false) data-warn-off="It answers nobody once you save"> The model is on.{{ $m ? '' : ' Better leave it off, test it, and switch it on afterwards' }}</label></div></div>
<div class="form-actions"><button class="btn">{{ $m ? 'Save model' : 'Add model' }}</button></div>
</form>
