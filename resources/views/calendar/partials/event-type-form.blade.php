{{-- Meeting type fields. Needs $type (new or saved), $members, $schedules, $selectedHosts, $weights. --}}
@php($v = fn ($field, $default = null) => old($field, $type->exists ? $type->{$field} : $default))
@php($kind = $v('kind', 'one_on_one'))
<input type="hidden" name="workspace" value="{{ $workspace->id }}">
<div class="field-row">
    <div class="field"><label class="label" for="et-title">Name</label><input class="input" id="et-title" name="title" value="{{ $v('title') }}" required maxlength="120" placeholder="30-minute call"></div>
    <div class="field"><label class="label" for="et-slug">Link name <span class="opt">(optional)</span></label><input class="input" id="et-slug" name="slug" value="{{ $v('slug') }}" maxlength="60" pattern="[a-z0-9](?:[a-z0-9-]*[a-z0-9])?" placeholder="made from the name"><span class="hint">Lower-case letters, numbers and dashes.</span></div>
</div>
<div class="field"><label class="label" for="et-desc">Description <span class="opt">(shown to people booking)</span></label><textarea class="textarea" id="et-desc" name="description" maxlength="2000" rows="3">{{ $v('description') }}</textarea></div>

<fieldset class="cal-fieldset">
    <legend class="label">Kind</legend>
    @foreach (\App\Models\Calendar\EventType::KINDS as $key => $label)
        <label class="check"><input type="radio" name="kind" value="{{ $key }}" @checked($kind === $key) data-cal-kind> <span><strong>{{ $label }}</strong><br><span class="hint">{{ [
            'one_on_one' => 'One host meets one person. For calls, consultations and demos.',
            'round_robin' => 'Bookings are shared across several hosts, so the team splits the work.',
            'group' => 'Many people join the same session. For webinars, classes and workshops.',
        ][$key] }}</span></span></label>
    @endforeach
</fieldset>

<div class="field-row">
    <div class="field"><label class="label" for="et-durations">Length in minutes</label><input class="input" id="et-durations" name="durations" value="{{ old('durations', $type->exists ? implode(', ', $type->durations) : '30') }}" required maxlength="40"><span class="hint">One length, or several separated by commas, such as "30, 60". The first is the default.</span></div>
    <div class="field" data-cal-show="group"><label class="label" for="et-seats">Seats per session</label><input class="input" type="number" id="et-seats" name="seats" min="2" max="1000" value="{{ $v('seats', 20) > 1 ? $v('seats', 20) : 20 }}"></div>
</div>

<fieldset class="cal-fieldset">
    <legend class="label">Host</legend>
    <p class="hint" data-cal-show="one_on_one group">Choose one host.</p>
    <p class="hint" data-cal-show="round_robin">Choose two or more hosts. A higher weight gets more of the bookings.</p>
    @foreach ($members as $m)
        <div class="cal-host">
            <label class="check"><input type="checkbox" name="hosts[]" value="{{ $m->id }}" @checked(in_array($m->id, array_map('intval', old('hosts', $selectedHosts ?: (count($members) === 1 ? [$m->id] : []))), true))> {{ $m->name }}</label>
            <label class="cal-weight" data-cal-show="round_robin">Weight <input class="input" type="number" name="weights[{{ $m->id }}]" min="1" max="10" value="{{ old('weights.'.$m->id, $weights[$m->id] ?? 1) }}"></label>
        </div>
    @endforeach
</fieldset>

<div class="field-row">
    <div class="field"><label class="label" for="et-location">Where</label>
        <select class="select" id="et-location" name="location" data-cal-location>@foreach (\App\Models\Calendar\EventType::LOCATIONS as $key => $label)@continue($key === \App\Models\Calendar\EventType::LOCATION_VIDEO && ! $videoAvailable && $v('location') !== $key)<option value="{{ $key }}" @selected($v('location', $videoAvailable ? \App\Models\Calendar\EventType::LOCATION_VIDEO : 'custom_url') === $key)>{{ $label }}</option>@endforeach</select>
        @if (! $videoAvailable && app(\App\Services\ToolSwitches::class)->on('calendar.video'))<span class="hint">Built-in video appears here once your plan includes it.</span>@endif</div>
    <div class="field" data-cal-locdet><label class="label" for="et-locdet">Meeting link, phone note or address</label><input class="input" id="et-locdet" name="location_details" value="{{ $v('location_details') }}" maxlength="500" placeholder="https://…"><span class="hint">Sent only to people whose booking is confirmed.</span></div>
</div>

@php($chosenReminders = array_map('intval', (array) old('reminders', $type->exists ? ($type->reminders ?? []) : [1440, 60])))
<fieldset class="cal-fieldset">
    <legend class="label">Reminder emails to guests</legend>
    <div class="cal-checks cal-checks-inline">
        @foreach (\App\Models\Calendar\EventType::REMINDER_CHOICES as $minutes => $label)
            <label class="check"><input type="checkbox" name="reminders[]" value="{{ $minutes }}" @checked(in_array($minutes, $chosenReminders, true))> <span>{{ $label }}</span></label>
        @endforeach
        <label class="check"><input type="hidden" name="follow_up" value="0"><input type="checkbox" name="follow_up" value="1" @checked($v('follow_up', true))> <span>Thank-you an hour after <span class="hint">(only if the meeting took place)</span></span></label>
    </div>
    <span class="hint">Each reminder has the join link and a way to move or cancel. A moved meeting gets its reminders again.</span>
</fieldset>

<details class="cal-more" @if($errors->hasAny(['min_notice_minutes','max_advance_days','buffer_before','buffer_after','max_per_day','max_per_week','slot_interval','schedule_id','max_reschedules'])) open @endif>
    <summary>Limits, breaks and working hours</summary>
    <div class="field-row">
        <div class="field"><label class="label" for="et-notice">Minimum notice (minutes)</label><input class="input" type="number" id="et-notice" name="min_notice_minutes" min="0" max="43200" value="{{ $v('min_notice_minutes', 240) }}"><span class="hint">240 = nobody can book less than 4 hours ahead.</span></div>
        <div class="field"><label class="label" for="et-advance">Book up to (days ahead)</label><input class="input" type="number" id="et-advance" name="max_advance_days" min="1" max="365" value="{{ $v('max_advance_days', 60) }}"></div>
        <div class="field"><label class="label" for="et-bb">Break before (minutes)</label><input class="input" type="number" id="et-bb" name="buffer_before" min="0" max="720" value="{{ $v('buffer_before', 0) }}"></div>
        <div class="field"><label class="label" for="et-ba">Break after (minutes)</label><input class="input" type="number" id="et-ba" name="buffer_after" min="0" max="720" value="{{ $v('buffer_after', 0) }}"></div>
        <div class="field"><label class="label" for="et-day">Most per day <span class="opt">(optional)</span></label><input class="input" type="number" id="et-day" name="max_per_day" min="1" max="100" value="{{ $v('max_per_day') }}"></div>
        <div class="field"><label class="label" for="et-week">Most per week <span class="opt">(optional)</span></label><input class="input" type="number" id="et-week" name="max_per_week" min="1" max="500" value="{{ $v('max_per_week') }}"></div>
        <div class="field"><label class="label" for="et-interval">Start times every (minutes) <span class="opt">(optional)</span></label><input class="input" type="number" id="et-interval" name="slot_interval" min="5" max="720" value="{{ $v('slot_interval') }}"><span class="hint">Empty = every meeting length.</span></div>
        <div class="field"><label class="label" for="et-resched">Times a guest may move it</label><input class="input" type="number" id="et-resched" name="max_reschedules" min="0" max="20" value="{{ $v('max_reschedules', 3) }}"></div>
        <div class="field"><label class="label" for="et-schedule">Working hours</label>
            <select class="select" id="et-schedule" name="schedule_id"><option value="">Each host's own hours</option>
                @foreach ($schedules as $s)<option value="{{ $s->id }}" @selected((int) $v('schedule_id') === $s->id)>{{ $s->user?->name }} — {{ $s->name }} ({{ $s->timezone }})</option>@endforeach
            </select><span class="hint" data-cal-show="round_robin">In a round robin each host's own hours count. The hours chosen here are only for hosts who have not set any.</span></div>
    </div>
</details>

@php($asked = array_values((array) old('questions', array_map(fn ($q) => ['options' => implode(', ', $q['options'] ?? [])] + $q, $type->exists ? \App\Services\Calendar\Questions::of($type) : []))))
<details class="cal-more" @if ($asked && ! empty($asked[0]['label']) || $errors->has('questions.*')) open @endif>
    <summary>Questions for the guest</summary>
    <p class="hint">Name, email, phone and a free note are always asked. Add up to {{ \App\Services\Calendar\Questions::MAX }} of your own. The answers are in the booking and in your email.</p>
    <div class="cal-questions">
    @for ($i = 0; $i < \App\Services\Calendar\Questions::MAX; $i++)
        @php($q = ($asked[$i] ?? []) + ['label' => '', 'type' => 'text', 'options' => '', 'required' => false])
        <div class="cal-question">
            <input class="input" name="questions[{{ $i }}][label]" value="{{ $q['label'] }}" maxlength="120" placeholder="{{ $i === 0 ? 'What would you like to talk about?' : 'Question' }}" aria-label="Question {{ $i + 1 }}">
            <select class="select" name="questions[{{ $i }}][type]" aria-label="Question {{ $i + 1 }} answer type">@foreach (\App\Services\Calendar\Questions::TYPES as $key => $label)<option value="{{ $key }}" @selected($q['type'] === $key)>{{ $label }}</option>@endforeach</select>
            <input class="input" name="questions[{{ $i }}][options]" value="{{ $q['options'] }}" maxlength="1000" placeholder="Choices, separated by commas" aria-label="Question {{ $i + 1 }} choices">
            <label class="check"><input type="checkbox" name="questions[{{ $i }}][required]" value="1" @checked($q['required'])> <span>Required</span></label>
        </div>
    @endfor
    </div>
    @foreach ($errors->get('questions.*') as $messages) @foreach ($messages as $message)<p class="error">{{ $message }}</p>@endforeach @endforeach
</details>

<fieldset class="cal-fieldset" id="et-price">
    <legend class="label">Price</legend>
    @php($priced = $type->exists && $type->price_minor !== null)
    @php($canCharge = app(\App\Services\ToolSwitches::class)->on('calendar.payments'))
    @if (($paymentsReady ?? false) || $priced)
        <div class="field-row">
            <div class="field"><label class="label" for="et-amount">Price <span class="opt">(empty = free)</span></label><input class="input" id="et-amount" name="price" inputmode="decimal" maxlength="12" value="{{ old('price', \App\Services\Calendar\Payments\Money::toInput($type->price_minor)) }}" placeholder="500.00"><span class="hint">Guests pay when they book. One price for every meeting length. Not for group sessions.</span></div>
            <div class="field"><label class="label" for="et-currency">Currency</label>
                <select class="select" id="et-currency" name="currency">@foreach (\App\Services\Calendar\Payments\Money::CURRENCIES as $code => $sym)<option value="{{ $code }}" @selected(old('currency', $type->currency ?? 'INR') === $code)>{{ $code }}</option>@endforeach</select></div>
        </div>
        <label class="check"><input type="hidden" name="refund_on_cancel" value="0"><input type="checkbox" name="refund_on_cancel" value="1" @checked($v('refund_on_cancel', true))> <span>Refund guests who cancel <span class="hint">(cancelling or declining yourself always refunds in full)</span></span></label>
        @if (! ($paymentsReady ?? false))<p class="hint">Payments are switched off, so this priced meeting type takes no bookings.@if ($canCharge) <a class="link" href="{{ route('calendar.payments', ['workspace' => $workspace->id]) }}">Payment settings</a>@else Empty the price to make it free.@endif</p>@endif
    @elseif (! $canCharge)
        <p class="hint">Free.</p>
    @else
        <p class="hint">Free. To charge for meetings, <a class="link" href="{{ route('calendar.payments', ['workspace' => $workspace->id]) }}">connect a payment account</a>.</p>
    @endif
</fieldset>

<div class="cal-checks">
    <label class="check"><input type="hidden" name="requires_approval" value="0"><input type="checkbox" name="requires_approval" value="1" @checked($v('requires_approval', false))> <span>I approve each booking first <span class="hint">(the time is held until you decide)</span><span class="hint" data-cal-show="group"> For a group session you approve the session once. After that, more people can take the free seats.</span></span></label>
    <label class="check"><input type="hidden" name="is_hidden" value="0"><input type="checkbox" name="is_hidden" value="1" @checked($v('is_hidden', false))> <span>Private: only people with the direct link can book <span class="hint">(not listed on booking pages)</span></span></label>
    <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($v('is_active', true))> <span>Taking bookings</span></label>
</div>
