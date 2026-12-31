{{-- An assistant's settings. Needs $assistant (null for a new one), $workspace and $full: every place of the plan is taken. --}}
@php($locked = $full && ! ($assistant->active ?? false))
@include('partials.form-errors', ['form' => $assistant->id ?? 'new'])
<form method="POST" action="{{ $assistant ? route('ai.assistants.update', $assistant->id) : route('ai.assistants.store') }}">@csrf @if($assistant) @method('PUT') @endif<input type="hidden" name="workspace" value="{{ $workspace->id }}"><input type="hidden" name="_form" value="{{ $assistant->id ?? 'new' }}">
<div data-step="Who it is"><div class="ai-form-grid">
<label>Name<input class="input" name="name" value="{{ $assistant->name ?? '' }}" maxlength="100" required data-miss="Give it a name, for you and your team" placeholder="Front desk"></label>
<label>Main language<input class="input" name="language" value="{{ $assistant->language ?? 'English' }}" maxlength="60" required data-miss="Which language does it speak?"></label>
<label>Tone<select class="input" name="tone">@foreach(['friendly','professional','concise'] as $tone)<option value="{{ $tone }}" @selected(($assistant->tone ?? '') === $tone)>{{ ucfirst($tone) }}</option>@endforeach</select></label>
</div><p class="hint">Visitors get replies in the language they write in. The main language is used when that is unclear.</p></div>
<div data-step="What it does"><div class="ai-form-grid">
<label class="ai-form-grid__wide">What it is for<textarea class="input" name="purpose" maxlength="2000" rows="3" required data-miss="Say in a sentence what it helps with" placeholder="Helps guests of our hotel with rooms, breakfast and getting here.">{{ $assistant->purpose ?? '' }}</textarea></label>
<label class="ai-form-grid__wide">How it should behave <span class="hint">Optional. Rules for its replies, such as what to suggest and what to leave to your team. Facts belong in its knowledge.</span><textarea class="input" name="instructions" maxlength="4000" rows="4" placeholder="Suggest the breakfast package when someone asks about rooms.&#10;Do not discuss refunds: tell the visitor that our team will help.">{{ $assistant->instructions ?? '' }}</textarea></label>
</div></div>
<div data-step="Contact, and on or off"><div class="ai-form-grid">
<label class="ai-form-grid__wide">Contact details<input class="input" name="contact" value="{{ $assistant->contact ?? '' }}" maxlength="250" data-need-if="share_contact=1" data-miss="Write the contact details it may give" placeholder="+91 98765 43210, hello@example.com"></label>
<label class="ai-form-grid__wide"><input type="checkbox" name="share_contact" value="1" data-say="May give the contact details" @checked($assistant->share_contact ?? false)> It may give these contact details to visitors</label>
<label class="ai-form-grid__wide"><input type="checkbox" name="active" value="1" data-say="On" @checked(! $locked && ($assistant->active ?? true)) @disabled($locked)> On. Switched off, it keeps its settings and knowledge but answers nobody</label>
</div>
@if ($locked)<div class="alert alert--warn" role="note">Every place of your plan is taken, so {{ $assistant ? 'it stays' : 'this one is saved' }} switched off. Switch another assistant off first to make room.</div>@endif
</div>
<div class="form-actions"><button class="btn">{{ $assistant ? 'Save assistant' : 'Add assistant' }}</button></div>
</form>
