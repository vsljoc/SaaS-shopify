{{-- A chatbot on a website or booking page. Needs $d (null for a new one), $assistant, $sites, $taken, $schedules, $bookingPages, $shownOn, $pagesFree. --}}
@php($ownSite = $d?->tenant_id ? $sites->firstWhere('id', $d->tenant_id) : null)
@php($free = $sites->first(fn ($s) => ! isset($taken[$s->id])))
@php($onPages = $d ? ($shownOn[$d->id] ?? collect()) : collect())
@php($pagesOnly = $d?->origin === \App\Services\Ai\WidgetDeployments::PAGES_ONLY)
@php($pageChoices = $onPages->concat($pagesFree)->sortBy('title'))
@php($canPages = app(\App\Services\ToolSwitches::class)->on('calendar') && app(\App\Services\ToolSwitches::class)->on('connections') && $pageChoices->isNotEmpty())
@php($chosen = $d ? ($pagesOnly ? 'pages' : $ownSite?->id) : $free?->id)
@php($local = app()->environment('local', 'testing') ? '|http:\/\/(?:localhost|127\.0\.0\.1)(?::[0-9]{1,5})?\/?' : '')
@include('partials.form-errors', ['form' => $d->id ?? 'new'])
<form method="POST" action="{{ $d ? route('ai.deployments.update', [$assistant->id, $d->id]) : route('ai.deployments.store', $assistant->id) }}">@csrf @if($d) @method('PUT') @endif <input type="hidden" name="_form" value="{{ $d->id ?? 'new' }}">
<div data-step="Where it shows"><div class="ai-form-grid">
<label>Name, for your team<input class="input" name="name" maxlength="100" value="{{ $d?->name ?? $assistant->name }}" required data-miss="Give it a name you will recognise"></label>
<label>Show it on<select class="input" name="site">@foreach ($sites as $s)<option value="{{ $s->id }}" @selected($chosen === $s->id) @disabled(isset($taken[$s->id]) && $ownSite?->id !== $s->id)>{{ $s->store_name }} ({{ $s->platform_host }}){{ isset($taken[$s->id]) && $ownSite?->id !== $s->id ? ': has “'.$taken[$s->id].'”' : '' }}</option>@endforeach @if ($canPages || $pagesOnly)<option value="pages" @selected($pagesOnly)>Only my booking pages</option>@endif<option value="" @selected(! $chosen)>Another website</option></select></label>
<label data-when="site=">Address of the other website<input class="input" name="origin" maxlength="255" value="{{ $ownSite || $pagesOnly ? '' : $d?->origin }}" inputmode="url" autocapitalize="none" spellcheck="false" placeholder="https://www.example.com" pattern="https:\/\/(?:[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?\.)+[A-Za-z][A-Za-z0-9\-]*(?::[0-9]{1,5})?\/?{{ $local }}" data-need-if="site=" data-miss="Write the address of the website" data-wrong="Only the start of the address, like https://www.example.com, without a page behind it"></label>
</div>
<p class="hint" data-when="site!=&amp;site!=pages">It appears on the whole site by itself, nothing to copy, and stays with visitors who open a booking page from there. It does not show in the editor or in previews.</p>
<p class="hint" data-when="site=">You prove that the website is yours with a DNS record, then copy one line into it. An address with and without www counts as two.</p>
@if ($canPages)
<fieldset class="cal-fieldset"><legend class="label">Booking pages that show it</legend><input type="hidden" name="on_pages_shown" value="1">
@foreach ($pageChoices as $p)<label class="check"><input type="checkbox" name="on_pages[]" value="{{ $p->id }}" @checked($onPages->contains('id', $p->id))> <span>{{ $p->title }}{{ $p->is_active ? '' : ' (off)' }}</span></label>@endforeach
<span class="hint">People who open the link of a ticked page can ask it questions while they choose a time. A page that shows another chatbot is not listed.</span></fieldset>
@endif
</div>
<div data-step="How it looks">
@php($c = \App\Services\Ai\WidgetLook::colours($d ?? (object) ['theme' => 'teal', 'accent' => null]))
<div class="ai-look" data-chat-look>
<div class="ai-form-grid">
<label class="ai-form-grid__wide">Greeting<input class="input" name="greeting" maxlength="250" data-look="greeting" value="{{ $d?->greeting ?? 'Hello! Ask me about this business.' }}" required data-miss="What does it say first?"></label>
<label>Title<input class="input" name="title" maxlength="60" value="{{ $d?->title }}" placeholder="{{ $d?->name ?? 'Your business name' }}" data-look="title"></label>
<label>Line under the title<input class="input" name="subtitle" maxlength="120" value="{{ $d?->subtitle }}" placeholder="{{ $d ? \App\Services\Ai\WidgetLook::subtitle((object) ['subtitle' => null, 'ai_replies' => $d->ai_replies]) : 'AI assistant · a person can take over' }}" data-look="subtitle"></label>
<label>Text on the chat button<input class="input" name="launcher_label" maxlength="40" value="{{ $d?->launcher_label }}" placeholder="{{ \App\Services\Ai\WidgetLook::LAUNCHER }}" data-look="launcher"></label>
<label>Position<select class="input" name="position" data-look="position"><option value="right" @selected(($d?->position ?? 'right') === 'right')>Bottom right</option><option value="left" @selected($d?->position === 'left')>Bottom left</option></select></label>
<label>Colour<select class="input" name="theme" data-look="theme">@foreach (\App\Services\Ai\WidgetLook::THEMES as $key => $hex)<option value="{{ $key }}" data-hex="{{ $hex }}" @selected(($d?->theme ?? 'teal') === $key)>{{ ucfirst($key) }}</option>@endforeach</select></label>
<label class="ai-look__own" data-hush><span><input type="checkbox" name="own_colour" value="1" @checked($d?->accent) data-look="own"> Use my own colour</span><input class="input" type="color" name="accent" value="{{ $d?->accent ?? $c['accent'] }}" aria-label="Your own colour" data-look="accent"></label>
</div>
<div class="ai-look__preview" aria-hidden="true" data-look-preview style="--chat: {{ $c['accent'] }}; --chat-on: {{ $c['on'] }}">
<div class="ai-look__window"><div class="ai-look__head"><strong data-look-title>{{ $d ? \App\Services\Ai\WidgetLook::title($d) : 'Your business name' }}</strong><span data-look-subtitle>{{ $d ? \App\Services\Ai\WidgetLook::subtitle($d) : 'AI assistant · a person can take over' }}</span></div><p data-look-greeting>{{ $d?->greeting ?? 'Hello! Ask me about this business.' }}</p></div>
<span class="ai-look__button" data-look-launcher>{{ $d?->launcher_label ?: \App\Services\Ai\WidgetLook::LAUNCHER }}</span>
</div>
</div>
<p class="hint">Text on your colour turns dark or white by itself, so it stays readable. Changes reach your website within a minute.</p>
</div>
@php($quick = $d ? \App\Services\Ai\WebChats::quickReplies($d) : \App\Services\Ai\WebChats::defaultQuickReplies())
<div data-step="What it asks and offers">
<p><input type="hidden" name="ai_replies" value="0"><label><input type="checkbox" name="ai_replies" value="1" data-say="AI answers first" @checked($d?->ai_replies ?? true) @tool('inbox') @else required data-miss="The chat inbox is switched off, so only the AI can answer" @endtool > The AI answers first. @tool('inbox') Visitors can always ask for a person, and the chat goes to your team when the AI has no answer. @else Chats cannot go to your team right now, because the chat inbox is switched off. @endtool </label></p>
<div class="ai-form-grid" data-hush>
@foreach (['ask_name' => 'Ask for the visitor\'s name', 'ask_email' => 'Ask for the visitor\'s email', 'ask_phone' => 'Ask for the visitor\'s phone number'] as $field => $label)
<label>{{ $label }}<select class="input" name="{{ $field }}">@foreach (\App\Services\Ai\WebChats::ASK as $value => $text)<option value="{{ $value }}" @selected(($d?->{$field} ?? ($field === 'ask_phone' ? 'off' : 'optional')) === $value)>{{ $text }}</option>@endforeach</select></label>
@endforeach
<label class="ai-form-grid__wide">Message when the chat goes to your team<input class="input" name="handover_message" maxlength="500" value="{{ $d?->handover_message }}" placeholder="{{ \App\Services\Ai\WebChats::DEFAULT_HANDOVER }}"></label>
</div>
<p><strong>Your own questions.</strong> Up to {{ \App\Services\Ai\WebChats::MAX_FIELDS }}, asked once after the visitor's first message. Required ones give you more contacts but fewer chats.</p>
@php($own = array_values($d ? \App\Services\Ai\WebChats::fields($d) : []))
<div class="cal-questions">
@for ($i = 0; $i < \App\Services\Ai\WebChats::MAX_FIELDS; $i++)
@php($f = $own[$i] ?? ['label' => '', 'type' => 'text', 'options' => [], 'required' => false])
<div class="cal-question" data-row>
<input class="input" data-no-twice data-need-if="type=choice" data-miss="Write the question" name="fields[{{ $i }}][label]" maxlength="80" value="{{ $f['label'] }}" placeholder="{{ $i === 0 ? 'Order number' : 'Question' }}" aria-label="Own question {{ $i + 1 }}">
<select class="input" data-hush name="fields[{{ $i }}][type]" aria-label="Own question {{ $i + 1 }} type"><option value="text">Text</option><option value="choice" @selected($f['type'] === 'choice')>Choose from a list</option></select>
<input class="input" data-hush data-need-if="type=choice" data-list-min="2" data-miss="Write at least two choices, separated by commas" data-wrong="Write at least two choices, separated by commas" name="fields[{{ $i }}][options]" maxlength="500" value="{{ implode(', ', $f['options']) }}" placeholder="Choices, separated by commas" aria-label="Own question {{ $i + 1 }} choices">
<label class="check" data-hush><input type="checkbox" name="fields[{{ $i }}][required]" value="1" @checked($f['required'])> <span>Required</span></label>
</div>
@endfor
</div>
<p><strong>Quick replies.</strong> Up to 8 buttons shown before the visitor writes. Leave a label empty to remove a button. A link can open your booking page.</p>
<div class="ai-quick">
@for ($i = 0; $i < 8; $i++)
@php($q = $quick[$i] ?? ['type' => 'message', 'label' => '', 'value' => ''])
<div class="ai-quick__row" data-row>
<input class="input" data-need-if="value!=&amp;type=message,link" data-miss="Write what the button says" name="quick_replies[{{ $i }}][label]" maxlength="40" value="{{ $q['label'] }}" placeholder="Button label" aria-label="Quick reply {{ $i + 1 }} label">
<select class="input" data-hush name="quick_replies[{{ $i }}][type]" aria-label="Quick reply {{ $i + 1 }} type">@foreach (\App\Services\Ai\WebChats::QUICK_TYPES as $value => $text)<option value="{{ $value }}" @selected($q['type'] === $value)>{{ $text }}</option>@endforeach</select>
<input class="input" data-hush data-need-if="type=link&amp;label!=" data-link-if="type=link" data-miss="Write the https:// address it opens" data-wrong="Write the full address, starting with https://" name="quick_replies[{{ $i }}][value]" maxlength="500" value="{{ $q['value'] }}" placeholder="Message to send, or https:// link" aria-label="Quick reply {{ $i + 1 }} message or link">
</div>
@endfor
</div>
</div>
@php($bookingValue = $d?->booking_event_type_id ? 'type:'.$d->booking_page_id.':'.$d->booking_event_type_id : ($d?->booking_page_id ? 'page:'.$d->booking_page_id : ''))
@php($hrs = is_string($d?->hours) ? json_decode($d->hours, true) : null)
<div data-step="{{ app(\App\Services\ToolSwitches::class)->on('calendar') ? 'Bookings and hours' : 'Hours' }}">
@if (! app(\App\Services\ToolSwitches::class)->on('calendar'))
<input type="hidden" name="booking" value="{{ $bookingValue }}">
@else
<div class="ai-form-grid"><label class="ai-form-grid__wide">“Book a time” opens<select class="input" name="booking">
<option value="">No booking button</option>
@foreach ($bookingPages as $bp)
<optgroup label="{{ $bp->title }}">
<option value="page:{{ $bp->id }}" @selected($bookingValue === 'page:'.$bp->id)>{{ $bp->title }}: all meeting types</option>
@foreach ($bp->eventTypes as $et)<option value="type:{{ $bp->id }}:{{ $et->id }}" @selected($bookingValue === 'type:'.$bp->id.':'.$et->id)>{{ $bp->title }}: {{ $et->title }}</option>@endforeach
</optgroup>
@endforeach
</select></label></div>
<p class="hint">Asking to book (“can I book a call?”) shows the button straight away, without using AI credits.@if ($bookingPages->isEmpty()) You have no booking page yet: <a class="link" href="{{ route('calendar.pages.index', ['workspace' => $assistant->workspace_id]) }}" target="_blank" rel="noopener">create one in Calendar</a> first.@endif</p>
@endif
<div class="ai-hours">
<p><input type="hidden" name="hours_enabled" value="0"><label><input type="checkbox" name="hours_enabled" value="1" data-say="With hours for your team" @checked($hrs !== null || $d?->schedule_id)> My team answers chats only at certain hours</label></p>
<div data-when="hours_enabled=1">
<p class="hint">Outside these hours the AI still replies. Who asks for a person then sees your offline message, at most once every {{ \App\Services\Ai\BusinessHours::OFFLINE_GAP_HOURS }} hours.</p>
@if ($schedules->isNotEmpty())
<div class="ai-form-grid"><label class="ai-form-grid__wide">Which hours<select class="input" name="hours_schedule"><option value="">Hours set here, only for this chatbot</option>@foreach ($schedules as $s)<option value="{{ $s->id }}" @selected((int) $d?->schedule_id === $s->id)>Calendar: {{ $s->name }}{{ $schedules->pluck('user_id')->unique()->count() > 1 ? ' · '.$s->user?->name : '' }} ({{ $s->timezone }})</option>@endforeach</select></label></div>
<p class="hint" data-when="hours_schedule!=">They come from @tool('calendar') <a class="link" href="{{ route('calendar.availability', ['workspace' => $assistant->workspace_id]) }}" target="_blank" rel="noopener">your availability</a>. @else your availability. @endtool Change them there and the chatbot follows, special dates included. Personal days off do not close the chat.</p>
@endif
<div data-when="hours_schedule=" data-hush>
<div class="ai-form-grid"><label class="ai-form-grid__wide">Time zone<select class="input" name="timezone">@foreach (\DateTimeZone::listIdentifiers() as $tz)<option value="{{ $tz }}" @selected(($d?->timezone ?? 'Asia/Kolkata') === $tz)>{{ $tz }}</option>@endforeach</select></label></div>
<div class="ai-hours__days">
@foreach (\App\Services\Ai\BusinessHours::DAYS as $key => $day)
@php($range = $hrs[$key] ?? null)
@php($rows = $range === null ? [['from' => '09:00', 'to' => '18:00']] : array_map(fn ($x) => ['from' => $x[0], 'to' => $x[1]], is_array($range[0] ?? null) ? $range : [$range]))
<div class="ai-hours__day">
<label><input type="checkbox" name="hours[{{ $key }}][open]" value="1" @checked($hrs === null ? ! in_array($key, ['sat', 'sun'], true) : $range !== null)> {{ $day }}</label>
<div data-when="hours[{{ $key }}][open]=1">@include('calendar.partials.ranges', ['name' => 'hours['.$key.'][ranges]', 'ranges' => $rows, 'label' => $day, 'keys' => ['from', 'to'], 'time' => true, 'night' => true, 'empty' => 'Open, but without hours. Add them, or untick '.$day])</div>
<span class="hint" data-when="hours[{{ $key }}][open]=">Closed</span>
</div>
@endforeach
</div>
<p class="hint">Add hours to a day for breaks or split shifts. A range that ends before it starts, such as 22:00 to 06:00, runs past midnight.</p>
</div>
<div class="ai-form-grid"><label class="ai-form-grid__wide">Offline message<input class="input" name="offline_message" maxlength="500" value="{{ $d?->offline_message }}" placeholder="{{ \App\Services\Ai\BusinessHours::DEFAULT_OFFLINE }}"></label></div>
<p class="hint">{hours} becomes your hours, such as "Mon–Fri 09:00–18:00 (Asia/Kolkata)".</p>
</div>
</div>
</div>
<div data-step="Limits, and on or off">
<div class="ai-form-grid">
<label>Credits a day, at most<input class="input" name="daily_limit" type="number" step="0.000001" min="1" max="{{ config('ai_widget.workspace_daily_credits') }}" value="{{ $d ? \App\Services\Ai\AiCredits::display($d->daily_limit) : 10 }}" required data-miss="Choose a daily limit"></label>
<label>Credits a month, at most<input class="input" name="monthly_limit" type="number" step="0.000001" min="1" max="{{ config('ai_widget.workspace_monthly_credits') }}" value="{{ $d ? \App\Services\Ai\AiCredits::display($d->monthly_limit) : 100 }}" required data-miss="Choose a monthly limit" data-from="daily_limit" data-low="Not less than the limit of one day"></label>
<label>AI replies in one chat<input class="input" name="chat_ai_replies" type="number" min="1" max="{{ \App\Services\Ai\ChatCostGuard::MAX_CHAT_REPLIES }}" value="{{ $d->chat_ai_replies ?? 30 }}" required></label>
<label>AI replies per visitor in an hour<input class="input" name="visitor_hourly_replies" type="number" min="1" max="{{ \App\Services\Ai\ChatCostGuard::MAX_HOURLY_REPLIES }}" value="{{ $d->visitor_hourly_replies ?? 20 }}" required></label>
</div>
<p class="hint">When a limit is reached, the chat goes to your team as if the visitor had asked for a person; visitors do not see a limit. You get an email at 80% of the monthly limit and when it runs out.</p>
<div data-when="site!=" data-when-only><p><label><input type="checkbox" name="enabled" value="1" data-say="On" @checked($d ? $d->enabled : (bool) $assistant->active_release_id)> On: visitors see it as soon as you save</label></p>@if (! $assistant->active_release_id)<p class="hint">Better leave it off until knowledge is published: it could not answer yet.</p>@endif</div>
<div data-when="site=" data-when-only>
@if ($d?->verified_at && ! $ownSite)<p><label><input type="checkbox" name="enabled" value="1" data-say="On" @checked($d->enabled)> On. With a new address it has to be off until that address is checked</label></p>
@else<div class="alert alert--info" role="note">It stays off until the website is checked. After saving, “Check website” shows the DNS record to add.</div>@endif
</div>
<p><label><input type="checkbox" name="consent" value="1" data-say="Questions may go to the AI provider" data-miss="Tick this, or the AI cannot answer" required> Visitor questions and matching published knowledge may be sent to the AI provider, and are paid with the credits of this workspace within these limits.</label></p>
</div>
<div class="form-actions"><button class="btn">Save chatbot</button></div>
</form>
