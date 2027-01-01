{{-- The second step of signing in: the password was right, now the code. --}}
@extends('layouts.auth')
@section('title', 'Enter your code')
@section('say', 'One more step, so only you get in.')
@section('aside')
    @include('auth.partials.tool-shot', ['shot' => 'dashboard', 'more' => 'Home lists what needs you first: orders to send, products that sold out, a visitor waiting for an answer.'])
@endsection
@section('content')
    <h1>Enter your code</h1>
    <p>Open the authenticator app on your phone and type the six numbers it shows for {{ config('platform.name') }}.</p>
    <form method="POST" action="{{ route('auth.two-step.check') }}">
        @csrf
        <div class="field">
            <label class="label" for="code">Code</label>
            <input class="input" id="code" name="code" type="text" inputmode="text" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="20" required autofocus @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            @error('code')<p class="error" id="code-error">{{ $message }}</p>@enderror
            <p class="hint">Phone lost? Type one of your recovery codes instead.</p>
        </div>
        <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Log in</button></div>
    </form>
    <p class="auth-forgot"><a class="link" href="{{ route('login') }}">Back to log in</a></p>
@endsection
