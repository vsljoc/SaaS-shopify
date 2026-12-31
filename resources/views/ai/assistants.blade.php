@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'AI assistants')
@section('content')
@php($full = $used >= $limit)
<div class="page-head"><div><h1>AI assistants</h1><p>They answer the visitors of your websites, from what you teach them.</p></div>@if ($canManage)<a class="btn" href="#new-assistant">New assistant</a>@endif</div>
@include('partials.old-input') @include('partials.form-errors', ['form' => null])
@if ($workspaces->count() > 1)
<form method="GET" class="cal-inline"><label class="sr-only" for="as-ws">Workspace</label><select class="input" id="as-ws" name="workspace" data-autosubmit>@foreach($workspaces as $w)<option value="{{ $w->id }}" @selected($workspace->id === $w->id)>{{ $w->name }}</option>@endforeach</select></form>
@endif
@if ($limit === 0)<div class="alert alert--warn" role="note">Your plan does not include AI assistants yet. Ask the platform administrator to add them.</div>
@elseif ($used > $limit)<div class="alert alert--bad" role="alert">Your plan has {{ $limit }} {{ \Illuminate\Support\Str::plural('place', $limit) }} and {{ $used }} assistants are on, so the newest ones are stopped. Nothing is lost: switch one off, or change the plan.</div>
@endif
<section class="sheet cal-sheet">
<div class="cal-head"><h2>Your assistants</h2><span class="hint">{{ $limit === PHP_INT_MAX ? $used.' on, no limit on assistant slots' : $used.' of '.$limit.' assistant slots in use' }}</span></div>
@if ($assistants->isEmpty())
<p class="cal-empty">No assistants yet. @if ($canManage)<a class="link" href="#new-assistant">Add your first one</a>.@else Ask an admin of this workspace to add one.@endif</p>
@else
<ul class="cal-list">
@foreach ($assistants as $a)
@php($n = (int) ($live[$a->id] ?? 0))
<li class="cal-row" id="row-{{ $a->id }}">
<div class="cal-row__what">
@if ($canManage)<a class="cal-row__title" href="#assistant-{{ $a->id }}">{{ $a->name }}</a>@else<span class="cal-row__title">{{ $a->name }}</span>@endif
<span class="hint">{{ \Illuminate\Support\Str::limit($a->purpose, 140) }}</span>
@if ($a->suspended)<span class="error">Stopped: your plan has too few places. Switch another assistant off, or change the plan.</span>
@elseif ($a->active && ! $a->active_release_id)<span class="error">It cannot answer yet. Add what it should know, then publish it.</span>
@elseif ($a->active && $n === 0 && app(\App\Services\ToolSwitches::class)->on('ai.chatbot'))<span class="hint">Ready, but not on a website yet.</span>
@endif
</div>
<span class="cal-tags"><span @class(['badge', 'badge--ok' => $a->active && ! $a->suspended && $a->active_release_id, 'badge--bad' => $a->suspended, 'badge--warn' => $a->active && ! $a->suspended && ! $a->active_release_id])>{{ $a->suspended ? 'Stopped' : (! $a->active ? 'Off' : (! $a->active_release_id ? 'Not ready' : ($n ? 'On '.$n.' '.\Illuminate\Support\Str::plural('website', $n) : 'Ready'))) }}</span></span>
@if ($canManage)
<div class="cal-row__do">
@tool('ai.knowledge')<a @class(['btn', 'btn--sm', 'btn--secondary' => $a->active_release_id]) href="{{ route('ai.knowledge.index', $a->id) }}">Knowledge</a>@endtool
@tool('ai.playground')<a class="btn btn--secondary btn--sm" href="{{ route('ai.playground.index', $a->id) }}">Playground</a>@endtool
@tool('ai.chatbot')<a @class(['btn', 'btn--sm', 'btn--secondary' => ! ($a->active_release_id && $n === 0 && $a->active)]) href="{{ route('ai.deployments.index', $a->id) }}">On your websites</a>@endtool
<a class="btn btn--ghost btn--sm" href="#assistant-{{ $a->id }}">Change<span class="sr-only"> {{ $a->name }}</span></a>
</div>
@endif
</li>
@endforeach
</ul>
{{ $assistants->links() }}
@endif
</section>
@if ($canManage)
<section class="sheet ai-settings" id="new-assistant" data-job="New assistant" data-job-note="It answers visitors of your websites" data-then="It is saved to your assistants|Next you teach it: add what it should know, check it and publish it">
<h2 data-job-hide>New assistant</h2>
<x-needs :items="$limit === 0 ? [['ok' => false, 'text' => 'Your plan does not include AI assistants. Ask the platform administrator to add them.']] : []" />
@include('ai.partials.assistant-form', ['assistant' => null])
</section>
@foreach ($assistants as $a)
<section class="sheet ai-settings" id="assistant-{{ $a->id }}" data-job="{{ $a->name }}" data-job-note="How it presents itself, and what it may say" data-job-edit>
<h2 data-job-hide>{{ $a->name }}</h2>
@include('ai.partials.assistant-form', ['assistant' => $a])
</section>
@endforeach
@endif
@endsection
