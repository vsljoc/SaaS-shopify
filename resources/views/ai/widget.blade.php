<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>{{ \App\Services\Ai\WidgetLook::title($deployment) }} chat</title><link rel="stylesheet" href="{{ url('/widget/frame-v2.css') }}?v={{ @filemtime(public_path('widget/frame-v2.css')) }}"><script defer src="{{ url('/widget/frame-v2.js') }}?v={{ @filemtime(public_path('widget/frame-v2.js')) }}"></script></head>
<body class="theme-{{ $deployment->theme }}" data-widget data-accent="{{ $look['accent'] }}" data-on="{{ $look['on'] }}" data-accent-text="{{ $look['text'] }}" data-soft="{{ $look['soft'] }}" data-origin="{{ $deployment->origin }}"
    data-url-start="{{ route('ai.widget.chat.start', $deployment->id) }}" data-url-poll="{{ route('ai.widget.chat.poll', $deployment->id) }}"
    data-url-send="{{ route('ai.widget.chat.send', $deployment->id) }}" data-url-details="{{ route('ai.widget.chat.details', $deployment->id) }}"
    data-url-person="{{ route('ai.widget.chat.person', $deployment->id) }}" data-url-booking="{{ route('ai.widget.chat.booking', $deployment->id) }}" data-url-forget="{{ route('ai.widget.chat.forget', $deployment->id) }}">
<header><div><strong>{{ \App\Services\Ai\WidgetLook::title($deployment) }}</strong><span>{{ \App\Services\Ai\WidgetLook::subtitle($deployment) }}</span></div><button type="button" data-close aria-label="Close chat">×</button></header>
<p class="away" data-away hidden></p>
<main id="messages" role="log" aria-live="polite" aria-relevant="additions"><p class="bubble">{{ $deployment->greeting }}</p></main>
<p class="typing" data-typing hidden><span></span><span></span><span></span><span class="sr-only">The assistant is writing…</span></p>
<div class="quick" data-quick hidden>
@foreach ($quickReplies as $q)
@if ($q['type'] === 'link')
<a href="{{ $q['value'] }}" target="_blank" rel="noopener noreferrer nofollow">{{ $q['label'] }}</a>
@else
<button type="button" data-quick-type="{{ $q['type'] }}" data-value="{{ $q['value'] }}">{{ $q['label'] }}</button>
@endif
@endforeach
</div>
<section class="consent" data-consent-panel>
@if ($deployment->ai_replies)<p>You are chatting with an AI assistant that uses this business's published information. Answers may be inaccurate; confirm important details with the business.{{ $people ? ' You can ask for a person at any time.' : '' }}</p>@endif
<p>Your messages are saved for up to {{ config('ai_widget.chat_retention_days') }} days{{ $people ? ' so the team can read and answer them' : '' }}{{ $deployment->ai_replies ? ', and they are processed by this website\'s AI providers' : '' }}. Avoid sharing sensitive information. You can delete this chat at any time.</p>
<label><input type="checkbox" data-consent> I agree.</label><button type="button" data-start disabled>Start chat</button></section>
<div class="teams" data-teams hidden role="group" aria-labelledby="teams-label"><p id="teams-label">Who would you like to talk to?</p><div data-team-list></div><button type="button" class="plain" data-team-any>Anyone</button></div>
<form class="details" data-details hidden novalidate>
<p data-details-note>So we can get back to you, how can we reach you?</p>
<label data-field="name"><span>Your name <small data-optional hidden>(optional)</small></span><input name="name" maxlength="120" autocomplete="name"></label>
<label data-field="email"><span>Email <small data-optional hidden>(optional)</small></span><input name="email" type="email" maxlength="190" autocomplete="email"></label>
<label data-field="phone"><span>Phone <small data-optional hidden>(optional)</small></span><input name="phone" type="tel" maxlength="40" autocomplete="tel" pattern="[0-9+()\-.\s]{6,40}" title="Digits, spaces and + ( ) - only"></label>
@foreach ($fields as $key => $field)
<label data-field="{{ $key }}"><span>{{ $field['label'] }} <small data-optional hidden>(optional)</small></span> @if ($field['type'] === 'choice')<select name="{{ $key }}"><option value="">Choose…</option>@foreach ($field['options'] as $option)<option>{{ $option }}</option>@endforeach</select>@else<input name="{{ $key }}" maxlength="500">@endif</label>
@endforeach
<div><button type="button" data-save>Save</button><button type="button" class="plain" data-skip>Skip</button></div>
</form>
<form data-question-form hidden><label class="sr-only" for="question">Your message</label><textarea id="question" name="question" maxlength="2000" rows="2" required placeholder="Write a message…"></textarea><button type="button" data-send-button>Send</button></form>
<p data-status class="status" role="status">Connecting to the website…</p>
<footer><span><button type="button" data-book hidden>Book a time</button><button type="button" data-person hidden>Talk to a person</button><button type="button" data-forget hidden>Delete chat</button></span><span>Powered by Studio</span></footer>
</body></html>
