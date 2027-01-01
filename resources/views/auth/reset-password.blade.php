{{-- A new password, from the link in the email. --}}
@extends('layouts.auth')
@section('title', 'Choose a new password')
@section('top')
    <p class="auth__switch"><a href="{{ route('login') }}">Back to log in</a></p>
@endsection
@section('say', 'Everything is where you left it.')
@section('aside')
    @include('auth.partials.tool-shot', ['shot' => 'dashboard', 'more' => 'Your sites, orders and team stay as they are while you choose a new password.'])
@endsection
@section('content')
    @php($passwordError = $errors->first('password'))
    <h1>Choose a new password</h1>
    <p>You are signed out on every device, then you log in with the new one.</p>
    @error('link')
        <div class="alert alert--bad auth-flash" role="alert"><x-icon name="alert" /><span>{{ $message }} <a class="link" href="{{ route('password.request') }}">Get a new link</a></span></div>
    @enderror
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="field">
            <label class="label" for="email">Email address</label>
            <input class="input" id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="username" autocapitalize="off" spellcheck="false" maxlength="255" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')<p class="error" id="email-error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label class="label" for="password">New password</label>
            <div class="password-wrap">
                <input class="input" id="password" name="password" type="password" autocomplete="new-password" required aria-describedby="pw-rules{{ $passwordError ? ' password-error' : '' }}" @if ($passwordError) aria-invalid="true" @endif>
                <button class="reveal" type="button" data-reveal="password" aria-controls="password" aria-pressed="false">Show</button>
            </div>
            @if ($passwordError)<p class="error" id="password-error">{{ $passwordError }}</p>@endif
            <ul class="pw-rules" id="pw-rules" data-pw-rules="password" data-pw-confirm="password_confirmation" aria-label="Password needs">
                <li data-rule="min:8">At least 8 characters</li>
                <li data-rule="mixed">Upper and lower case letters</li>
                <li data-rule="number">A number</li>
                <li data-rule="symbol">A symbol, such as ! or #</li>
                <li data-rule="match">Both passwords match</li>
            </ul>
        </div>
        <div class="field">
            <label class="label" for="password_confirmation">Confirm new password</label>
            <div class="password-wrap">
                <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                <button class="reveal" type="button" data-reveal="password_confirmation" aria-controls="password_confirmation" aria-pressed="false">Show</button>
            </div>
        </div>
        <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Save the new password</button></div>
    </form>
@endsection
