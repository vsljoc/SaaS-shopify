{{-- AI use against the provider's bill, and the search by meaning. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'editor-ai'])
@section('title', 'AI bill check')
@php
    $n = static fn (int $v): string => number_format($v);
    $names = ['openai' => 'OpenAI', 'anthropic' => 'Anthropic'];
@endphp
@section('content')
<div class="page-head"><div><p><a class="link" href="{{ route('platform.ai.index') }}">AI providers &amp; credits</a></p><h1>AI bill check</h1><p>Compare what we counted with what your AI provider counted, so you never pay for more than you know of.</p></div></div>
@include('partials.old-input') @include('partials.form-errors', ['form' => null])
<section class="sheet cal-sheet" aria-labelledby="b-month"><div class="cal-head"><h2 id="b-month">{{ \Illuminate\Support\Carbon::parse($month.'-01')->format('F Y') }}</h2></div>
<form class="act-find" method="GET" data-filters><div class="field"><label class="label" for="month">Month</label><input class="input input--short" id="month" name="month" type="month" value="{{ $month }}"></div><button class="btn btn--secondary" data-no-pending>Show</button></form>
@if ($lines === [])<p class="cal-empty">No AI was used in this month.</p>@else
<p class="hint">Open the usage page of your provider, choose this month in UTC, and copy the tokens of each model. Input includes the cached part. Tests you start on the page before this one are not counted here.</p>
<div class="table-wrap"><table class="table table--stack" data-short="Find a model"><thead><tr><th scope="col">Model</th><th scope="col">We counted</th><th scope="col">The provider counted</th><th scope="col">Result</th></tr></thead><tbody>
@foreach ($lines as $i => $l)<tr><td data-label="Model"><strong>{{ $l['model'] }}</strong><span class="sub">{{ $names[$l['provider']] ?? $l['provider'] }}, asked {{ $n($l['asked']) }} {{ \Illuminate\Support\Str::plural('time', $l['asked']) }}</span></td>
<td data-label="We counted">{{ $n($l['input']) }} in, {{ $n($l['output']) }} out @if ($l['unknown'])<span class="sub">{{ $n($l['unknown']) }} failed without a count</span>@endif</td>
<td data-label="The provider counted"><form class="ai-bill" method="POST" action="{{ route('platform.ai.books.bill') }}">@csrf<input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="provider" value="{{ $l['provider'] }}"><input type="hidden" name="model" value="{{ $l['model'] }}">
<label><span class="label">In</span><input class="input input--short" name="input_tokens" inputmode="numeric" pattern="[0-9]*" required value="{{ $l['bill']['input'] ?? '' }}"></label><label><span class="label">Out</span><input class="input input--short" name="output_tokens" inputmode="numeric" pattern="[0-9]*" required value="{{ $l['bill']['output'] ?? '' }}"></label><button class="btn btn--secondary btn--sm">Compare<span class="sr-only"> {{ $l['model'] }}</span></button></form></td>
<td data-label="Result">@isset($l['off'])<span class="badge {{ $l['off'] <= \App\Services\Ai\AiBooks::NORMAL ? 'badge--ok' : 'badge--bad' }}">{{ $l['off'] <= \App\Services\Ai\AiBooks::NORMAL ? 'Agrees' : $l['off'].'% apart' }}</span>@if ($l['off'] > \App\Services\Ai\AiBooks::NORMAL)<span class="sub">Is the same key used somewhere else?</span>@endif @else<span class="hint">Not compared yet</span>@endisset</td></tr>@endforeach
</tbody></table></div>
<p>Customers paid <strong>{{ \App\Services\Ai\AiCredits::display($charged) }} credits</strong> for answers in this month.</p>@endif</section>

<section class="sheet cal-sheet" aria-labelledby="b-own"><div class="cal-head"><h2 id="b-own">Our own books</h2><span class="badge {{ $wrong->isEmpty() && $wrongAnswers === 0 ? 'badge--ok' : 'badge--bad' }}">{{ $wrong->isEmpty() && $wrongAnswers === 0 ? 'Agree' : 'Look at this' }}</span></div>
<p class="hint">The credits of every customer must be the sum of everything that ever changed them, and every answer must have been paid once.</p>
@if ($wrong->isNotEmpty())<ul class="cal-list">@foreach ($wrong as $w)<li class="cal-row"><div class="cal-row__what"><strong>{{ $w->name }}</strong><span class="hint">has {{ \App\Services\Ai\AiCredits::display((int) $w->balance) }}, its history says {{ \App\Services\Ai\AiCredits::display((int) $w->total) }}</span></div></li>@endforeach</ul>@endif
@if ($wrongAnswers)<p>{{ $n($wrongAnswers) }} {{ \Illuminate\Support\Str::plural('answer', $wrongAnswers) }} of the last three months {{ $wrongAnswers === 1 ? 'has' : 'have' }} another price in the history.</p>@endif</section>

<section class="sheet cal-sheet" id="meaning" aria-labelledby="b-meaning"><div class="cal-head"><h2 id="b-meaning">Search by meaning</h2><span class="badge {{ ($chosen['on'] ?? false) ? 'badge--ok' : '' }}">{{ ($chosen['on'] ?? false) ? 'On' : 'Off' }}</span></div>
<p>Assistants with much knowledge find the right text also when a visitor uses other words or another language. Without it they search by words. OpenAI charges you a little for it; customers don’t pay credits for the search.</p>
@if ($chosen['on'] ?? false)<p class="hint">{{ $n($progress['ready']) }} of {{ $n($progress['published']) }} published texts are ready.</p>@endif
@if ($keys->isEmpty())<p class="hint">You need a key of OpenAI that is on and may see knowledge. <a class="link" href="{{ route('platform.ai.index') }}#providers">Look at your keys</a></p>@else
<form method="POST" action="{{ route('platform.ai.meaning') }}">@csrf @method('PUT')<label class="check"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @checked($chosen['on'] ?? false)><span>Search by meaning</span></label>
<div class="field"><label class="label" for="m-key">Key</label><select class="select" id="m-key" name="credential_id">@foreach ($keys as $id => $label)<option value="{{ $id }}" @selected((int) ($chosen['credential_id'] ?? 0) === (int) $id)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label class="label" for="m-model">Model</label><select class="select" id="m-model" name="model">@foreach (\App\Services\Ai\KnowledgeMeaning::MODELS as $m)<option @selected(($chosen['model'] ?? '') === $m)>{{ $m }}</option>@endforeach</select><p class="hint">The small one is cheaper and good enough for most.</p></div>
<div class="form-actions"><button class="btn">Save</button></div></form>@endif</section>
@endsection
