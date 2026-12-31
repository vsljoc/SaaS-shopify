@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'AI assistants')
@section('content')
<div class="page-head"><div><h1>AI assistants</h1><p>Configure business assistants for {{ $workspace->name }}, add knowledge, review it and publish updates.</p></div></div>
@include('partials.old-input') @include('partials.form-errors', ['form' => null])
<section class="sheet ai-settings"><form method="GET" class="ai-form-grid"><label>Workspace<select class="input" name="workspace">@foreach($workspaces as $w)<option value="{{ $w->id }}" @selected($workspace->id === $w->id)>{{ $w->name }}</option>@endforeach</select></label><button class="btn btn--secondary">Switch workspace</button></form>
<p>Current plan: <strong>{{ $limit === PHP_INT_MAX ? 'Unlimited' : $limit }} active assistant slots</strong>. Archived assistants retain their settings. If your plan shrinks or expires, excess assistants are suspended immediately; no data is deleted. Archive an unwanted assistant to free a slot.</p>
@if($limit === 0)<div class="alert">Your current plan does not include assistants. Ask the platform administrator to enable assistant slots on your plan.</div>@endif
</section>
@foreach($assistants->getCollection()->concat($canManage ? [null] : []) as $assistant)
<section class="sheet ai-settings"><h2>{{ $assistant->name ?? 'Create assistant' }}</h2>
@if($assistant)<p>{{ ! $assistant->active ? 'Archived' : ($assistant->suspended ? 'Suspended by plan limit' : 'Active') }}</p>@if($canManage) @tool('ai.knowledge') <a class="btn btn--secondary" href="{{ route('ai.knowledge.index', $assistant->id) }}">Manage knowledge</a> @endtool @tool('ai.playground') <a class="btn btn--secondary" href="{{ route('ai.playground.index', $assistant->id) }}">Playground</a> @endtool @tool('ai.chatbot') <a class="btn btn--secondary" href="{{ route('ai.deployments.index', $assistant->id) }}">Embed on a website</a> @endtool @endif @endif
@if($canManage)
@include('partials.form-errors', ['form' => $assistant->id ?? 'new'])
<form method="POST" action="{{ $assistant ? route('ai.assistants.update', $assistant->id) : route('ai.assistants.store') }}" class="ai-form-grid">@csrf @if($assistant) @method('PUT') @endif<input type="hidden" name="workspace" value="{{ $workspace->id }}"><input type="hidden" name="_form" value="{{ $assistant->id ?? 'new' }}">
<label>Name<input class="input" name="name" value="{{ $assistant->name ?? '' }}" maxlength="100" required></label>
<label>Main language<input class="input" name="language" value="{{ $assistant->language ?? 'English' }}" maxlength="60" required></label>
<label>Tone<select class="input" name="tone">@foreach(['friendly','professional','concise'] as $tone)<option @selected(($assistant->tone ?? '') === $tone)>{{ $tone }}</option>@endforeach</select></label>
<label class="ai-form-grid__wide">What it is for<textarea class="input" name="purpose" maxlength="2000" rows="2" required placeholder="Helps guests of our hotel with rooms, breakfast and getting here.">{{ $assistant->purpose ?? '' }}</textarea></label>
<label class="ai-form-grid__wide">How it should behave <span class="hint">Optional. Rules for its replies, such as what to suggest and what to leave to your team. Facts belong in its knowledge.</span><textarea class="input" name="instructions" maxlength="4000" rows="4" placeholder="Suggest the breakfast package when someone asks about rooms.&#10;Do not discuss refunds: tell the visitor that our team will help.">{{ $assistant->instructions ?? '' }}</textarea></label>
<label>Contact details<input class="input" name="contact" value="{{ $assistant->contact ?? '' }}" maxlength="250" placeholder="+91 98765 43210, hello@example.com"></label>
<label><input type="checkbox" name="share_contact" value="1" @checked($assistant->share_contact ?? false)> The assistant may give these contact details to visitors</label>
<label><input type="checkbox" name="active" value="1" @checked($assistant->active ?? true)> Active (uncheck to archive)</label><button class="btn">{{ $assistant ? 'Save assistant' : 'Create assistant' }}</button>
</form>
<p class="hint">Visitors get replies in the language they write in. The main language is used when that is unclear.</p>@else<p>{{ $assistant->purpose }}</p>@endif
</section>@endforeach
{{ $assistants->links() }}
@endsection
