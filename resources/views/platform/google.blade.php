{{-- Our app at Google. Data: App\Http\Controllers\PlatformGoogleController::edit(). The secret is never shown. --}}
@extends('layouts.admin', ['console' => true, 'nav' => 'platform-google'])
@section('title', 'Google')
@section('content')
<div class="page-head"><div><h1>Google</h1><p>One app at Google lets people continue with Google, connect their Google Calendar and get a Google Meet link for every booking.</p></div></div>
<div class="settings">
    <section class="settings__row" aria-labelledby="g-steps">
        <div class="settings__label"><h2 id="g-steps">At Google first</h2><p>You do this once, in the <a class="link" href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud console</a>.</p></div>
        <div class="settings__panel">
            <ol style="margin:0 0 24px;padding-left:20px;display:grid;gap:8px">
                <li>Make a project and switch on the <strong>Google Calendar API</strong> in it.</li>
                <li>Fill in the consent screen for <strong>External</strong> users. Add the permission <code class="cal-wrap">https://www.googleapis.com/auth/calendar.events</code>.</li>
                <li>Make an <strong>OAuth client ID</strong> of the type <strong>Web application</strong>, with both addresses below as authorized redirect URIs.</li>
                <li>Publish the app and ask Google to verify it. Until then only the test users you name there can connect a calendar, and their connection ends after 7 days.</li>
            </ol>
            @foreach ($addresses as $what => $address)
            <div class="field"><label class="label" for="g-address-{{ $loop->index }}">Redirect URI: {{ $what }}</label><div class="cal-feed-link"><input class="input" id="g-address-{{ $loop->index }}" value="{{ $address }}" readonly onclick="this.select()"><button type="button" class="btn btn--secondary" data-copy="#g-address-{{ $loop->index }}">Copy</button></div></div>
            @endforeach
        </div>
    </section>
    <section class="settings__row" aria-labelledby="g-keys">
        <div class="settings__label"><h2 id="g-keys">Your keys</h2><p>{{ $google['from_file'] ? 'The keys in the settings file of the server are used until you save some here.' : ($google['ready'] ? 'Keys are saved.' : 'Nothing is set up yet, so nobody sees anything of Google.') }}</p>@if ($changed)<p>Changed {{ $changed['at']->local()->format('j M Y') }}{{ $changed['by'] ? ' by '.$changed['by'] : '' }}.</p>@endif</div>
        <div class="settings__panel">
            <form method="POST" action="{{ route('platform.google.update') }}" data-dirty-guard autocomplete="off">@csrf @method('PUT')
                @if ($errors->any())<div class="alert alert--bad" role="alert" style="margin-bottom:16px">{{ $errors->first() }}</div>@endif
                <div class="field"><label class="label" for="g-id">Client ID</label><input class="input" id="g-id" name="client_id" maxlength="200" autocomplete="off" spellcheck="false" placeholder="….apps.googleusercontent.com" value="{{ old('client_id', $google['client_id']) }}"></div>
                <div class="field"><label class="label" for="g-secret">Client secret</label><input class="input" id="g-secret" name="client_secret" type="password" maxlength="200" autocomplete="new-password" aria-describedby="g-secret-h"><p class="hint" id="g-secret-h">{{ $google['has_secret'] ? 'One is saved. Leave this empty to keep it. For another client ID, enter its own secret.' : 'It is stored encrypted and never shown again.' }}</p></div>
                <input type="hidden" name="sign_in" value="0"><div class="field" style="margin-top:20px"><label class="check" for="g-login"><input type="checkbox" id="g-login" name="sign_in" value="1" @checked((bool) old('sign_in', $google['sign_in']))><span><strong>Continue with Google</strong><br>Shows the button on login, signup and the checkout for new customers.</span></label></div>
                <div class="form-actions"><button class="btn" type="submit">Save</button></div>
            </form>
        </div>
    </section>
    <section class="settings__row" aria-labelledby="g-meet">
        <div class="settings__label"><h2 id="g-meet">Google Meet</h2><p>{{ ! $meet ? 'Switched off.' : ($google['ready'] ? 'On for everybody, in every plan.' : 'Starts by itself once your keys are saved.') }}</p></div>
        <div class="settings__panel"><p>Each host connects their own Google account under Business hours and then chooses Google Meet in a meeting type. Once you have your own video rooms, you can switch Meet off under <a class="link" href="{{ route('platform.tools') }}">Sidebar &amp; tools</a>.</p></div>
    </section>
</div>
@endsection
