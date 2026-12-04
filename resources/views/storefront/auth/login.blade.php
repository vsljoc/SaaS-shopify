@extends('layouts.storefront')

@php
    $brand = $content['brand_name'] ?? $site->store_name;
    $redirect = $redirect ?? null;
    $authError = $errors->first('email');
    $passwordError = $errors->first('password');
    $toCheckout = $redirect === route('storefront.checkout', [], false);
    // e.g. "Your password was changed, so you were signed out." (StorefrontSessionGuard)
    $status = session('status');
@endphp

@section('title', 'Sign in')

@section('content')
<div class="wrap">
    <div class="sf-auth sfc-auth">
        <div class="sf-auth__card">
            <h1 class="display">Sign in</h1>
            <p>{{ $toCheckout ? 'Sign in to finish your order.' : 'Sign in to check out and follow your orders.' }}</p>
            <form class="sfc-form" method="POST" action="{{ route('storefront.login') }}" novalidate>
                @csrf
                @if ($redirect)<input type="hidden" name="redirect" value="{{ $redirect }}">@endif
                @if ($status && ! $authError)
                    <p class="sf-alert sf-alert--ok" role="status">{{ $status }}</p>
                @endif
                @if ($authError)
                    <p class="sf-alert sf-alert--bad" role="alert" id="login-error">{{ $authError }}</p>
                @endif
                <div class="sf-field">
                    <label class="sf-label" for="email">Email</label>
                    <input class="sf-input" id="email" name="email" type="email" autocomplete="email" maxlength="255" required value="{{ old('email') }}" @if ($authError) aria-invalid="true" aria-describedby="login-error" @endif>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="password">Password</label>
                    <input class="sf-input" id="password" name="password" type="password" autocomplete="current-password" required @if ($passwordError) aria-invalid="true" aria-describedby="password-error" @endif>
                    @if ($passwordError)<p class="sf-error" id="password-error">{{ $passwordError }}</p>@endif
                    @if (Route::has('storefront.password.request'))
                        <p class="sfc-forgot"><a class="sf-link" href="{{ route('storefront.password.request') }}">Forgot your password?</a></p>
                    @endif
                </div>
                <label class="sf-check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> <span>Keep me signed in on this device</span></label>
                <button class="sf-btn sf-btn--block" type="submit">Sign in</button>
            </form>
            <p class="sfc-auth-alt">New to {{ $brand }}? <a class="sf-link" href="{{ route('storefront.register', $redirect ? ['redirect' => $redirect] : []) }}">Create an account</a></p>
        </div>
    </div>
</div>
@endsection
