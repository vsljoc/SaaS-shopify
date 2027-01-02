{{-- Platform console: AI provider keys, the models that answer, their prices, and credits of customers. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'editor-ai'])
@section('title', 'AI providers & credits')
@php
    $credit = fn ($value): string => \App\Services\Ai\AiCredits::display((int) $value);
    $providers = ['openai' => 'OpenAI', 'anthropic' => 'Anthropic'];
    $keys = $credentials->keyBy('id');
    $live = $models->filter(fn ($m) => $m->enabled && ($keys[$m->credential_id]->enabled ?? false));
    $noKey = [['ok' => false, 'text' => 'A model needs a key of the provider that runs it. Add a key first.', 'fix' => ['Add a key', '#new-key']]];
    $noModel = [['ok' => false, 'text' => 'Individual prices are for one model. Add a model first.', 'fix' => ['Add a model', '#new-model']]];
    $twice = $workspaces->countBy('name');
@endphp
@section('content')
<div class="page-head"><div><h1>AI providers &amp; credits</h1><p>The keys and models behind every assistant and the editor, what they cost your customers, and the credits you give.</p></div><a class="btn btn--secondary" href="{{ route('platform.ai.books') }}">Check the bill</a>@tool('credits')<a class="btn btn--secondary" href="{{ route('ai.usage') }}">Usage history</a>@endtool</div>
@include('partials.old-input') @include('partials.form-errors', ['form' => null])
@if ($legacy)
<section class="sheet cal-sheet ai-next"><h2>There is a key from the old editor settings</h2><p>Bring it over once. It is not shown, and it stays off until you set its prices and switch it on.</p><form method="POST" action="{{ route('platform.ai.import') }}">@csrf<button class="btn">Bring the key over</button></form></section>
@endif
@if ($live->isEmpty())
<section class="sheet cal-sheet ai-next"><h2>Nothing answers yet</h2><p>{{ $credentials->isEmpty() ? 'Add a key from OpenAI or Anthropic first, then a model that uses it.' : ($models->isEmpty() ? 'You have a key. Add a model that uses it, then test it.' : 'A model answers only when the model and its key are both on.') }} Until then every assistant and the editor helper stay silent.</p>@if ($credentials->isEmpty())<a class="btn" href="#new-key">Add a key</a>@elseif ($models->isEmpty())<a class="btn" href="#new-model">Add a model</a>@endif</section>
@endif

<x-pages :of="['keys' => 'Keys', 'models' => 'Models', 'pricing' => 'Prices for one person', 'credits' => 'Credits', 'changes' => 'Last changes']" />
<section data-page="keys" class="sheet cal-sheet" id="providers"><div class="cal-head"><h2>Keys</h2><a class="btn btn--secondary btn--sm" href="#new-key">Add a key</a></div>
@if ($credentials->isEmpty())<p class="cal-empty">No keys yet.</p>@else
<ul class="cal-list" data-short="Find in this list">
@foreach ($credentials as $c)
<li class="cal-row" id="row-key-{{ $c->id }}"><div class="cal-row__what"><a class="cal-row__title" href="#key-{{ $c->id }}">{{ $c->label }}</a><span class="hint">{{ $providers[$c->provider] ?? $c->provider }}, {{ $c->knowledge_consent ? 'for the editor and chatbots' : 'for the editor only' }}</span>
@if ($c->health === 'credential_error')<span class="error">The provider refuses this key. Enter a new one.</span>@endif</div>
<span class="cal-tags"><span @class(['badge', 'badge--ok' => $c->enabled])>{{ $c->enabled ? 'On' : 'Off' }}</span><span @class(['badge', 'badge--ok' => $c->health === 'healthy', 'badge--bad' => ! in_array($c->health, ['healthy', 'untested'], true)])>{{ \App\Http\Controllers\PlatformAiController::healthWords((string) $c->health) }}</span></span>
<div class="cal-row__do"><a class="btn btn--ghost btn--sm" href="#key-{{ $c->id }}">Change<span class="sr-only"> {{ $c->label }}</span></a></div></li>
@endforeach
</ul>@endif
</section>

<section data-page="models" class="sheet cal-sheet" id="models"><div class="cal-head"><h2>Models</h2><a class="btn btn--secondary btn--sm" href="#new-model">Add a model</a></div>
<p class="hint">The lowest number is asked first. When it fails, the next one is tried, up to three. Prices are credits for one million tokens.</p>
@if ($models->isEmpty())<p class="cal-empty">No models yet.</p>@else
<ul class="cal-list" data-short="Find in this list">
@foreach ($models as $m)
@php($c = $keys[$m->credential_id] ?? null)
<li class="cal-row" id="row-model-{{ $m->id }}"><div class="cal-row__what"><a class="cal-row__title" href="#model-{{ $m->id }}">{{ $m->label }}</a><span class="hint">{{ $m->model }}, number {{ $m->priority }}{{ $m->model_group === 'advanced' ? ', advanced plans only' : '' }}. {{ $credit($m->input_rate) }} in, {{ $credit($m->cached_rate) }} cached, {{ $credit($m->output_rate) }} out.</span>
@if ($m->enabled && ! ($c->enabled ?? false))<span class="error">It does not answer: its key{{ $c ? ' '.$c->label : '' }} is off.</span>@endif
@if ($m->enabled && (int) $m->input_rate === 0 && (int) $m->output_rate === 0)<span class="error">Its price is 0, so customers use it for free.</span>@endif</div>
<span class="cal-tags"><span @class(['badge', 'badge--ok' => $m->enabled && ($c->enabled ?? false), 'badge--warn' => $m->enabled && ! ($c->enabled ?? false)])>{{ $m->enabled ? 'On' : 'Off' }}</span></span>
<div class="cal-row__do">
@if ($c?->consent)<form method="POST" action="{{ route('platform.ai.models.test', $m->id) }}" data-confirm="One short sample question goes to {{ $providers[$c->provider] ?? $c->provider }}. They may charge your account a little for it. Your customers pay nothing." data-confirm-title="Test {{ $m->label }}?" data-confirm-ok-label="Send the question">@csrf<button class="btn btn--secondary btn--sm">Test<span class="sr-only"> {{ $m->label }}</span></button></form>@endif
<a class="btn btn--ghost btn--sm" href="#model-{{ $m->id }}">Change<span class="sr-only"> {{ $m->label }}</span></a></div></li>
@endforeach
</ul>@endif
</section>

<section data-page="pricing" class="sheet cal-sheet" id="pricing"><div class="cal-head"><h2>Prices for one person</h2><a class="btn btn--secondary btn--sm" href="#new-price">Set a price</a></div>
@if ($overrides->isEmpty())<p class="cal-empty">Everybody pays the prices of the models.</p>@else
<ul class="cal-list" data-short="Find in this list">
@foreach ($overrides as $o)
<li class="cal-row"><div class="cal-row__what"><span class="cal-row__title">{{ $o->email }}</span><span class="hint">{{ $o->label }}: {{ $credit($o->input_rate) }} in, {{ $credit($o->cached_rate) }} cached, {{ $credit($o->output_rate) }} out</span></div>
<div class="cal-row__do"><form method="POST" action="{{ route('platform.ai.overrides.destroy', $o->id) }}" data-confirm="{{ $o->email }} pays the normal prices of {{ $o->label }} from the next request. What was charged before stays as it is." data-confirm-title="Remove this price?" data-confirm-ok-label="Remove price" data-confirm-danger>@csrf @method('DELETE')<button class="btn btn--secondary btn--sm">Remove<span class="sr-only"> the price of {{ $o->email }}</span></button></form></div></li>
@endforeach
</ul>@endif
</section>

<section data-page="credits" class="sheet cal-sheet" id="credits"><div class="cal-head"><h2>Credits</h2><a class="btn btn--secondary btn--sm" href="#give-credits">Give credits</a></div>
<ul class="cal-list" data-short="Find in this list"><li class="cal-row"><div class="cal-row__what"><span class="cal-row__title">Buying credits from the wallet</span><span class="hint">{{ ($purchase['enabled'] ?? false) ? 'Customers get '.($purchase['credits_per_rupee'] ?? 1).' '.\Illuminate\Support\Str::plural('credit', (int) ($purchase['credits_per_rupee'] ?? 1)).' for ₹1 and confirm each purchase.' : 'Customers can’t buy credits. They only have what their plan and you give them.' }}</span></div>
<span class="cal-tags"><span @class(['badge', 'badge--ok' => $purchase['enabled'] ?? false])>{{ ($purchase['enabled'] ?? false) ? 'On' : 'Off' }}</span></span><div class="cal-row__do"><a class="btn btn--ghost btn--sm" href="#buying">Change<span class="sr-only"> buying credits</span></a></div></li></ul>
</section>

<section data-page="changes" class="sheet cal-sheet" id="audit"><details open><summary><h2 style="display:inline">Last changes here</h2></summary>
@if ($audits->isEmpty())<p class="cal-empty">No changes yet.</p>@else
<ul class="cal-list" data-short="Find in this list">
@foreach ($audits as $a)
<li class="cal-row"><div class="cal-row__what"><span>{{ \App\Http\Controllers\PlatformAiController::AUDIT[$a->action] ?? \Illuminate\Support\Str::headline($a->action) }}</span><span class="hint">{{ $a->name ?? 'Unknown' }}, {{ \Illuminate\Support\Carbon::parse($a->created_at)->format('j M Y, g:i a') }}</span></div></li>
@endforeach
</ul>@endif
</details></section>

{{-- Jobs --}}
@foreach ($credentials->concat([null]) as $c)
<section class="sheet cal-sheet" id="{{ $c ? 'key-'.$c->id : 'new-key' }}" data-job="{{ $c->label ?? 'Add a key' }}" data-job-note="{{ $c ? 'A key of '.($providers[$c->provider] ?? $c->provider) : 'From your account at OpenAI or Anthropic' }}" @if ($c) data-job-edit @else data-then="The key is saved locked and is never shown again|Next: add a model that uses it" @endif>
<h2 data-job-hide>{{ $c->label ?? 'Add a key' }}</h2>
@include('platform.partials.ai-key')
</section>
@endforeach
@foreach ($models->concat([null]) as $m)
<section class="sheet cal-sheet" id="{{ $m ? 'model-'.$m->id : 'new-model' }}" data-job="{{ $m->label ?? 'Add a model' }}" data-job-note="{{ $m ? 'New prices count from the next request' : 'It answers in chatbots and helps in the editor' }}" @if ($m) data-job-edit @else data-then="It is saved to your models|Next: test it with one sample question" @endif>
<h2 data-job-hide>{{ $m->label ?? 'Add a model' }}</h2>
@if ($credentials->isEmpty())<x-needs :items="$noKey" />@endif
@include('platform.partials.ai-model')
</section>
@endforeach
<section class="sheet cal-sheet" id="new-price" data-job="Set a price for one person" data-job-note="Counts instead of the normal price of that model" data-then="It counts from their next request|What was charged before stays as it is">
<h2 data-job-hide>Set a price for one person</h2>
@if ($models->isEmpty())<x-needs :items="$noModel" />@endif
@include('partials.form-errors', ['form' => 'price'])
<form method="POST" action="{{ route('platform.ai.overrides.store') }}">@csrf<input type="hidden" name="_form" value="price">
<div data-step="Who, and which model"><div class="ai-form-grid">
<label>Their email address<input class="input" type="email" name="email" maxlength="255" required data-miss="Write the email address they sign in with" autocomplete="off"></label>
<label>Model<select class="input" name="model_id" required>@foreach ($models as $m)<option value="{{ $m->id }}">{{ $m->label }}</option>@endforeach</select></label></div></div>
<div data-step="Prices">@include('platform.partials.ai-rates', ['of' => null])</div>
<div class="form-actions"><button class="btn">Save price</button></div></form>
</section>
<section class="sheet cal-sheet" id="give-credits" data-job="Give credits" data-job-note="They don’t run out by date" data-final data-then="The account has the credits at once|Your name and the reason are kept">
<h2 data-job-hide>Give credits</h2>
@include('partials.form-errors', ['form' => 'credits'])
<form method="POST" action="{{ route('platform.ai.grants') }}">@csrf<input type="hidden" name="_form" value="credits"><input type="hidden" name="reference" value="{{ \Illuminate\Support\Str::uuid() }}">
<div data-step="To whom, and how many"><div class="ai-form-grid">
<label>Account<select class="input" name="workspace_id" required data-miss="Choose who gets the credits"><option value="">Choose an account</option>@foreach ($workspaces as $w)<option value="{{ $w->id }}">{{ $w->name }}{{ $twice[$w->name] > 1 ? ' ('.substr((string) $w->id, 0, 8).')' : '' }}</option>@endforeach</select></label>
<label>Credits<input class="input" type="number" name="credits" min="0.000001" max="9999999" step="0.000001" inputmode="decimal" required data-miss="Write how many credits" data-low="More than 0" data-warn-over="100000" data-warn="That is a lot. Check the number"></label></div></div>
<div data-step="Why"><div class="ai-form-grid"><label class="ai-form-grid__wide">Reason<input class="input" name="reason" maxlength="250" required data-miss="Write why, so you can look it up later" placeholder="Welcome credits"></label></div></div>
<div class="form-actions"><button class="btn">Give credits</button></div></form>
</section>
<section class="sheet cal-sheet" id="buying" data-job="Buying credits" data-job-note="Paid from the customer’s wallet" data-job-edit>
<h2 data-job-hide>Buying credits</h2>
@include('partials.form-errors', ['form' => 'buying'])
<form method="POST" action="{{ route('platform.ai.purchase-settings') }}">@csrf @method('PUT')<input type="hidden" name="_form" value="buying">
<div class="ai-form-grid"><label>Credits for ₹1<input class="input" name="credits_per_rupee" type="number" min="1" max="100000" step="1" value="{{ $purchase['credits_per_rupee'] ?? 1 }}" required data-miss="Write how many credits ₹1 buys"></label>
<label class="ai-form-grid__wide"><input type="checkbox" name="enabled" value="1" @checked($purchase['enabled'] ?? false) data-warn-off="Nobody can buy credits once you save"> Customers can buy credits. The held part of a wallet can’t be spent on them</label></div>
<div class="form-actions"><button class="btn">Save</button></div></form>
</section>
@endsection
