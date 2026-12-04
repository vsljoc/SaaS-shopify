{{--
    Choose a new password from the emailed link (design/notes/ACCOUNT.md §2, §3). Design:
    design/pages/store-reset-password.html. Needs $token and $email (from ?email=). Saving signs the
    shopper in. An expired or used link comes back as an error on `email`.
--}}
@extends('layouts.storefront')
@use('Illuminate\Support\Str')

@php
    $brand = $content['brand_name'] ?? ($site->store_name ?? 'this shop');
    $err = fn (string $field) => $errors->first($field);
    $describe = fn (string $field, ?string $hint = null) => trim(($err($field) ? $field.'-error ' : '').($hint ?? ''));
    $linkProblem = Str::contains($err('email'), ['expired', 'used']);
@endphp

@section('title', 'Choose a new password')

@section('content')
<div class="wrap">
    <div class="sf-auth sfc-auth">
        <div class="sf-auth__card">
            <h1 class="display">Choose a new password</h1>
            <p>For your account at {{ $brand }}. You’re signed in once it’s saved.</p>
            <form class="sfc-form" method="POST" action="{{ route('storefront.password.update') }}" novalidate>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                @if ($errors->any())
                    <div class="sf-alert sf-alert--bad sfc-errors" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-title">
                        <h2 id="error-title">Check {{ count($errors->keys()) }} {{ Str::plural('field', count($errors->keys())) }} to save your password</h2>
                        <ul>
                            @foreach ($errors->keys() as $field)
                                <li><a href="#{{ $field === 'token' ? 'email' : $field }}">{{ $errors->first($field) }}</a></li>
                            @endforeach
                        </ul>
                        @if ($linkProblem)<p><a class="sf-link" href="{{ route('storefront.password.request') }}">Ask for a new link</a></p>@endif
                    </div>
                @endif
                <div class="sf-field">
                    <label class="sf-label" for="email">Email</label>
                    <input class="sf-input" id="email" name="email" type="email" autocomplete="username" maxlength="254" required value="{{ old('email', $email ?? '') }}" @if ($err('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                    @if ($err('email'))<p class="sf-error" id="email-error">{{ $err('email') }}</p>@endif
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="password">New password</label>
                    <input class="sf-input" id="password" name="password" type="password" autocomplete="new-password" minlength="8" required @if ($err('password')) aria-invalid="true" @endif aria-describedby="{{ $describe('password', 'password-rules') }}">
                    @if ($err('password'))<p class="sf-error" id="password-error">{{ $err('password') }}</p>@endif
                    <ul class="sfc-rules" id="password-rules">
                        <li>At least 8 characters</li>
                        <li>Not your email address</li>
                    </ul>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="password_confirmation">Type it again</label>
                    <input class="sf-input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required @if ($err('password_confirmation')) aria-invalid="true" aria-describedby="password_confirmation-error" @endif>
                    @if ($err('password_confirmation'))<p class="sf-error" id="password_confirmation-error">{{ $err('password_confirmation') }}</p>@endif
                </div>
                <button class="sf-btn sf-btn--block" type="submit">Save and sign in</button>
            </form>
            <p class="sfc-auth-alt">Link not working? <a class="sf-link" href="{{ route('storefront.password.request') }}">Ask for a new one</a></p>
        </div>
    </div>
</div>
@endsection

@if ($errors->any())
    @push('scripts')
        <script>document.getElementById('error-summary')?.focus();</script>
    @endpush
@endif
