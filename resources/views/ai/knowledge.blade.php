@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'Knowledge · '.$assistant->name)
@section('content')
@php($on = $assistant->active && ! $assistant->suspended)
@php($sourcesFull = $usage['sources'] >= $usage['source_limit'])
@php($left = $usage['byte_limit'] === PHP_INT_MAX ? PHP_INT_MAX : $usage['byte_limit'] - $usage['bytes'])
@php($word = ['processing' => 'Waits to be read', 'extracting' => 'Being read', 'draft' => 'To check', 'approved' => 'Approved', 'failed' => 'Could not be read'])
@php($toCheck = $waiting->where('status', 'draft'))
@php($public = $now->where('audience', 'public')->count())
<div class="page-head"><div><a href="{{ route('ai.assistants.index', ['workspace' => $assistant->workspace_id]) }}">← AI assistants</a><h1>What {{ $assistant->name }} knows</h1><p>Add it, check the text, then publish. Visitors keep getting the last published version until you publish again.</p></div><div class="page-head__actions">@tool('ai.playground') <a class="btn btn--secondary" href="{{ route('ai.playground.index', $assistant->id) }}">Test in playground</a> @endtool <a class="btn" href="#add-knowledge">Add knowledge</a></div></div>
@if($errors->any() && ! old('audience'))<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<section class="sheet ai-settings ai-next" aria-labelledby="next-title">
<h2 id="next-title">{{ $now->isEmpty() ? ($current ? 'Nothing is known any more' : 'Start with one source') : ($waiting->isNotEmpty() ? ($toCheck->isNotEmpty() ? $toCheck->count().' '.\Illuminate\Support\Str::plural('source', $toCheck->count()).' to check' : $waiting->count().' '.\Illuminate\Support\Str::plural('source', $waiting->count()).' not ready') : ($current ? 'Visitors get all of it' : 'Ready to publish')) }}</h2>
@if (! $on)<div class="alert alert--warn" role="note">{{ $assistant->active ? 'Your plan has too few places, so this assistant is stopped.' : 'This assistant is switched off.' }} Nothing can be added or published until it is on again. <a class="link" href="{{ route('ai.assistants.index', ['workspace' => $assistant->workspace_id]) }}">See your assistants</a></div>@endif
@if ($now->isEmpty())
<p>Opening hours, prices, delivery or house rules: the questions people ask you most. A page of your website works too.</p>
@if (! $current)<a class="btn" href="#add-knowledge">Add knowledge</a>@else<a class="btn" href="#publish">Publish without knowledge</a>@endif
@elseif ($waiting->isNotEmpty())
@php($first = $toCheck->first() ?? $waiting->first())
<p>{{ $toCheck->isNotEmpty() ? 'Read the text once and approve it. After the last one you can publish.' : ($waiting->contains('status', 'failed') ? 'A file could not be read. Open it to see why, then replace or remove it.' : 'A file is still being read. Reload this page in a moment.') }}</p>
<a class="btn" href="{{ route('ai.knowledge.source', [$assistant->id, $first->id]) }}">{{ $toCheck->isNotEmpty() ? 'Check' : 'Open' }} “{{ \Illuminate\Support\Str::limit($first->title, 40) }}”</a>
@elseif (! $current)
<p>Every source is approved. Until you publish, visitors get {{ $assistant->active_release_id ? 'the version before' : 'no answers' }}.</p>
<a class="btn" href="#publish">Publish</a>
@else
<p>What is published is up to date. Try a few questions the way a visitor would ask them.</p>
@endif
@if ($now->isNotEmpty() && $public === 0)<div class="alert alert--warn" role="note">Every source is for your team only, so website visitors get no answers. Open a source and set who may use it to “Website visitors”.</div>@endif
</section>
<x-pages :of="['sources' => 'Sources', 'published' => 'What is published']" />
<section data-page="sources" class="sheet cal-sheet"><div class="cal-head"><h2>Sources</h2><span class="hint">{{ $usage['sources'] }} of {{ $usage['source_limit'] === PHP_INT_MAX ? 'any number' : $usage['source_limit'] }} · {{ number_format($usage['bytes'] / 1048576, 2) }} MB{{ $usage['byte_limit'] === PHP_INT_MAX ? '' : ' of '.number_format($usage['byte_limit'] / 1048576, 0).' MB' }}</span></div>
@if ($left < 2 * 1048576 || $sourcesFull)<div class="alert alert--warn" role="note">{{ $sourcesFull ? 'Your plan has no room for another source.' : 'There is little room left for new knowledge.' }} Older versions count too, so removing a source you no longer need frees the most.</div>@endif
@if ($sources->isEmpty())<p class="cal-empty">No sources yet. <a class="link" href="#add-knowledge">Add your first one</a>.</p>@else
<ul class="cal-list">@foreach($sources as $s)<li class="cal-row" id="source-{{ $s->id }}">
<div class="cal-row__what"><x-open class="cal-row__title" href="{{ route('ai.knowledge.source', [$assistant->id, $s->id]) }}">{{ $s->title }}</x-open><span class="hint">Version {{ $s->number }} · {{ $s->audience === 'public' ? 'website visitors' : 'your team only' }}</span>@if($s->error)<span class="error">{{ $s->error }}</span>@endif</div>
<span class="cal-tags"><span @class(['badge', 'badge--ok' => $s->status === 'approved', 'badge--warn' => $s->status === 'draft', 'badge--bad' => $s->status === 'failed'])>{{ $word[$s->status] ?? $s->status }}</span></span>
<div class="cal-row__do"><a class="btn btn--sm {{ $s->status === 'draft' ? '' : 'btn--secondary' }}" href="{{ route('ai.knowledge.source', [$assistant->id, $s->id]) }}">{{ $s->status === 'draft' ? 'Check' : 'Open' }}<span class="sr-only"> {{ $s->title }}</span></a></div></li>@endforeach</ul>{{ $sources->links() }}@endif</section>
<section data-page="published" class="sheet ai-settings"><h2>What is published</h2>
<form method="GET" class="cal-inline"><div class="field"><label class="label" for="kn-q">Find a word or phrase</label><input class="input" id="kn-q" name="q" maxlength="100" value="{{ request('q') }}"></div><label class="check"><input type="checkbox" name="public_only" value="1" @checked(request()->boolean('public_only'))> <span>Only what visitors get</span></label><button class="btn btn--secondary">Show</button></form>
@forelse($published as $item)<details class="ai-setting-card"><summary>{{ $item->title }} · version {{ $item->number }} · {{ $item->audience === 'public' ? 'website visitors' : 'your team only' }}</summary><pre class="ai-knowledge-text">{{ $item->body }}</pre></details>@empty<p class="hint">{{ $releases->isEmpty() ? 'Nothing is published yet.' : (request()->filled('q') ? 'No published source has these words.' : 'Nothing published fits.') }}</p>@endforelse
@if ($published->isNotEmpty())<p class="hint">Up to 50 sources are shown; the search looks through all of them. <a class="link" href="{{ route('ai.knowledge.export', ['assistant' => $assistant->id, 'public_only' => request()->boolean('public_only') ? 1 : 0]) }}" download>Download it all (.zip)</a></p>@endif
<details class="ai-setting-card"><summary>Earlier versions</summary><ul>@forelse($releases as $release)<li>Version {{ $release->number }} · {{ \Illuminate\Support\Carbon::parse($release->created_at)->diffForHumans() }}{{ $release->id === $assistant->active_release_id ? ' · in use now' : '' }}</li>@empty<li>Nothing published yet.</li>@endforelse</ul></details>
</section>
<section class="sheet ai-settings" id="add-knowledge" data-job="Add knowledge" data-job-note="One subject in each source keeps answers precise" data-then="It is saved as a draft that nobody gets yet|You see the text and approve it, then publish" @if ($errors->any() && old('audience')) data-job-open @endif><h2 data-job-hide>Add knowledge</h2>
<x-needs :items="array_values(array_filter([$on ? null : ['ok' => false, 'text' => 'This assistant is not on, so nothing can be added.', 'fix' => ['See your assistants', route('ai.assistants.index', ['workspace' => $assistant->workspace_id])]], $sourcesFull ? ['ok' => false, 'text' => 'Your plan has no room for another source. Remove one you no longer need, or change the plan.'] : null, ! $sourcesFull && $left <= 0 ? ['ok' => false, 'text' => 'The storage of your plan is full. Remove a source you no longer need, or change the plan.'] : null]))" />
@if($errors->any() && old('audience'))<div class="alert alert--bad" role="alert" data-form-errors>{{ $errors->first() }}</div>@endif
@php($way = old('url') ? 'url' : (old('faq.0.q') ? 'faq' : (old('content') ? 'text' : 'file')))
<form method="POST" action="{{ route('ai.knowledge.store', $assistant->id) }}" enctype="multipart/form-data">@csrf
<div data-step="The knowledge">
<fieldset class="choices"><legend class="label">Where is it now?</legend><div class="choice-grid">
@foreach (['file' => ['In a document', 'Word, PDF, CSV or text'], 'url' => ['On a web page', 'We read the text of that page'], 'faq' => ['In my head', 'Write questions with their answers'], 'text' => ['In a text I can paste', 'From an email, a chat or notes']] as $key => [$name, $about])
<label class="choice choice--radio"><input type="radio" name="way" value="{{ $key }}" @checked($way === $key)><span class="choice__title">{{ $name }}</span><span class="choice__text">{{ $about }}</span></label>
@endforeach
</div></fieldset>
<div class="field" data-when="way=file" data-when-only><label class="label" for="knowledge-file">Document</label><input class="input" id="knowledge-file" type="file" name="file" accept=".txt,.md,.markdown,.pdf,.docx,.csv" data-max-kb="2048" data-need-if="way=file" data-miss="Choose the document"><p class="hint">Word (.docx), PDF, CSV, text or Markdown, up to 2 MB. PDFs up to 100 pages with real text: scans and protected files cannot be read. In a CSV the first row names the columns.</p></div>
<div class="field" data-when="way=url" data-when-only><label class="label" for="knowledge-url">Address of the page</label><input class="input" id="knowledge-url" name="url" maxlength="500" inputmode="url" autocapitalize="none" spellcheck="false" value="{{ old('url') }}" data-need-if="way=url" data-link-if="way=url" data-miss="Write the address of the page" placeholder="https://www.example.com/about"><p class="hint">Only this one page is read, not the pages it links to, and everybody must be able to open it. When it changes, you can have it read again.</p></div>
<div data-when="way=faq" data-when-only data-hush>
@for ($i = 0; $i < 6; $i++)
<div class="ai-faq" data-row><input class="input" name="faq[{{ $i }}][q]" maxlength="500" value="{{ old('faq.'.$i.'.q') }}" data-need-if="{{ $i === 0 ? 'way=faq' : 'a!=' }}" data-miss="Write the question" data-no-twice placeholder="{{ $i === 0 ? 'What is the check-in time?' : 'Question' }}" aria-label="Question {{ $i + 1 }}"><textarea class="input" name="faq[{{ $i }}][a]" maxlength="5000" rows="2" data-need-if="{{ $i === 0 ? 'way=faq' : 'q!=' }}" data-miss="Write the answer" placeholder="{{ $i === 0 ? 'Check-in starts at 2 pm.' : 'Answer' }}" aria-label="Answer {{ $i + 1 }}">{{ old('faq.'.$i.'.a') }}</textarea></div>
@endfor
<p class="hint">Leave rows you do not need empty. More pairs can be added later.</p></div>
<div class="field" data-when="way=text" data-when-only><label class="label" for="knowledge-text">Text</label><textarea class="input ai-knowledge-editor" id="knowledge-text" name="content" maxlength="250000" rows="10" data-need-if="way=text" data-miss="Paste the text">{{ old('content') }}</textarea></div>
</div>
<div data-step="Its title, and who gets it">
<div class="field"><label class="label" for="kn-title">Title</label><input class="input" id="kn-title" name="title" maxlength="150" value="{{ old('title') }}" data-need-if="way=file,faq,text" data-miss="Give it a title, such as Room policies" placeholder="Room policies"><p class="hint" data-when="way=url">May stay empty: the page brings its own title.</p></div>
<fieldset class="choices"><legend class="label">Who may get answers from it?</legend><div class="choice-grid">
<label class="choice choice--radio"><input type="radio" name="audience" value="public" required data-miss="Who may get answers from it?" @checked(old('audience') === 'public')><span class="choice__title">Website visitors</span><span class="choice__text">Everybody who writes to your chatbot. No passwords, purchase prices or private details</span></label>
<label class="choice choice--radio"><input type="radio" name="audience" value="editor" @checked(old('audience') === 'editor')><span class="choice__title">My team only</span><span class="choice__text">For the playground and the editor, never for visitors</span></label>
</div></fieldset></div>
<div class="form-actions"><button class="btn">Add to check</button></div></form></section>
<section class="sheet ai-settings" id="publish" data-job="Publish knowledge" data-job-note="{{ $assistant->name }} answers from it straight away" @if ($errors->has('publish') || $errors->has('confirm')) data-job-open @endif><h2 data-job-hide>Publish knowledge</h2>
<x-needs :items="array_values(array_filter([$on ? null : ['ok' => false, 'text' => 'This assistant is not on.', 'fix' => ['See your assistants', route('ai.assistants.index', ['workspace' => $assistant->workspace_id])]], ...$waiting->take(5)->map(fn ($s) => ['ok' => false, 'text' => '“'.$s->title.'” '.($s->status === 'draft' ? 'is not checked yet' : ($s->status === 'failed' ? 'could not be read' : 'is still being read')), 'fix' => [$s->status === 'draft' ? 'Check it' : 'Open it', route('ai.knowledge.source', [$assistant->id, $s->id])]])->all()]))" />
@if ($now->isEmpty())<div class="alert alert--warn" role="note">There are no sources, so publishing leaves {{ $assistant->name }} without any knowledge.</div>
@else<p>{{ $now->count() }} {{ \Illuminate\Support\Str::plural('source', $now->count()) }}: {{ $public }} for website visitors, {{ $now->count() - $public }} for your team only.</p>@endif
<form method="POST" action="{{ route('ai.knowledge.publish', $assistant->id) }}">@csrf<input type="hidden" name="revision" value="{{ $assistant->knowledge_revision }}"><p><label><input type="checkbox" name="confirm" value="1" required data-miss="Tick this once you have checked it"> I have checked these sources and who gets them.</label></p><div class="form-actions"><button class="btn">Publish</button></div></form></section>
@endsection
