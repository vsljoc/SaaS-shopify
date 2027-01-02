@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'Chatbots · '.$assistant->name)
@section('content')
@php($full = $limit < 1 || $used >= $limit)
@php($ready = $assistant->active && ! $assistant->suspended && $assistant->active_release_id)
<div class="page-head"><div><a href="{{ route('ai.assistants.index', ['workspace' => $assistant->workspace_id]) }}">← AI assistants</a><h1>{{ $assistant->name }} on your websites</h1><p>Visitors get answers only from knowledge you marked as public and published. @tool('inbox') Your team answers in the <a class="link" href="{{ route('ai.inbox.index', ['workspace' => $assistant->workspace_id]) }}">chat inbox</a>. @endtool </p></div><a class="btn" href="#new-chatbot">Add to a website</a></div>
@include('partials.old-input') @include('partials.form-errors', ['form' => null])
@if (! $ready)<div class="alert alert--warn" role="note">{{ ! $assistant->active ? 'This assistant is switched off, so its chatbots do not answer.' : ($assistant->suspended ? 'Your plan has too few places, so this assistant is stopped and its chatbots do not answer.' : 'Nothing is published yet, so its chatbots cannot answer questions.') }} @tool('ai.knowledge') @if ($assistant->active && ! $assistant->suspended)<a class="link" href="{{ route('ai.knowledge.index', $assistant->id) }}">Add and publish knowledge</a> @endif @endtool </div>@endif
<section class="sheet cal-sheet">
<div class="cal-head"><h2>Chatbots</h2><span class="hint">{{ $limit === PHP_INT_MAX ? '' : $used.' of '.$limit.' in use' }}</span></div>
@if ($deployments->isEmpty())
<p class="cal-empty">Not on a website yet. @if (! $full)<a class="link" href="#new-chatbot">Add it to one</a>. @endif On a site or booking page you made here it appears by itself.</p>
@else
<ul class="cal-list" data-short="Find a chatbot">
@foreach ($deployments as $d)
@php($ownSite = $d->tenant_id ? $sites->firstWhere('id', $d->tenant_id) : null)
@php($onPages = $shownOn[$d->id] ?? collect())
@php($pagesOnly = $d->origin === \App\Services\Ai\WidgetDeployments::PAGES_ONLY)
@php($spent = $costs->monthUsed($d))
@php($pct = (int) $d->monthly_limit > 0 ? (int) min(100, round(100 * $spent / (int) $d->monthly_limit)) : 0)
<li class="cal-row" id="row-{{ $d->id }}">
<div class="cal-row__what">
<a class="cal-row__title" href="#chatbot-{{ $d->id }}">{{ $d->name }}</a>
<span class="hint cal-wrap">@if ($ownSite)On your site <a href="{{ $ownSite->publicUrl() }}" target="_blank" rel="noopener">{{ $ownSite->store_name }}</a>. Nothing to copy. It does not show in the editor or in previews.@elseif (! $pagesOnly) On {{ $d->origin }}@endif
@if ($onPages->isNotEmpty())On your booking {{ $onPages->count() === 1 ? 'page' : 'pages' }} @foreach ($onPages as $p)<a href="{{ \App\Services\Calendar\OwnAddress::link($p, 'book.page', $p->slug) }}" target="_blank" rel="noopener">{{ $p->title }}</a>{{ $p->is_active ? '' : ' (off)' }}{{ $loop->last ? '.' : ', ' }}@endforeach @elseif ($pagesOnly) On no booking page yet, so nobody sees it. Press Change and tick one.@endif</span>
@if (! $d->verified_at)<span class="error">Not checked yet: prove that the website is yours, then switch it on.</span>
@elseif (! $d->enabled)<span class="hint">Switched off, so visitors do not see it.</span>@endif
<div class="ai-budget">
<p><strong>This month:</strong> {{ \App\Services\Ai\AiCredits::display($spent) }} of {{ \App\Services\Ai\AiCredits::display($d->monthly_limit) }} credits ({{ $pct }}%)</p>
<span class="bill-meter" role="meter" aria-label="Monthly AI budget used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}"><span style="width: {{ $pct }}%" @class(['is-full' => $pct >= 100, 'is-near' => $pct >= 80 && $pct < 100])></span></span>
@if ($pct >= 100)<span class="error">Used up: until next month every chat goes to your team. Raise the limit to let the AI answer again.</span>@elseif ($pct >= 80)<span class="hint">Almost used up. When it is, chats go to your team.</span>@endif
</div>
</div>
<span class="cal-tags"><span @class(['badge', 'badge--ok' => $d->verified_at && $d->enabled && $ready, 'badge--warn' => ! $d->verified_at || ($d->enabled && ! $ready)])>{{ ! $d->verified_at ? 'Waits for the check' : (! $d->enabled ? 'Off' : ($ready ? 'On' : 'On, but cannot answer')) }}</span></span>
<div class="cal-row__do">
@if (! $ownSite && ! $pagesOnly && ! $d->verified_at)<a class="btn btn--sm" href="#verify-{{ $d->id }}">Check website</a>@endif
@if (! $ownSite && ! $pagesOnly)<a class="btn btn--secondary btn--sm" href="#script-{{ $d->id }}">Get the script</a>@endif
<a class="btn btn--secondary btn--sm" href="#chatbot-{{ $d->id }}">Change<span class="sr-only"> {{ $d->name }}</span></a>
<form method="POST" action="{{ route('ai.deployments.destroy', [$assistant->id, $d->id]) }}" data-confirm="{{ $ownSite ? 'It disappears from '.$ownSite->store_name : ($pagesOnly ? 'It leaves your booking pages' : 'It stops on '.$d->origin) }} at once, and chats that are open end. Its costs stay in your credit history." data-confirm-title="Remove “{{ $d->name }}”?" data-confirm-ok-label="Remove chatbot" data-confirm-danger>@csrf @method('DELETE')<input type="hidden" name="confirm" value="1"><button class="btn btn--ghost btn--sm">Remove<span class="sr-only"> {{ $d->name }}</span></button></form>
</div>
</li>
@endforeach
</ul>
@endif
<p class="hint">All your chatbots together use at most {{ config('ai_widget.workspace_daily_credits') }} credits a day and {{ config('ai_widget.workspace_monthly_credits') }} a month, and up to {{ config('ai_widget.request_credits') }} for one question. Days and months follow {{ config('app.timezone') }}. Failed AI attempts give their credits back but still count towards the limit, so nobody can wear it out for free.</p>
</section>
<section class="sheet ai-settings" id="new-chatbot" data-job="Add to a website" data-job-note="{{ $assistant->name }} answers the visitors there" data-job-size="wide" data-then="It is saved with your chatbots|On a site or booking page you made here it appears by itself; on another website you add a DNS record and one line first">
<h2 data-job-hide>Add to a website</h2>
<x-needs :items="$full ? [['ok' => false, 'text' => $limit < 1 ? 'Your plan does not include chatbots on websites. Ask the platform administrator to add them.' : 'All '.$limit.' chatbots of your plan are in use. Remove one you do not need, or change the plan.']] : []" />
@include('ai.partials.chatbot-form', ['d' => null])
</section>
@foreach ($deployments as $d)
@php($ownSite = $d->tenant_id ? $sites->firstWhere('id', $d->tenant_id) : null)
<section class="sheet ai-settings" id="chatbot-{{ $d->id }}" data-job="{{ $d->name }}" data-job-note="After saving, chats that are open start again" data-job-size="wide" data-job-edit>
<h2 data-job-hide>{{ $d->name }}</h2>
@include('ai.partials.chatbot-form', ['d' => $d])
</section>
@if (! $ownSite && $d->origin !== \App\Services\Ai\WidgetDeployments::PAGES_ONLY)
@php($host = parse_url($d->origin, PHP_URL_HOST))
<section class="sheet ai-settings" id="verify-{{ $d->id }}" data-job="Check website" data-job-note="Proves that {{ $host }} is yours" @if ($errors->has('origin') && old('_form') === 'verify-'.$d->id) data-job-open @endif>
<h2 data-job-hide>Check {{ $host }}</h2>
@include('partials.form-errors', ['form' => 'verify-'.$d->id])
@if ($d->verified_at)<div class="alert alert--ok" role="note">This website is checked. You only do it again after changing the address.</div>@endif
<p>Add this TXT record where you manage the domain, then press the button below.</p>
<div class="ai-copy"><label class="label" for="dns-name-{{ $d->id }}">Name</label><div class="cal-feed-link"><input class="input" id="dns-name-{{ $d->id }}" value="_studio-chat.{{ $host }}" readonly onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#dns-name-{{ $d->id }}">Copy</button></div></div>
<div class="ai-copy"><label class="label" for="dns-value-{{ $d->id }}">Value</label><div class="cal-feed-link"><input class="input" id="dns-value-{{ $d->id }}" value="studio-chat={{ $d->id }}.{{ $d->verification_token }}" readonly onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#dns-value-{{ $d->id }}">Copy</button></div></div>
<p class="hint">Some providers want the name without your domain: then only <code>_studio-chat</code> and what stands before the domain. A new record can take up to an hour to show.</p>
<form method="POST" action="{{ route('ai.deployments.verify', [$assistant->id, $d->id]) }}">@csrf<input type="hidden" name="_form" value="verify-{{ $d->id }}"><div class="form-actions"><button class="btn">Check now</button></div></form>
</section>
<section class="sheet ai-settings" id="script-{{ $d->id }}" data-job="Get the script" data-job-note="One line for {{ $host }}">
<h2 data-job-hide>The script for {{ $host }}</h2>
@if (! $d->verified_at)<div class="alert alert--warn" role="note">It shows nothing until the website is checked and the chatbot is on. <a class="link" href="#verify-{{ $d->id }}" data-job-close>Check website</a></div>
@elseif (! $d->enabled)<div class="alert alert--warn" role="note">The chatbot is off, so the script shows nothing yet.</div>@endif
<div class="ai-copy"><label class="label" for="embed-{{ $d->id }}">Paste it just before &lt;/body&gt; on every page</label>
<textarea id="embed-{{ $d->id }}" class="input ai-embed-code" rows="4" readonly spellcheck="false">&lt;script async src="{{ url('/widget/v1.js') }}" data-chatbot="{{ $d->id }}" data-position="{{ $d->position }}"&gt;&lt;/script&gt;</textarea>
<button type="button" class="btn btn--secondary" data-copy="#embed-{{ $d->id }}">Copy the script</button></div>
<p class="hint">If the website uses a Content Security Policy, allow {{ request()->getSchemeAndHttpHost() }} in script-src, frame-src and connect-src.</p>
</section>
@endif
@endforeach
@endsection
