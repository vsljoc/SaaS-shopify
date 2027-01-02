{{--
    Log in. Also rendered by errors/429 when the central-login limit is hit ($throttled, $wait).
    A wrong email/password pair arrives as the generic AuthService::INVALID_CREDENTIALS message on
    "email"; it is shown once, above the form, never as a field error.
--}}
@extends('layouts.auth')

@section('title', 'Log in')

@section('top')
    <p class="auth__switch"><span>New to {{ config('platform.name') }}?</span> <a href="{{ route('auth.register.show') }}">Create an account</a></p>
@endsection

@section('say', 'Everything is where you left it.')
@section('aside_label', 'About '.config('platform.name'))
@section('aside')
    @include('auth.partials.tool-shot', ['shot' => 'dashboard', 'more' => 'Home lists what needs you first: orders to send, products that sold out, a visitor waiting for an answer.'])
@endsection

@section('content')
    @php
        $throttled = $throttled ?? false;
        $credentialError = $errors->first('email') === \App\Services\AuthService::INVALID_CREDENTIALS;
        $emailError = $credentialError ? null : $errors->first('email');
        $passwordError = $errors->first('password');
        $typedEmail = $throttled && is_string(request()->input('email')) ? request()->input('email') : '';
        $alertId = ($throttled || $credentialError) ? 'login-alert' : null;
    @endphp
    <h1>Log in to {{ config('platform.name') }}</h1>
    <p>Your sites, orders and team are where you left them.</p>
    @if (session('status'))
        <div class="alert alert--ok auth-flash" role="status"><x-icon name="check" /><span>{{ session('status') }}</span></div>
    @endif
    @include('auth.partials.google')
    <form method="POST" action="{{ route('auth.login') }}">
        @csrf
        @if ($throttled)
            <div class="alert alert--warn auth-flash" id="login-alert" role="alert"><x-icon name="info" /><span><strong>Too many attempts.</strong> Wait {{ $wait ?? 'a minute' }}, then try again. This limit protects your account.</span></div>
        @elseif ($credentialError)
            <div class="alert alert--bad auth-flash" id="login-alert" role="alert"><x-icon name="alert" /><span>{{ \App\Services\AuthService::INVALID_CREDENTIALS }}</span></div>
        @endif
        <div class="field">
            <label class="label" for="email">Email address</label>
            <input class="input" id="email" name="email" type="email" value="{{ old('email', $typedEmail) }}" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" required
                @if ($emailError) aria-invalid="true" aria-describedby="email-error" @elseif ($alertId) aria-describedby="{{ $alertId }}" @endif>
            @if ($emailError)<p class="error" id="email-error">{{ $emailError }}</p>@endif
        </div>
        <div class="field">
            <label class="label" for="password">Password</label>
            <div class="password-wrap">
                <input class="input" id="password" name="password" type="password" autocomplete="current-password" required
                    @if ($passwordError) aria-invalid="true" aria-describedby="password-error" @elseif ($alertId) aria-describedby="{{ $alertId }}" @endif>
                <button class="reveal" type="button" data-reveal="password" aria-controls="password" aria-pressed="false">Show</button>
            </div>
            @if ($passwordError)<p class="error" id="password-error">{{ $passwordError }}</p>@endif
        </div>
        <p class="auth-forgot"><a class="link" href="{{ route('password.request') }}">Forgot your password?</a></p>
        <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Log in</button></div>
    </form>
@endsection
