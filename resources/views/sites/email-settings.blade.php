@extends('layouts.admin', ['shellSite' => $site, 'nav' => 'email'])

@section('title', 'Site email')

@section('content')
<div class="page-head"><div><h1>Email for {{ $site->store_name }}</h1><p>Choose whether lead and booking notices are sent and which SMTP service delivers site email. Account security messages remain enabled.</p></div></div>
@if (session('status'))<div class="alert" role="status">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert--bad" role="alert">{{ $errors->first() }}</div>@endif
<section class="sheet"><form method="POST" action="{{ route('sites.email.update', $site->id) }}">@csrf @method('PUT')
    <p><label><input type="checkbox" name="enabled" value="1" @checked($settings->enabled)> Send lead and booking email</label></p>
    <p><label for="mailer">Email service</label><select class="input" id="mailer" name="mailer"><option value="platform" @selected($settings->mailer === 'platform')>Studio email</option><option value="custom" @selected($settings->mailer === 'custom')>My SMTP server</option></select></p>
    <p><label for="from-name">Sender name</label><input class="input" id="from-name" name="from_name" value="{{ old('from_name', $settings->from_name) }}" maxlength="120"></p>
    <p><label for="from-address">Sender email (required for custom SMTP)</label><input class="input" id="from-address" name="from_address" type="email" value="{{ old('from_address', $settings->from_address) }}"></p>
    <h2>Custom SMTP</h2><p>Complete these fields when using your own SMTP server. Leave the password blank to keep the saved password.</p>
    <p><label for="smtp-host">Host</label><input class="input" id="smtp-host" name="smtp_host" value="{{ old('smtp_host', $settings->smtp_host) }}" autocomplete="off"></p>
    <p><label for="smtp-port">Port</label><select class="input" id="smtp-port" name="smtp_port"><option value="">Select port</option><option value="587" @selected(old('smtp_port', $settings->smtp_port) == 587)>587 (TLS)</option><option value="465" @selected(old('smtp_port', $settings->smtp_port) == 465)>465 (SSL)</option></select></p>
    <p><label for="smtp-scheme">Connection</label><select class="input" id="smtp-scheme" name="smtp_scheme"><option value="">Select</option><option value="smtp" @selected(old('smtp_scheme', $settings->smtp_scheme) === 'smtp')>SMTP with TLS</option><option value="smtps" @selected(old('smtp_scheme', $settings->smtp_scheme) === 'smtps')>SMTPS</option></select></p>
    <p><label for="smtp-username">Username</label><input class="input" id="smtp-username" name="smtp_username" value="{{ old('smtp_username', $settings->smtp_username) }}" autocomplete="off"></p>
    <p><label for="smtp-password">Password</label><input class="input" id="smtp-password" name="smtp_password" type="password" autocomplete="new-password" placeholder="{{ $settings->encrypted_smtp_password ? 'Saved — leave blank to keep' : 'Enter password' }}"></p>
    <button class="btn" type="submit">Save email settings</button>
</form></section>
@endsection
