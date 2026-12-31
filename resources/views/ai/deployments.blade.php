@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'Deployments · '.$assistant->name)
@section('content')
<div class="page-head"><div>@tool('ai.playground') <a href="{{ route('ai.playground.index', $assistant->id) }}">← Playground</a> @else <a href="{{ route('ai.assistants.index', ['workspace' => $assistant->workspace_id]) }}">← AI assistants</a> @endtool <h1>{{ $assistant->name }} deployments</h1><p>Add a chatbot to your website. Visitors can use only published public knowledge. @tool('inbox') Chats are answered in the <a href="{{ route('ai.inbox.index', ['workspace' => $assistant->workspace_id]) }}">chat inbox</a>. @endtool </p></div></div>
<section class="sheet ai-settings"><h2>Connect your website</h2>@tool('connections') <p><strong>A site you built here:</strong> choose it below, enable chat and save. The chatbot appears on the site by itself.</p> @endtool<p><strong>Any other website:</strong> register its exact HTTPS address, verify the DNS record, then enable chat and copy the script. Subdomains such as www are separate addresses.</p><p>Chat uses the latest published public release.</p><p>Visitor requests use workspace credits at platform model rates; individual user discounts do not apply. Failed provider attempts release credits but still consume their estimated spending allowance to limit abuse.</p><p class="hint">Platform ceilings: {{ config('ai_widget.workspace_daily_credits') }} credits/workspace/day, {{ config('ai_widget.workspace_monthly_credits') }}/month, {{ config('ai_widget.request_credits') }}/request. Up to {{ config('ai_widget.concurrent_requests') }} simultaneous requests. Budget periods use {{ config('app.timezone') }}. Domain restrictions do not authenticate visitors.</p></section>
@include('partials.old-input') @include('partials.form-errors', ['form' => null])
@foreach($deployments->concat([null]) as $d)
<section class="sheet ai-settings"><h2>{{ $d?->name ?? 'New deployment' }}</h2>
@php($ownSite = $d?->tenant_id ? $sites->firstWhere('id', $d->tenant_id) : null)
@if($d)<p>{{ $d->enabled ? 'Enabled, subject to plan and usage limits' : 'Paused' }} · {{ $ownSite ? 'On your site '.$ownSite->store_name : ($d->verified_at ? 'Origin verified' : 'Verification required') }}</p>@endif
@include('partials.form-errors', ['form' => $d->id ?? 'new'])
<form method="POST" action="{{ $d ? route('ai.deployments.update', [$assistant->id, $d->id]) : route('ai.deployments.store', $assistant->id) }}">@csrf @if($d) @method('PUT') @endif <input type="hidden" name="_form" value="{{ $d->id ?? 'new' }}">
<div class="ai-form-grid">
<label>Name<input class="input" name="name" maxlength="100" value="{{ $d?->name }}" required></label>
<label>Show it on<select class="input" name="site" data-chat-site><option value="">Another website</option>@foreach ($sites as $s)<option value="{{ $s->id }}" @selected($ownSite?->id === $s->id)>{{ $s->store_name }} ({{ $s->platform_host }})</option>@endforeach</select></label>
<label data-chat-origin>Address of the other website<input class="input" name="origin" maxlength="255" value="{{ $ownSite ? '' : $d?->origin }}" placeholder="https://www.example.com"></label>
<label>Greeting<input class="input" name="greeting" maxlength="250" data-look="greeting" value="{{ $d?->greeting ?? 'Hello! Ask me about this business.' }}" required></label>
<label>Daily credits cap<input class="input" name="daily_limit" type="number" step="0.000001" min="1" max="{{ config('ai_widget.workspace_daily_credits') }}" value="{{ $d ? \App\Services\Ai\AiCredits::display($d->daily_limit) : 10 }}" required></label>
<label>Monthly credits cap<input class="input" name="monthly_limit" type="number" step="0.000001" min="1" max="{{ config('ai_widget.workspace_monthly_credits') }}" value="{{ $d ? \App\Services\Ai\AiCredits::display($d->monthly_limit) : 100 }}" required></label>
<label>AI replies per chat<input class="input" name="chat_ai_replies" type="number" min="1" max="{{ \App\Services\Ai\ChatCostGuard::MAX_CHAT_REPLIES }}" value="{{ $d->chat_ai_replies ?? 30 }}" required></label>
<label>AI replies per visitor per hour<input class="input" name="visitor_hourly_replies" type="number" min="1" max="{{ \App\Services\Ai\ChatCostGuard::MAX_HOURLY_REPLIES }}" value="{{ $d->visitor_hourly_replies ?? 20 }}" required></label>
</div>
@if ($d)
@php($used = $costs->monthUsed($d))
@php($pct = (int) $d->monthly_limit > 0 ? (int) min(100, round(100 * $used / (int) $d->monthly_limit)) : 0)
<div class="ai-budget">
<p><strong>This month:</strong> {{ \App\Services\Ai\AiCredits::display($used) }} of {{ \App\Services\Ai\AiCredits::display($d->monthly_limit) }} credits ({{ $pct }}%)</p>
<span class="bill-meter" role="meter" aria-label="Monthly AI budget used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}"><span style="width: {{ $pct }}%" @class(['is-full' => $pct >= 100, 'is-near' => $pct >= 80 && $pct < 100])></span></span>
</div>
@endif
<p class="hint">When a cap is reached, the chat goes to your team as if the visitor had asked for a person; visitors do not see a limit. You get an email at 80% of the monthly cap and when it runs out.</p>
@php($c = \App\Services\Ai\WidgetLook::colours($d ?? (object) ['theme' => 'teal', 'accent' => null]))
<fieldset class="ai-setting-card" data-chat-look><legend>Look</legend>
<div class="ai-look">
<div class="ai-form-grid">
<label>Title<input class="input" name="title" maxlength="60" value="{{ $d?->title }}" placeholder="{{ $d?->name ?? 'Your business name' }}" data-look="title"></label>
<label>Line under the title<input class="input" name="subtitle" maxlength="120" value="{{ $d?->subtitle }}" placeholder="{{ $d ? \App\Services\Ai\WidgetLook::subtitle((object) ['subtitle' => null, 'ai_replies' => $d->ai_replies]) : 'AI assistant · a person can take over' }}" data-look="subtitle"></label>
<label>Text on the chat button<input class="input" name="launcher_label" maxlength="40" value="{{ $d?->launcher_label }}" placeholder="{{ \App\Services\Ai\WidgetLook::LAUNCHER }}" data-look="launcher"></label>
<label>Position<select class="input" name="position" data-look="position"><option value="right" @selected(($d?->position ?? 'right') === 'right')>Bottom right</option><option value="left" @selected($d?->position === 'left')>Bottom left</option></select></label>
<label>Colour<select class="input" name="theme" data-look="theme">@foreach (\App\Services\Ai\WidgetLook::THEMES as $key => $hex)<option value="{{ $key }}" data-hex="{{ $hex }}" @selected(($d?->theme ?? 'teal') === $key)>{{ ucfirst($key) }}</option>@endforeach</select></label>
<label class="ai-look__own"><span><input type="checkbox" name="own_colour" value="1" @checked($d?->accent) data-look="own"> Use my own colour</span><input class="input" type="color" name="accent" value="{{ $d?->accent ?? $c['accent'] }}" aria-label="Your own colour" data-look="accent"></label>
</div>
<div class="ai-look__preview" aria-hidden="true" data-look-preview style="--chat: {{ $c['accent'] }}; --chat-on: {{ $c['on'] }}">
<div class="ai-look__window"><div class="ai-look__head"><strong data-look-title>{{ $d ? \App\Services\Ai\WidgetLook::title($d) : 'Your business name' }}</strong><span data-look-subtitle>{{ $d ? \App\Services\Ai\WidgetLook::subtitle($d) : 'AI assistant · a person can take over' }}</span></div><p data-look-greeting>{{ $d?->greeting ?? 'Hello! Ask me about this business.' }}</p></div>
<span class="ai-look__button" data-look-launcher>{{ $d?->launcher_label ?: \App\Services\Ai\WidgetLook::LAUNCHER }}</span>
</div>
</div>
<p class="hint">Text on your colour turns dark or white by itself, so it stays readable. Changes reach your website within a minute, without a new script.</p>
</fieldset>
@php($quick = $d ? \App\Services\Ai\WebChats::quickReplies($d) : \App\Services\Ai\WebChats::defaultQuickReplies())
<fieldset class="ai-setting-card"><legend>Chat</legend>
<p><input type="hidden" name="ai_replies" value="0"><label><input type="checkbox" name="ai_replies" value="1" @checked($d?->ai_replies ?? true)> The AI answers first. @tool('inbox') Visitors can always ask for a person, and the chat goes to your team when the AI has no answer. @else Chats cannot go to your team right now, because the chat inbox is switched off. @endtool </label></p>
<div class="ai-form-grid">
@foreach (['ask_name' => 'Ask for the visitor\'s name', 'ask_email' => 'Ask for the visitor\'s email', 'ask_phone' => 'Ask for the visitor\'s phone number'] as $field => $label)
<label>{{ $label }}<select class="input" name="{{ $field }}">@foreach (\App\Services\Ai\WebChats::ASK as $value => $text)<option value="{{ $value }}" @selected(($d?->{$field} ?? ($field === 'ask_phone' ? 'off' : 'optional')) === $value)>{{ $text }}</option>@endforeach</select></label>
@endforeach
<label>Message when the chat goes to your team<input class="input" name="handover_message" maxlength="500" value="{{ $d?->handover_message }}" placeholder="{{ \App\Services\Ai\WebChats::DEFAULT_HANDOVER }}"></label>
</div>
<p><strong>Your own questions</strong> — up to {{ \App\Services\Ai\WebChats::MAX_FIELDS }}, asked together with these details.</p>
@php($own = array_values($d ? \App\Services\Ai\WebChats::fields($d) : []))
<div class="ai-quick">
@for ($i = 0; $i < \App\Services\Ai\WebChats::MAX_FIELDS; $i++)
@php($f = $own[$i] ?? ['label' => '', 'type' => 'text', 'options' => [], 'required' => false])
<div class="ai-quick__row ai-quick__row--field">
<input class="input" name="fields[{{ $i }}][label]" maxlength="80" value="{{ $f['label'] }}" placeholder="{{ $i === 0 ? 'Order number' : 'Question' }}" aria-label="Own question {{ $i + 1 }}">
<select class="input" name="fields[{{ $i }}][type]" aria-label="Own question {{ $i + 1 }} type"><option value="text">Text</option><option value="choice" @selected($f['type'] === 'choice')>Choose from a list</option></select>
<input class="input" name="fields[{{ $i }}][options]" maxlength="500" value="{{ implode(', ', $f['options']) }}" placeholder="Choices, separated by commas" aria-label="Own question {{ $i + 1 }} choices">
<label><input type="checkbox" name="fields[{{ $i }}][required]" value="1" @checked($f['required'])> Required</label>
</div>
@endfor
</div>
<p class="hint">Details are asked once, after the visitor's first message. Required details give you more contacts but fewer chats.</p>
<p><strong>Quick replies</strong> — up to 8 buttons shown before the visitor writes. Leave a label empty to remove a row. A link can point to your booking page.</p>
<div class="ai-quick">
@for ($i = 0; $i < 8; $i++)
@php($q = $quick[$i] ?? ['type' => 'message', 'label' => '', 'value' => ''])
<div class="ai-quick__row">
<select class="input" name="quick_replies[{{ $i }}][type]" aria-label="Quick reply {{ $i + 1 }} type">@foreach (\App\Services\Ai\WebChats::QUICK_TYPES as $value => $text)<option value="{{ $value }}" @selected($q['type'] === $value)>{{ $text }}</option>@endforeach</select>
<input class="input" name="quick_replies[{{ $i }}][label]" maxlength="40" value="{{ $q['label'] }}" placeholder="Button label" aria-label="Quick reply {{ $i + 1 }} label">
<input class="input" name="quick_replies[{{ $i }}][value]" maxlength="500" value="{{ $q['value'] }}" placeholder="Message to send, or https:// link" aria-label="Quick reply {{ $i + 1 }} message or link">
</div>
@endfor
</div>
</fieldset>
@php($bookingValue = $d?->booking_event_type_id ? 'type:'.$d->booking_page_id.':'.$d->booking_event_type_id : ($d?->booking_page_id ? 'page:'.$d->booking_page_id : ''))
@if (! app(\App\Services\ToolSwitches::class)->on('calendar'))
<input type="hidden" name="booking" value="{{ $bookingValue }}">
@else
<fieldset class="ai-setting-card"><legend>Booking</legend>
<label>“Book a time” opens<select class="input" name="booking">
<option value="">No booking button</option>
@foreach ($bookingPages as $bp)
<optgroup label="{{ $bp->title }}">
<option value="page:{{ $bp->id }}" @selected($bookingValue === 'page:'.$bp->id)>{{ $bp->title }}: all meeting types</option>
@foreach ($bp->eventTypes as $et)<option value="type:{{ $bp->id }}:{{ $et->id }}" @selected($bookingValue === 'type:'.$bp->id.':'.$et->id)>{{ $bp->title }}: {{ $et->title }}</option>@endforeach
</optgroup>
@endforeach
</select></label>
<p class="hint">Visitors get a “Book a time” button, and asking to book (“can I book a call?”) shows it straight away without using AI credits. Their name and email are filled in for them. Bookings made from the chat appear in it. You can also add a quick reply that opens the booking page.@if ($bookingPages->isEmpty()) Create a booking page in Calendar first.@endif</p>
</fieldset>
@endif
@php($hrs = is_string($d?->hours) ? json_decode($d->hours, true) : null)
<fieldset class="ai-setting-card ai-hours"><legend>Business hours</legend>
<p><input type="hidden" name="hours_enabled" value="0"><label><input type="checkbox" name="hours_enabled" value="1" @checked($hrs !== null || $d?->schedule_id)> Set the hours your team answers chats</label></p>
<p class="hint">Outside these hours the AI still replies. When a visitor asks for a person, they see your offline message with the hours instead, at most once every {{ \App\Services\Ai\BusinessHours::OFFLINE_GAP_HOURS }} hours.</p>
@if ($schedules->isNotEmpty())
<label>Which hours<select class="input" name="hours_schedule" data-chat-hours><option value="">Hours set here, only for this chatbot</option>@foreach ($schedules as $s)<option value="{{ $s->id }}" @selected((int) $d?->schedule_id === $s->id)>Calendar: {{ $s->name }}{{ $schedules->pluck('user_id')->unique()->count() > 1 ? ' · '.$s->user?->name : '' }} ({{ $s->timezone }})</option>@endforeach</select></label>
<p class="hint">Calendar hours come from @tool('calendar') <a href="{{ route('calendar.availability', ['workspace' => $assistant->workspace_id]) }}">your availability</a>. @else your availability. @endtool  Change them once and the chatbot follows, special dates included. Personal days off do not close the chat.</p>
@endif
<div data-chat-own-hours>
<label>Time zone<select class="input" name="timezone">@foreach (\DateTimeZone::listIdentifiers() as $tz)<option value="{{ $tz }}" @selected(($d?->timezone ?? 'Asia/Kolkata') === $tz)>{{ $tz }}</option>@endforeach</select></label>
<div class="ai-hours__days">
@foreach (\App\Services\Ai\BusinessHours::DAYS as $key => $day)
@php($range = $hrs[$key] ?? null)
@php($rows = $range === null ? [['from' => '09:00', 'to' => '18:00']] : array_map(fn ($x) => ['from' => $x[0], 'to' => $x[1]], is_array($range[0] ?? null) ? $range : [$range]))
<div class="ai-hours__day">
<label><input type="checkbox" name="hours[{{ $key }}][open]" value="1" @checked($hrs === null ? ! in_array($key, ['sat', 'sun'], true) : $range !== null)> {{ $day }}</label>
@include('calendar.partials.ranges', ['name' => 'hours['.$key.'][ranges]', 'ranges' => $rows, 'label' => $day, 'keys' => ['from', 'to'], 'time' => true])
</div>
@endforeach
</div>
<p class="hint">Add hours to a day for breaks or split shifts. A range that ends before it starts, such as 22:00 to 06:00, runs past midnight.</p>
</div>
<label>Offline message<input class="input" name="offline_message" maxlength="500" value="{{ $d?->offline_message }}" placeholder="{{ \App\Services\Ai\BusinessHours::DEFAULT_OFFLINE }}"></label>
<p class="hint">{hours} becomes your hours, such as "Mon–Fri 09:00–18:00 (Asia/Kolkata)".</p>
</fieldset>
<p><label><input type="checkbox" name="enabled" value="1" @checked($d?->enabled)> Enable visitor chat after verification</label></p>
<p><label><input type="checkbox" name="consent" value="1" required> I authorize visitor questions and published public excerpts to be sent to configured AI providers and charged to this workspace within these caps.</label></p>
<button class="btn">Save deployment</button><p class="hint">Saving revokes existing sessions. Changing another website's address requires verification again. Uncheck Enable and save to pause.</p></form>
@if($d)
@if ($ownSite)
<p class="hint">Nothing to copy: the chatbot shows on <a href="{{ $ownSite->publicUrl() }}" target="_blank" rel="noopener">{{ $ownSite->store_name }}</a> while it is enabled. It does not show in the editor or in previews.</p>
@else
<details class="ai-setting-card" @if(!$d->verified_at) open @endif><summary>Verify website ownership</summary><p>Create this DNS TXT record:</p><p>Name: <code>_studio-chat.{{ parse_url($d->origin, PHP_URL_HOST) }}</code></p><p>Value: <code class="ai-embed-code">studio-chat={{ $d->id }}.{{ $d->verification_token }}</code></p><p class="hint">Your DNS provider may ask for a name relative to your domain. Local development allows localhost/127.0.0.1 verification without DNS.</p><form method="POST" action="{{ route('ai.deployments.verify', [$assistant->id, $d->id]) }}">@csrf<button class="btn btn--secondary">Check DNS verification</button></form></details>
<label for="embed-{{ $d->id }}">Copy this script before your website's &lt;/body&gt;</label>
<textarea id="embed-{{ $d->id }}" class="input ai-embed-code" rows="4" readonly spellcheck="false">&lt;script async src="{{ url('/widget/v1.js') }}" data-chatbot="{{ $d->id }}" data-position="{{ $d->position }}"&gt;&lt;/script&gt;</textarea>
<p class="hint">Studio must have a publicly reachable HTTPS URL. Localhost only works on your computer. For Content Security Policy, allow {{ request()->getSchemeAndHttpHost() }} in script-src, frame-src and connect-src. The launcher uses inline styles.</p>
@endif
<form method="POST" action="{{ route('ai.deployments.destroy', [$assistant->id, $d->id]) }}">@csrf @method('DELETE')<label><input type="checkbox" name="confirm" value="1" required> Remove this deployment and revoke all its sessions</label> <button class="btn btn--secondary">Remove deployment</button></form>
@endif
</section>
@endforeach
@endsection
