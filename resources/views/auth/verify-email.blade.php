{{--
    Check your inbox (verification.notice). Resend is throttled (6 a minute); the only status that
    lands here is the resend confirmation. The local tool shows only when APP_ENV is local and mail
    goes to the log, matching AuthController::verifyLocal().
--}}
@extends('layouts.auth')

@php
    $user = auth()->user();
    $verified = $user->hasVerifiedEmail();
    $fromName = config('mail.from.name', config('platform.name'));
@endphp

@section('title', $verified ? 'Email confirmed' : 'Check your inbox')

@section('top')
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="auth-linkbtn" type="submit">Log out</button></form>
@endsection

@section('say', 'Look for this email from '.$fromName.'.')
@section('aside_label', 'The email to look for')
@section('aside')
    @include('auth.partials.mail-fragment', [
        'label' => 'The confirmation email from '.$fromName.', subject Verify Email Address, with a Verify Email Address button',
        'subject' => 'Verify Email Address',
        'to' => $user->email,
        'lines' => ['Please click the button below to verify your email address.'],
        'button' => 'Verify Email Address',
        'after' => ['If you did not create an account, no further action is required.'],
    ])
@endsection

@section('content')
    @if ($verified)
        <h1>Your email is confirmed</h1>
        <p>You can create and publish sites now.</p>
        <div class="form-actions"><a class="btn btn--action btn--lg" href="{{ route('sites.index') }}">Go to your sites</a></div>
    @else
        <h1>Check your inbox</h1>
        <p>Open the link we sent to confirm your email. Then you can create your first site.</p>
        @if (session('status'))
            <div class="alert alert--ok auth-flash" role="status"><x-icon name="check" /><span><strong>{{ session('status') }}</strong> Earlier links still work until they expire.</span></div>
        @endif
        <div class="verify-mail">
            <span class="muted">Sent to</span>
            <strong>{{ $user->email }}</strong>
            <span class="hint">The link works for {{ (int) config('auth.verification.expire', 60) }} minutes. Check spam if it has not arrived.</span>
        </div>
        <form class="auth-resend" method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button class="btn btn--secondary" type="submit">Send a new link</button>
        </form>
        <form class="auth-wrong" method="POST" action="{{ route('logout') }}">
            @csrf
            <span>Wrong address?</span> <button class="auth-linkbtn" type="submit">Log out and sign up again</button>
        </form>

        @if (app()->environment('local') && config('mail.default') === 'log')
            <section class="local-tool" aria-labelledby="local-title">
                <h2 id="local-title">Local testing</h2>
                <p>This copy of {{ config('platform.name') }} writes email to the log instead of sending it, so you can skip the inbox.</p>
                <form method="POST" action="{{ route('verification.local') }}">
                    @csrf
                    <button class="btn btn--secondary" type="submit">Verify for local testing</button>
                </form>
                <p class="local-tool__why">Shown because APP_ENV is local and MAIL_MAILER is log.</p>
            </section>
        @endif
    @endif
@endsection
