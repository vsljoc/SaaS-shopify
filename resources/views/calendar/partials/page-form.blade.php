{{-- Booking page fields. Needs $page (new or saved), $types, $schedules, $sites, $shownOn, $chatbots and a unique $prefix for ids. Old input only refills the form that was sent. --}}
@php($mine = $page->exists ? old('_page') === (string) $page->id : old('_page') === 'new')
@php($v = fn ($field, $default = null) => $mine ? old($field, $default) : ($page->exists ? $page->{$field} : $default))
@php($chosen = array_map('intval', $mine ? old('event_types', []) : ($page->exists ? $page->eventTypes->pluck('id')->all() : $types->where('is_active', true)->pluck('id')->all())))
<input type="hidden" name="_page" value="{{ $page->exists ? $page->id : 'new' }}">
<div data-step="Title and address">
<div class="field-row">
    <div class="field"><label class="label" for="{{ $prefix }}-title">Page title</label><input class="input" id="{{ $prefix }}-title" name="title" value="{{ $v('title') }}" required minlength="2" maxlength="120" data-miss="Give the page a title" placeholder="Book a time with us"></div>
    <div class="field"><label class="label" for="{{ $prefix }}-slug">Page address</label>
        <div class="input-affix"><span class="affix">{{ preg_replace('#^https?://#', '', url('/book')) }}/</span><input class="input" id="{{ $prefix }}-slug" name="slug" value="{{ $v('slug') }}" required minlength="3" maxlength="60" pattern="[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?" placeholder="your-name" data-miss="Choose the address people will open" data-wrong="Only lower-case letters, numbers and dashes, such as asha-clinic"></div></div>
</div>
<div class="field"><label class="label" for="{{ $prefix }}-desc">Introduction <span class="opt">(optional)</span></label><textarea class="textarea" id="{{ $prefix }}-desc" name="description" rows="2" maxlength="2000">{{ $v('description') }}</textarea></div>
</div>
<div data-step="What can be booked, and when">
<fieldset class="cal-fieldset" @if ($types->isNotEmpty()) data-need-one="Tick at least one, or people find nothing to book" @endif>
    <legend class="label">Meeting types on this page</legend>
    @foreach ($types as $t)
        <label class="check"><input type="checkbox" name="event_types[]" value="{{ $t->id }}" @checked(in_array($t->id, $chosen, true))> <span>{{ $t->title }} <span class="hint">{{ $t->is_hidden ? '· private link only, not listed' : '' }}{{ $t->is_active ? '' : '· off' }}</span></span></label>
    @endforeach
</fieldset>
<div class="field cal-hours-pick"><label class="label" for="{{ $prefix }}-hours">Hours for this page</label>
    <select class="select" id="{{ $prefix }}-hours" name="schedule_id"><option value="">The hours of each meeting type</option>
        @foreach ($schedules as $s)<option value="{{ $s->id }}" @selected((int) $v('schedule_id') === $s->id)>{{ $s->name }}{{ $schedules->pluck('user_id')->unique()->count() > 1 ? ' · '.$s->user?->name : '' }} ({{ $s->timezone }})</option>@endforeach
    </select>
    <span class="hint">Bookings through this page are only offered in these hours, so one business can have a page for daytime and another for evenings. Days off and other meetings still block times. <a class="link" href="{{ route('calendar.availability', ['workspace' => $workspace->id]) }}">Manage hours</a></span></div>
</div>
<div data-step="Look">
<fieldset class="cal-fieldset">
    <legend class="label">Look</legend>
    <div class="cal-look">
        <label class="check"><input type="hidden" name="own_colour" value="0"><input type="checkbox" name="own_colour" value="1" @checked($mine ? old('own_colour') : $page->accent !== null)> <span>Use my colour for buttons</span></label>
        <input type="color" name="accent" value="{{ $v('accent') ?: '#0f6b5c' }}" aria-label="Button colour" data-hush>
    </div>
    <div class="field"><label class="label" for="{{ $prefix }}-logo">Logo <span class="opt">(optional, PNG, JPG or WebP up to 2 MB)</span></label>
        @if ($page->logoUrl())<div class="cal-logo"><img src="{{ $page->logoUrl() }}" alt="Current logo"><label class="check"><input type="checkbox" name="remove_logo" value="1"> <span>Remove it</span></label></div>@endif
        <input class="input" type="file" id="{{ $prefix }}-logo" name="logo" accept="image/png,image/jpeg,image/webp" data-max-kb="2048"></div>
</fieldset>
</div>
<div data-step="Where it shows">
@tool('connections')
@php($connected = array_map('strval', $mine ? (array) old('sites', []) : ($page->exists ? ($shownOn[$page->id] ?? collect())->pluck('id')->all() : [])))
<fieldset class="cal-fieldset">
    <legend class="label">Show on my websites</legend>
    <input type="hidden" name="sites_shown" value="1">
    @forelse ($sites as $site)
        <label class="check"><input type="checkbox" name="sites[]" value="{{ $site->id }}" @checked(in_array((string) $site->id, $connected, true))> <span>{{ $site->store_name }} <span class="hint">{{ $site->platform_host }}</span></span></label>
    @empty
        <p class="hint">You have no live websites yet. <a class="link" href="{{ route('sites.index') }}">Your sites</a></p>
    @endforelse
    @if ($sites->isNotEmpty())<span class="hint">Visitors get a "Book a time" button on the site. Change its text and place under Booking &amp; chat in the site's menu. You can also make it a page of the site: see Share &amp; embed.</span>@endif
</fieldset>
@tool('ai.chatbot')
<div class="field"><label class="label" for="{{ $prefix }}-chat">Chatbot on this page</label>
    @if ($chatbots->isEmpty())
        <p class="hint">You have no chatbot yet. <a class="link" href="{{ route('ai.assistants.index', ['workspace' => $workspace->id]) }}">Create one</a>, then choose it here.</p>
    @else
    <select class="select" id="{{ $prefix }}-chat" name="chat_deployment_id"><option value="">None of its own</option>
        @foreach ($chatbots as $c)<option value="{{ $c->id }}" @selected((string) $v('chat_deployment_id') === $c->id)>{{ $c->name }}{{ $c->enabled && $c->verified_at ? '' : ' (off)' }}</option>@endforeach
    </select>
    <span class="hint">People can ask it questions while they choose a time. Without one, visitors who come from one of your sites see the chatbot of that site.</span>
    @endif
</div>
@endtool
@endtool
<label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($v('is_active', true))> <span>Page is live</span></label>
</div>
