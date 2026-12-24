@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'AI assistants')
@section('content')
<div class="page-head"><div><h1>AI assistants</h1><p>Configure business assistants for {{ $workspace->name }}, add knowledge, review it and publish updates.</p></div></div>
@if(session('status'))<div class="alert" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<section class="sheet ai-settings"><form method="GET" class="ai-form-grid"><label>Workspace<select class="input" name="workspace">@foreach($workspaces as $w)<option value="{{ $w->id }}" @selected($workspace->id === $w->id)>{{ $w->name }}</option>@endforeach</select></label><button class="btn btn--secondary">Switch workspace</button></form>
<p>Current plan: <strong>{{ $limit === PHP_INT_MAX ? 'Unlimited' : $limit }} active assistant slots</strong>. Archived assistants retain their settings. If your plan shrinks or expires, excess assistants are suspended immediately; no data is deleted. Archive an unwanted assistant to free a slot.</p>
@if($limit === 0)<div class="alert">Your current plan does not include assistants. Ask the platform administrator to enable assistant slots on your plan.</div>@endif
</section>
@foreach($assistants->getCollection()->concat($canManage ? [null] : []) as $assistant)
<section class="sheet ai-settings"><h2>{{ $assistant->name ?? 'Create assistant' }}</h2>
@if($assistant)<p>{{ ! $assistant->active ? 'Archived' : ($assistant->suspended ? 'Suspended by plan limit' : 'Active') }}</p>@if($canManage)<a class="btn btn--secondary" href="{{ route('ai.knowledge.index', $assistant->id) }}">Manage knowledge</a> <a class="btn btn--secondary" href="{{ route('ai.playground.index', $assistant->id) }}">Playground</a> <a class="btn btn--secondary" href="{{ route('ai.deployments.index', $assistant->id) }}">Embed on a website</a>@endif @endif
@if($canManage)
<form method="POST" action="{{ $assistant ? route('ai.assistants.update', $assistant->id) : route('ai.assistants.store') }}" class="ai-form-grid">@csrf @if($assistant) @method('PUT') @endif<input type="hidden" name="workspace" value="{{ $workspace->id }}">
<label>Name<input class="input" name="name" value="{{ $assistant->name ?? '' }}" maxlength="100" required></label>
<label>Language<input class="input" name="language" value="{{ $assistant->language ?? 'English' }}" maxlength="60" required></label>
<label>Tone<select class="input" name="tone">@foreach(['friendly','professional','concise'] as $tone)<option @selected(($assistant->tone ?? '') === $tone)>{{ $tone }}</option>@endforeach</select></label>
<label>Purpose<textarea class="input" name="purpose" maxlength="2000" required>{{ $assistant->purpose ?? '' }}</textarea></label>
<label>Contact / escalation details<input class="input" name="contact" value="{{ $assistant->contact ?? '' }}" maxlength="250"></label>
<label><input type="checkbox" name="active" value="1" @checked($assistant->active ?? true)> Active (uncheck to archive)</label><button class="btn">{{ $assistant ? 'Save assistant' : 'Create assistant' }}</button>
</form>@else<p>{{ $assistant->purpose }}</p>@endif
</section>@endforeach
{{ $assistants->links() }}
@endsection
