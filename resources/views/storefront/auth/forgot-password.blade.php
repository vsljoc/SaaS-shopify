{{--
    "Forgot your password?" (design/notes/ACCOUNT.md §2, §3). Designs: design/pages/store-forgot-password.html,
    store-forgot-password--sent.html. The flash `status` says a link is on its way (the same answer
    whether or not the address has an account).
--}}
@extends('layouts.storefront')

@php
    $sent = session('status');
    $emailError = $errors->first('email');
@endphp

@section('title', 'Forgot your password?')

@section('content')
<div class="wrap">
    <div class="sf-auth sfc-auth">
        <div class="sf-auth__card">
            @if ($sent)
                <h1 class="display">Check your email</h1>
                <p class="sf-alert sf-alert--ok sfc-auth-status" role="status">{{ $sent }}</p>
                <p class="sfc-fine sfc-auth-after">Nothing after a few minutes? Look in spam, or send it again.</p>
            @else
                <h1 class="display">Forgot your password?</h1>
                <p>Enter the email you use here and we’ll send you a link to choose a new one.</p>
            @endif
            <form class="sfc-form" method="POST" action="{{ route('storefront.password.email') }}" novalidate>
                @csrf
                <div class="sf-field">
                    <label class="sf-label" for="email">Email</label>
                    <input class="sf-input" id="email" name="email" type="email" autocomplete="email" maxlength="254" required value="{{ old('email') }}" @if ($emailError) aria-invalid="true" aria-describedby="email-error" @endif>
                    @if ($emailError)<p class="sf-error" id="email-error">{{ $emailError }}</p>@endif
                </div>
                <button class="sf-btn sf-btn--block {{ $sent ? 'sf-btn--ghost' : '' }}" type="submit">{{ $sent ? 'Send the link again' : 'Email me a link' }}</button>
            </form>
            <p class="sfc-auth-alt">Remembered it? <a class="sf-link" href="{{ route('storefront.login') }}">Sign in</a></p>
        </div>
    </div>
</div>
@endsection
