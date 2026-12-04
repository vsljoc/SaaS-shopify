@extends('layouts.storefront')
@use('Illuminate\Support\Str')

@php
    $redirect = $redirect ?? null;
    $err = fn (string $field) => $errors->first($field);
    $labels = ['name' => 'name', 'email' => 'email', 'phone' => 'phone', 'password' => 'password', 'password_confirmation' => 'password_confirmation'];
@endphp

@section('title', 'Create an account')

@section('content')
<div class="wrap">
    <div class="sf-auth sfc-auth">
        <div class="sf-auth__card">
            <h1 class="display">Create an account</h1>
            <p>An account lets you check out and follow your orders.</p>
            <form class="sfc-form" method="POST" action="{{ route('storefront.register') }}" novalidate>
                @csrf
                @if ($redirect)<input type="hidden" name="redirect" value="{{ $redirect }}">@endif
                @if ($errors->any())
                    <div class="sf-alert sf-alert--bad sfc-errors" id="error-summary" role="alert" tabindex="-1" aria-labelledby="reg-error-title">
                        <h2 id="reg-error-title">Check {{ count($errors->keys()) }} {{ Str::plural('field', count($errors->keys())) }} to create your account</h2>
                        <ul>
                            @foreach ($errors->keys() as $field)
                                <li><a href="#{{ $labels[$field] ?? 'name' }}">{{ $errors->first($field) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="sf-field">
                    <label class="sf-label" for="name">Full name</label>
                    <input class="sf-input" id="name" name="name" type="text" autocomplete="name" maxlength="255" required value="{{ old('name') }}" @if ($err('name')) aria-invalid="true" aria-describedby="name-error" @endif>
                    @if ($err('name'))<p class="sf-error" id="name-error">{{ $err('name') }}</p>@endif
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="email">Email</label>
                    <input class="sf-input" id="email" name="email" type="email" autocomplete="email" maxlength="255" required value="{{ old('email') }}" @if ($err('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                    @if ($err('email'))
                        <p class="sf-error" id="email-error">{{ $err('email') }}@if (Str::contains($err('email'), 'already exists')) <a class="sf-link" href="{{ route('storefront.login', $redirect ? ['redirect' => $redirect] : []) }}" style="color:inherit">Sign in instead</a>@endif</p>
                    @endif
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="phone">Phone <span class="sfc-optional">(optional)</span></label>
                    <input class="sf-input" id="phone" name="phone" type="tel" autocomplete="tel" maxlength="20" value="{{ old('phone') }}" @if ($err('phone')) aria-invalid="true" @endif aria-describedby="{{ $err('phone') ? 'phone-error ' : '' }}phone-hint">
                    @if ($err('phone'))<p class="sf-error" id="phone-error">{{ $err('phone') }}</p>@endif
                    <p class="sf-hint" id="phone-hint">Fills in your delivery details at checkout.</p>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="password">Password</label>
                    <input class="sf-input" id="password" name="password" type="password" autocomplete="new-password" minlength="8" required @if ($err('password')) aria-invalid="true" @endif aria-describedby="{{ $err('password') ? 'password-error ' : '' }}password-hint">
                    @if ($err('password'))<p class="sf-error" id="password-error">{{ $err('password') }}</p>@endif
                    <p class="sf-hint" id="password-hint">At least 8 characters.</p>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="password_confirmation">Confirm password</label>
                    <input class="sf-input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required @if ($err('password_confirmation')) aria-invalid="true" aria-describedby="password_confirmation-error" @endif>
                    @if ($err('password_confirmation'))<p class="sf-error" id="password_confirmation-error">{{ $err('password_confirmation') }}</p>@endif
                </div>
                <button class="sf-btn sf-btn--block" type="submit">Create account</button>
            </form>
            <p class="sfc-auth-alt">Already have an account? <a class="sf-link" href="{{ route('storefront.login', $redirect ? ['redirect' => $redirect] : []) }}">Sign in</a></p>
        </div>
    </div>
</div>
@endsection

@if ($errors->any())
    @push('scripts')
        <script>document.getElementById('error-summary')?.focus();</script>
    @endpush
@endif
