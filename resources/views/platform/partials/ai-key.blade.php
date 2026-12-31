{{-- One provider key. Needs $c (null for a new one) and $providers. --}}
@php($form = 'key-'.($c->id ?? 'new'))
@include('partials.form-errors', ['form' => $form])
<form method="POST" action="{{ $c ? route('platform.ai.credentials.update', $c->id) : route('platform.ai.credentials.store') }}" autocomplete="off">@csrf @if ($c) @method('PUT') @endif<input type="hidden" name="_form" value="{{ $form }}">
<div data-step="The key"><div class="ai-form-grid">
@if ($c)<input type="hidden" name="provider" value="{{ $c->provider }}">
@else<label>Provider<select class="input" name="provider" required>@foreach ($providers as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>@endif
<label>Name<input class="input" name="label" value="{{ $c->label ?? '' }}" maxlength="100" required data-miss="Give the key a name, for you" placeholder="Main key"></label>
<label class="ai-form-grid__wide">{{ $c ? 'New key' : 'Key' }}@if ($c) <span class="hint">Leave this empty to keep the key you have.</span>@endif<input class="input" type="password" name="api_key" autocomplete="new-password" minlength="20" maxlength="1000" spellcheck="false" data-low="A key has at least 20 characters. Copy it again" @if (! $c) required data-miss="Paste the key" @endif></label>
<label>Give up after <span class="hint">Seconds, from 5 to 20. Then the next model is asked.</span><input class="input" type="number" name="timeout_seconds" min="5" max="20" step="1" value="{{ $c->timeout_seconds ?? 15 }}" required></label>
</div></div>
<div data-step="What it may do"><div class="ai-form-grid">
<label class="ai-form-grid__wide"><input type="checkbox" name="consent" value="1" data-say="Editor requests" data-need-if="enabled=1" data-miss="Allow this first. Without it the key can’t be switched on" @checked($c->consent ?? false)> Requests typed in the editor may be sent to this provider. The content of the page is not sent</label>
<label class="ai-form-grid__wide"><input type="checkbox" name="knowledge_consent" value="1" data-say="Chatbot questions" @checked($c->knowledge_consent ?? false)> Questions to chatbots, with the matching parts of what they were taught, may be sent to this provider. Without this no chatbot uses the key</label>
<label class="ai-form-grid__wide"><input type="checkbox" name="enabled" value="1" data-say="On" @checked($c->enabled ?? false) data-warn-off="Its models stop answering once you save"> The key is on</label>
</div></div>
<div class="form-actions"><button class="btn">{{ $c ? 'Save key' : 'Add key' }}</button></div>
</form>
