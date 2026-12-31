@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'email'])

@section('title', 'Site email')

@php($mailer = old('mailer', $settings->mailer))
@section('content')
<div class="page-head"><div><h1>Email</h1><p>Who sends the email of {{ $site->store_name }}, and in whose name. Messages about account security are always sent.</p></div></div>
<form method="POST" action="{{ route('sites.email.update', $site->id) }}" data-dirty-guard>@csrf @method('PUT')
    <div class="settings">
        <section class="settings__row" aria-labelledby="em-what"><div class="settings__label"><h2 id="em-what">Notices to you</h2><p>An email when an enquiry or a booking comes in.</p></div>
            <div class="settings__panel"><div class="switch-row"><div><label class="label" for="em-on">Send enquiry and booking email</label><p class="hint">Without it you only see them here.</p></div><span class="switch"><input type="checkbox" id="em-on" name="enabled" value="1" @checked(old('_token') ? old('enabled') : $settings->enabled)><span></span></span></div></div></section>
        <section class="settings__row" aria-labelledby="em-from"><div class="settings__label"><h2 id="em-from">Sender</h2><p>What people see next to the message.</p></div>
            <div class="settings__panel">
                <div class="field"><label class="label" for="from-name">Name <span class="opt">(optional)</span></label><input class="input" id="from-name" name="from_name" value="{{ old('from_name', $settings->from_name) }}" maxlength="120" placeholder="{{ $site->store_name }}"></div>
                <div class="field"><label class="label" for="from-address">Email address</label>@error('from_address')<p class="error">{{ $message }}</p>@enderror<input class="input" id="from-address" name="from_address" type="email" value="{{ old('from_address', $settings->from_address) }}" maxlength="255" data-need-if="mailer=custom" data-miss="Your own server needs a sender address"><p class="hint">Needed with your own mail server. It has to be a mailbox that server may send for.</p></div>
            </div></section>
        <section class="settings__row" aria-labelledby="em-how"><div class="settings__label"><h2 id="em-how">Who sends it</h2><p>Studio works at once. With your own server the messages come from your domain.</p></div>
            <div class="settings__panel">
                <fieldset class="field fieldset"><legend class="sr-only">Who sends it</legend><div class="choice-grid">
                    <label class="choice choice--radio"><input type="radio" name="mailer" value="platform" @checked($mailer !== 'custom')><span class="choice__title">Studio</span><span class="choice__text">Nothing to set up.</span></label>
                    <label class="choice choice--radio"><input type="radio" name="mailer" value="custom" @checked($mailer === 'custom') data-warn-if='["custom"]' data-warn="If a value below is wrong, messages do not arrive. Your email provider lists them under “SMTP”."><span class="choice__title">My own mail server</span><span class="choice__text">You need the SMTP values of your email provider.</span></label>
                </div></fieldset>
                <div data-when="mailer=custom">
                    <div class="field-row">
                        <div class="field"><label class="label" for="smtp-host">Server</label>@error('smtp_host')<p class="error">{{ $message }}</p>@enderror<input class="input" id="smtp-host" name="smtp_host" value="{{ old('smtp_host', $settings->smtp_host) }}" maxlength="255" autocomplete="off" spellcheck="false" placeholder="smtp.example.com" data-need-if="mailer=custom" data-miss="Which server sends your email?" pattern="[A-Za-z0-9][A-Za-z0-9.\-]*\.[A-Za-z]{2,}" data-wrong="Only the server name, like smtp.example.com"></div>
                        <div class="field"><label class="label" for="smtp-port">Port</label>@error('smtp_port')<p class="error">{{ $message }}</p>@enderror<select class="select" id="smtp-port" name="smtp_port" data-need-if="mailer=custom" data-miss="Choose the port your provider names"><option value="">Choose a port</option>@foreach (['587' => '587, with TLS', '465' => '465, with SSL'] as $port => $label)<option value="{{ $port }}" @selected((string) old('smtp_port', $settings->smtp_port) === (string) $port)>{{ $label }}</option>@endforeach</select></div>
                    </div>
                    <div class="field-row">
                        <div class="field"><label class="label" for="smtp-username">User name</label>@error('smtp_username')<p class="error">{{ $message }}</p>@enderror<input class="input" id="smtp-username" name="smtp_username" value="{{ old('smtp_username', $settings->smtp_username) }}" maxlength="255" autocomplete="off" spellcheck="false" data-need-if="mailer=custom" data-miss="Usually your full email address"></div>
                        <div class="field"><label class="label" for="smtp-password">Password</label>@error('smtp_password')<p class="error">{{ $message }}</p>@enderror<input class="input" id="smtp-password" name="smtp_password" type="password" maxlength="500" autocomplete="new-password" @if ($settings->encrypted_smtp_password) placeholder="Saved. Leave empty to keep it" @else data-need-if="mailer=custom" data-miss="Enter the password of the mailbox" @endif><p class="hint">Stored encrypted and never shown again.</p></div>
                    </div>
                </div>
            </div></section>
    </div>
    <div class="savebar"><span class="state" data-save-state>{{ $errors->any() ? 'Not saved. Fix the fields above.' : 'All changes saved' }}</span><div class="form-actions" style="margin:0"><button class="btn" type="submit">Save email settings</button></div></div>
</form>
@endsection
