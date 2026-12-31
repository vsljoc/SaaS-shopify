@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'Playground · '.$assistant->name)
@section('content')
<div class="page-head"><div>@tool('ai.knowledge') <a href="{{ route('ai.knowledge.index', $assistant->id) }}">← Manage published knowledge</a> @else <a href="{{ route('ai.assistants.index', ['workspace' => $assistant->workspace_id]) }}">← AI assistants</a> @endtool <h1>{{ $assistant->name }} playground</h1><p>Test answers and check their sources before putting this chatbot on your website.</p></div></div>
@tool('ai.chatbot') <p><a class="btn btn--secondary" href="{{ route('ai.deployments.index', $assistant->id) }}">Embed on a website</a></p> @endtool
@php($why = ! $assistant->active ? 'This assistant is switched off.' : ($assistant->suspended ? 'Your plan has too few places, so this assistant is stopped.' : (! $assistant->active_release_id ? 'Nothing is published yet, so there is nothing to answer from.' : null)))
@if ($why)<x-needs :items="[['ok' => false, 'text' => $why, 'fix' => ! $assistant->active || $assistant->suspended ? ['See your assistants', route('ai.assistants.index', ['workspace' => $assistant->workspace_id])] : (app(\App\Services\ToolSwitches::class)->on('ai.knowledge') ? ['Add and publish knowledge', route('ai.knowledge.index', $assistant->id)] : null)]]" />@endif
<div class="ai-playground" data-ai-playground data-quote-url="{{ route('ai.playground.quote', $assistant->id) }}" data-answer-url="{{ route('ai.playground.answer', $assistant->id) }}">
<section class="sheet ai-settings"><h2>Ask a test question</h2>
<form data-chat-form data-unchecked>@csrf
<label for="chat-audience">Knowledge access</label><select id="chat-audience" class="input" name="audience"><option value="public">Website visitor — public sources only</option><option value="editor">Editor — public and private sources</option></select>
<p class="hint">Only reviewed, published knowledge is eligible. Draft edits are excluded. Each question is independent; previous answers are not sent to the provider.</p>
<label for="chat-question">Question</label><textarea id="chat-question" class="input" name="question" rows="5" maxlength="2000" required placeholder="What time can guests check in?"></textarea>
<p><label><input type="checkbox" name="consent" value="1" required> Allow this question and matching published excerpts to be processed by the configured AI providers, including fallback.</label></p>
<div class="ai-chat-actions"><button type="submit" class="btn" data-estimate @disabled($why)>Estimate credits</button><button type="button" class="btn" data-send hidden>Send test question</button><button type="button" class="btn btn--secondary" data-clear>Clear this session</button></div>
<p data-chat-status role="status" aria-live="polite">Estimate a question to see its maximum credit charge. No credits are used for an estimate.</p>
</form></section>
<section class="sheet ai-settings"><h2>Test answers</h2><p class="hint">Check answers against the quoted sources. Matching citations do not guarantee that every claim is correct. Answers stay in this page until you clear or leave it. Encrypted retry results expire after 24 hours; billing history keeps the credit totals.</p><div data-chat-results aria-live="polite"><p data-empty>No tests yet.</p></div></section>
</div>
@endsection
@push('scripts')
@vite('resources/js/ai-playground.js')
@endpush
