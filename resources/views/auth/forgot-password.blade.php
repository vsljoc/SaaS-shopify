{{-- "Forgot your password?" The answer is the same for an address without an account. --}}
@extends('layouts.auth')
@section('title', 'Forgot your password?')
@section('top')
    <p class="auth__switch"><a href="{{ route('login') }}">Back to log in</a></p>
@endsection
@section('say', 'Everything is where you left it.')
@section('aside')
    @include('auth.partials.tool-shot', ['shot' => 'dashboard', 'more' => 'Your sites, orders and team stay as they are while you choose a new password.'])
@endsection
@section('content')
    <h1>Forgot your password?</h1>
    <p>Enter the email address of your account. We send a link to choose a new one.</p>
    @if (session('status'))
        <div class="alert alert--ok auth-flash" role="status"><x-icon name="check" /><span>{{ session('status') }} Nothing there after a few minutes? Look in your spam folder.</span></div>
    @endif
    @error('link')<div class="alert alert--bad auth-flash" role="alert"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <div class="field">
            <label class="label" for="email">Email address</label>
            <input class="input" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" maxlength="255" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')<p class="error" id="email-error">{{ $message }}</p>@enderror
        </div>
        <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Email me a link</button></div>
    </form>
@endsection
