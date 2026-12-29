@extends('layouts.admin', ['nav' => 'ai-assistants'])
@section('title', 'Deployments · '.$assistant->name)
@section('content')
<div class="page-head"><div><a href="{{ route('ai.playground.index', $assistant->id) }}">← Playground</a><h1>{{ $assistant->name }} deployments</h1><p>Add a chatbot to your website. Visitors can use only published public knowledge. Chats are answered in the <a href="{{ route('ai.inbox.index', ['workspace' => $assistant->workspace_id]) }}">chat inbox</a>.</p></div></div>
<section class="sheet ai-settings"><h2>Connect your website</h2><p>Register its exact HTTPS origin, verify the DNS record, then enable chat and copy the script. Subdomains such as www are separate origins. Chat uses the latest published public release.</p><p>Visitor requests use workspace credits at platform model rates; individual user discounts do not apply. Failed provider attempts release credits but still consume their estimated spending allowance to limit abuse.</p><p class="hint">Platform ceilings: {{ config('ai_widget.workspace_daily_credits') }} credits/workspace/day, {{ config('ai_widget.workspace_monthly_credits') }}/month, {{ config('ai_widget.request_credits') }}/request. Up to {{ config('ai_widget.concurrent_requests') }} simultaneous requests. Budget periods use {{ config('app.timezone') }}. Domain restrictions do not authenticate visitors.</p></section>
@foreach($deployments->concat([null]) as $d)
<section class="sheet ai-settings"><h2>{{ $d?->name ?? 'New deployment' }}</h2>
@if($d)<p>{{ $d->enabled ? 'Enabled, subject to plan and usage limits' : 'Paused' }} · {{ $d->verified_at ? 'Origin verified' : 'Verification required' }}</p>@endif
<form method="POST" action="{{ $d ? route('ai.deployments.update', [$assistant->id, $d->id]) : route('ai.deployments.store', $assistant->id) }}">@csrf @if($d) @method('PUT') @endif
<div class="ai-form-grid">
<label>Name<input class="input" name="name" maxlength="100" value="{{ $d?->name }}" required></label>
<label>Exact website origin<input class="input" name="origin" maxlength="255" value="{{ $d?->origin }}" required placeholder="https://www.example.com"></label>
<label>Greeting<input class="input" name="greeting" maxlength="250" value="{{ $d?->greeting ?? 'Hello! Ask me about this business.' }}" required></label>
<label>Colour palette<select class="input" name="theme">@foreach(['teal' => 'Teal', 'blue' => 'Blue', 'plum' => 'Plum'] as $key => $label)<option value="{{ $key }}" @selected(($d?->theme ?? 'teal') === $key)>{{ $label }}</option>@endforeach</select></label>
<label>Position<select class="input" name="position"><option value="right" @selected(($d?->position ?? 'right') === 'right')>Bottom right</option><option value="left" @selected($d?->position === 'left')>Bottom left</option></select></label>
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
@php($quick = $d ? \App\Services\Ai\WebChats::quickReplies($d) : \App\Services\Ai\WebChats::defaultQuickReplies())
<fieldset class="ai-setting-card"><legend>Chat</legend>
<p><input type="hidden" name="ai_replies" value="0"><label><input type="checkbox" name="ai_replies" value="1" @checked($d?->ai_replies ?? true)> The AI answers first. Visitors can always ask for a person, and the chat goes to your team when the AI has no answer.</label></p>
<div class="ai-form-grid">
@foreach (['ask_name' => 'Ask for the visitor\'s name', 'ask_email' => 'Ask for the visitor\'s email'] as $field => $label)
<label>{{ $label }}<select class="input" name="{{ $field }}">@foreach (\App\Services\Ai\WebChats::ASK as $value => $text)<option value="{{ $value }}" @selected(($d?->{$field} ?? 'optional') === $value)>{{ $text }}</option>@endforeach</select></label>
@endforeach
<label>Message when the chat goes to your team<input class="input" name="handover_message" maxlength="500" value="{{ $d?->handover_message }}" placeholder="{{ \App\Services\Ai\WebChats::DEFAULT_HANDOVER }}"></label>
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
@foreach ($errors->get('quick_replies.*') as $messages) @foreach ($messages as $message)<p class="alert alert--bad">{{ $message }}</p>@endforeach @endforeach
</fieldset>
<fieldset class="ai-setting-card"><legend>Booking</legend>
@php($bookingValue = $d?->booking_event_type_id ? 'type:'.$d->booking_page_id.':'.$d->booking_event_type_id : ($d?->booking_page_id ? 'page:'.$d->booking_page_id : ''))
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
@error('booking')<p class="alert alert--bad">{{ $message }}</p>@enderror
</fieldset>
@php($hrs = is_string($d?->hours) ? json_decode($d->hours, true) : null)
<fieldset class="ai-setting-card ai-hours"><legend>Business hours</legend>
<p><input type="hidden" name="hours_enabled" value="0"><label><input type="checkbox" name="hours_enabled" value="1" @checked($hrs !== null)> Set the hours your team answers chats</label></p>
<p class="hint">Outside these hours the AI still replies. When a visitor asks for a person, they see your offline message with the hours instead, at most once every {{ \App\Services\Ai\BusinessHours::OFFLINE_GAP_HOURS }} hours. A range that ends before it starts, such as 22:00 to 06:00, runs past midnight.</p>
<label>Time zone<select class="input" name="timezone">@foreach (\DateTimeZone::listIdentifiers() as $tz)<option value="{{ $tz }}" @selected(($d?->timezone ?? 'Asia/Kolkata') === $tz)>{{ $tz }}</option>@endforeach</select></label>
<div class="ai-hours__days">
@foreach (\App\Services\Ai\BusinessHours::DAYS as $key => $day)
@php($range = $hrs[$key] ?? null)
<div class="ai-hours__day">
<label><input type="checkbox" name="hours[{{ $key }}][open]" value="1" @checked($hrs === null ? ! in_array($key, ['sat', 'sun'], true) : $range !== null)> {{ $day }}</label>
<input class="input" type="time" name="hours[{{ $key }}][from]" value="{{ $range[0] ?? '09:00' }}" aria-label="{{ $day }} from">
<span aria-hidden="true">–</span>
<input class="input" type="time" name="hours[{{ $key }}][to]" value="{{ $range[1] ?? '18:00' }}" aria-label="{{ $day }} to">
</div>
@endforeach
</div>
<label>Offline message<input class="input" name="offline_message" maxlength="500" value="{{ $d?->offline_message }}" placeholder="{{ \App\Services\Ai\BusinessHours::DEFAULT_OFFLINE }}"></label>
<p class="hint">{hours} becomes your hours, such as "Mon–Fri 09:00–18:00 (Asia/Kolkata)".</p>
@foreach (['hours', 'timezone'] as $field) @error($field)<p class="alert alert--bad">{{ $message }}</p>@enderror @endforeach
</fieldset>
<p><label><input type="checkbox" name="enabled" value="1" @checked($d?->enabled)> Enable visitor chat after verification</label></p>
<p><label><input type="checkbox" name="consent" value="1" required> I authorize visitor questions and published public excerpts to be sent to configured AI providers and charged to this workspace within these caps.</label></p>
<button class="btn">Save deployment</button><p class="hint">Saving revokes existing sessions. Changing the origin requires verification again. Uncheck Enable and save to pause.</p></form>
@if($d)
<details class="ai-setting-card" @if(!$d->verified_at) open @endif><summary>Verify website ownership</summary><p>Create this DNS TXT record:</p><p>Name: <code>_studio-chat.{{ parse_url($d->origin, PHP_URL_HOST) }}</code></p><p>Value: <code class="ai-embed-code">studio-chat={{ $d->id }}.{{ $d->verification_token }}</code></p><p class="hint">Your DNS provider may ask for a name relative to your domain. Local development allows localhost/127.0.0.1 verification without DNS.</p><form method="POST" action="{{ route('ai.deployments.verify', [$assistant->id, $d->id]) }}">@csrf<button class="btn btn--secondary">Check DNS verification</button></form></details>
<label for="embed-{{ $d->id }}">Copy this script before your website's &lt;/body&gt;</label>
<textarea id="embed-{{ $d->id }}" class="input ai-embed-code" rows="4" readonly spellcheck="false">&lt;script async src="{{ url('/widget/v1.js') }}" data-chatbot="{{ $d->id }}" data-position="{{ $d->position }}"&gt;&lt;/script&gt;</textarea>
<p class="hint">Studio must have a publicly reachable HTTPS URL. Localhost only works on your computer. For Content Security Policy, allow {{ request()->getSchemeAndHttpHost() }} in script-src and frame-src. The launcher uses inline styles.</p>
<form method="POST" action="{{ route('ai.deployments.destroy', [$assistant->id, $d->id]) }}">@csrf @method('DELETE')<label><input type="checkbox" name="confirm" value="1" required> Remove this deployment and revoke all its sessions</label> <button class="btn btn--secondary">Remove deployment</button></form>
@endif
</section>
@endforeach
@endsection
