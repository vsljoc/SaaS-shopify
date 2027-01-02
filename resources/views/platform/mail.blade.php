{{-- Reminders that go out by themselves, the mail server and what was sent. Data: App\Http\Controllers\PlatformMailController::index(). --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-mail'])
@use('App\Services\Platform\DripMails')
@use('App\Support\Rupees')
@section('title', 'Mail')
@section('content')
<div class="page-head"><div><h1>Mail</h1><p>Reminders that go out by themselves, and the server they go through. They are sent once an hour, and nobody gets the same one twice.</p></div></div>
<div class="settings">
    @foreach (DripMails::RULES as $key => $about)
    @php
        $rule = $set['rules'][$key];
        $bag = $errors->getBag($key);
        $mine = $bag->any() && session()->hasOldInput('subject');
        $was = fn (string $field, string $saved): string => $mine ? (string) old($field, $saved) : $saved;
        $n = (int) ($counts[$key] ?? 0);
    @endphp
    <section class="settings__row" id="{{ $key }}" aria-labelledby="{{ $key }}-h">
        <div class="settings__label"><h2 id="{{ $key }}-h">{{ $about['title'] }}</h2><p>{{ $about['when'] }}@if ($rule['days']): {{ implode(', ', $rule['days']) }}@endif. {{ $n === 0 ? 'None sent in the last 30 days.' : $n.' sent in the last 30 days.' }}</p><p><span class="badge {{ $rule['on'] ? 'badge--ok' : '' }}">{{ $rule['on'] ? 'On' : 'Off' }}</span></p></div>
        <div class="settings__panel">
            <form method="POST" action="{{ route('platform.mail.rule', $key) }}" data-dirty-guard>@csrf @method('PUT')
                @if ($bag->any())<div class="alert alert--bad" role="alert" style="margin-bottom:16px">{{ $bag->first() }}</div>@endif
                <input type="hidden" name="on" value="0"><div class="field"><label class="check" for="{{ $key }}-on"><input type="checkbox" id="{{ $key }}-on" name="on" value="1" @checked($was('on', $rule['on'] ? '1' : '0') === '1')><span><strong>Send this reminder</strong></span></label></div>
                @if ($about['days'] !== null)<div class="field"><label class="label" for="{{ $key }}-days">{{ $about['when'] }}</label><input class="input" style="max-width:200px" id="{{ $key }}-days" name="days" required value="{{ $was('days', implode(', ', $rule['days'])) }}" aria-describedby="{{ $key }}-days-h"><p class="hint" id="{{ $key }}-days-h">Numbers with commas. One mail for each.</p></div>@endif
                @if ($key === 'low_balance')<div class="field"><label class="label" for="low-min">Minimum in the wallet (₹)</label><input class="input" style="max-width:160px" id="low-min" name="minimum" inputmode="decimal" required value="{{ $was('minimum', Rupees::forInput($set['minimum'])) }}" aria-describedby="low-min-h"><p class="hint" id="low-min-h">For people with a plan that renews or fees for parcels. In the first three days after a plan was paid nobody is asked. 0 for no minimum.</p></div>@endif
                <div class="field"><label class="label" for="{{ $key }}-subject">Subject</label><input class="input" id="{{ $key }}-subject" name="subject" maxlength="150" required value="{{ $was('subject', $rule['subject']) }}"></div>
                <div class="field"><label class="label" for="{{ $key }}-body">Text</label><textarea class="textarea" id="{{ $key }}-body" name="body" rows="8" maxlength="3000" required aria-describedby="words">{{ $was('body', $rule['body']) }}</textarea><p class="hint">Below it is a button “{{ $about['button'] }}”.</p></div>
                <div class="form-actions"><button class="btn" type="submit">Save</button></div>
            </form>
            <form method="POST" action="{{ route('platform.mail.example', $key) }}" style="margin-top:12px">@csrf<button class="btn btn--secondary btn--sm" type="submit">Send me the saved one as an example</button></form>
        </div>
    </section>
    @endforeach
    <section class="settings__row" aria-labelledby="words-h"><div class="settings__label"><h2 id="words-h">Words we fill in</h2><p>Write them with the brackets in a subject or text.</p></div>
        <div class="settings__panel" id="words"><ul class="list-rows" role="list">@foreach (DripMails::WORDS as $word => $means)<li><strong>{{ '{'.$word.'}' }}</strong><span>{{ $means }}</span></li>@endforeach</ul></div></section>
    <section class="settings__row" id="server" aria-labelledby="server-h">
        <div class="settings__label"><h2 id="server-h">Mail server</h2><p>All mail of the platform goes through it: sign-up, receipts and reminders. Now sent from <strong>{{ $force['from'] }}</strong>, {{ $force['own'] ? 'through the server below' : 'through the settings file of the server' }}.</p>@if ($changed)<p>Changed {{ $changed['at']->local()->format('j M Y') }}{{ $changed['by'] ? ' by '.$changed['by'] : '' }}.</p>@endif</div>
        <div class="settings__panel">
            @php
                $bag = $errors->server;
                $was = fn (string $field): string => $bag->any() && session()->hasOldInput('security') ? (string) old($field, '') : (string) (is_bool($server[$field]) ? (int) $server[$field] : $server[$field]);
            @endphp
            <form method="POST" action="{{ route('platform.mail.server') }}" data-dirty-guard autocomplete="off">@csrf @method('PUT')
                @if ($bag->any())<div class="alert alert--bad" role="alert" style="margin-bottom:16px">{{ $bag->first() }}</div>@endif
                <input type="hidden" name="on" value="0"><div class="field"><label class="check" for="s-on"><input type="checkbox" id="s-on" name="on" value="1" @checked($was('on') === '1')><span><strong>Use this mail server</strong><br>Off: the settings file of the server is used.</span></label></div>
                <div class="field"><label class="label" for="s-host">Server</label><input class="input" id="s-host" name="host" maxlength="190" placeholder="smtp.example.com" value="{{ $was('host') }}"></div>
                <div class="field"><label class="label" for="s-port">Port</label><input class="input" style="max-width:120px" id="s-port" name="port" type="number" min="1" max="65535" value="{{ $was('port') }}"></div>
                <div class="field"><label class="label" for="s-security">Security</label><select class="select" style="max-width:260px" id="s-security" name="security"><option value="tls" @selected($was('security') !== 'ssl')>STARTTLS, usually port 587</option><option value="ssl" @selected($was('security') === 'ssl')>SSL, usually port 465</option></select></div>
                <div class="field"><label class="label" for="s-username">User name</label><input class="input" id="s-username" name="username" maxlength="190" autocomplete="off" value="{{ $was('username') }}"></div>
                <div class="field"><label class="label" for="s-password">Password</label><input class="input" id="s-password" name="password" type="password" maxlength="500" autocomplete="new-password" aria-describedby="s-password-h"><p class="hint" id="s-password-h">{{ $server['has_password'] ? 'One is saved. Leave this empty to keep it. For another server or user name, write it again.' : 'It is stored encrypted and never shown again.' }}</p></div>
                <div class="field"><label class="label" for="s-address">Sent from</label><input class="input" id="s-address" name="from_address" type="email" maxlength="190" value="{{ $was('from_address') }}"></div>
                <div class="field"><label class="label" for="s-name">Name of the sender</label><input class="input" id="s-name" name="from_name" maxlength="100" value="{{ $was('from_name') }}"></div>
                <div class="form-actions"><button class="btn" type="submit">Check and save</button></div>
            </form>
            <form method="POST" action="{{ route('platform.mail.test') }}" style="margin-top:12px">@csrf<button class="btn btn--secondary btn--sm" type="submit">Send a test to {{ auth()->user()->email }}</button></form>
        </div>
    </section>
</div>
<section class="sheet cal-sheet" style="margin-top:24px" aria-labelledby="sent-h"><h2 id="sent-h">Reminders sent</h2>
    @if ($sent->isEmpty())<p class="hint">None yet.</p>
    @else<p class="hint">The last {{ $sent->count() }}. They were handed to the mail server; whether they arrived, only the server knows.</p>
    <div class="ai-table-wrap"><table class="ai-table"><thead><tr><th scope="col">When</th><th scope="col">To</th><th scope="col">Reminder</th><th scope="col">Subject</th></tr></thead>
        <tbody>@foreach ($sent as $m)<tr><td>{{ \Illuminate\Support\Carbon::parse($m->created_at)->local()->format('j M Y, H:i') }}</td><td>{{ $m->email }}</td><td>{{ DripMails::RULES[$m->rule]['title'] ?? $m->rule }}</td><td>{{ $m->subject }}</td></tr>@endforeach</tbody></table></div>@endif
</section>
@endsection
