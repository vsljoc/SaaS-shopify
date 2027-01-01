{{--
    Create an account (AuthRequest register rules). The password rules are listed before submit and
    tick as they are met (platform.js [data-pw-rules]). On success the controller sends people to
    verification.notice.
--}}
@extends('layouts.auth')

@section('title', 'Create an account')

@section('top')
    <p class="auth__switch"><span>Have an account?</span> <a href="{{ route('login') }}">Log in</a></p>
@endsection

@section('say', 'An account first, then your own address.')
@section('aside_label', 'About '.config('platform.name'))
@section('aside')
    @include('auth.partials.tool-shot', ['shot' => 'editor', 'more' => 'Pick a template, change the words, colours and pictures, and publish when it looks right.'])
@endsection

@section('content')
    @php
        $labels = [
            'name' => 'Your name', 'email' => 'Email address', 'password' => 'Password',
            'password_confirmation' => 'Confirm password', 'city' => 'City', 'state' => 'State',
            'postal_code' => 'Postal code', 'country' => 'Country',
        ];
        $failed = array_values(array_filter(array_keys($labels), fn ($field) => $errors->has($field)));
        $emailError = $errors->first('email');
        $emailTaken = $emailError === __('validation.unique', ['attribute' => 'email']);
        $passwordError = $errors->first('password');
    @endphp
    <h1>Create your account</h1>
    <p>It takes two minutes. Next you confirm your email, then name your first site.</p>
    <form method="POST" action="{{ route('auth.register') }}">
        @csrf
        @if (count($failed))
            <div class="errors-summary" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-summary-title">
                <h2 id="error-summary-title">{{ count($failed) }} {{ count($failed) === 1 ? 'field needs' : 'fields need' }} changes</h2>
                <ul>
                    @foreach ($failed as $field)
                        <li><a href="#{{ $field }}">{{ $labels[$field] }}: {{ $errors->first($field) }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif

        @include('auth.partials.field', ['id' => 'name', 'label' => 'Your name', 'autocomplete' => 'name', 'maxlength' => 255])

        <div class="field">
            <label class="label" for="email">Email address</label>
            <input class="input" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" maxlength="255" required
                aria-describedby="{{ $emailError ? 'email-error' : 'email-hint' }}" @if ($emailError) aria-invalid="true" @endif>
            @if ($emailError)
                <p class="error" id="email-error">{{ $emailError }} @if ($emailTaken)<a class="link" href="{{ route('login') }}">Log in instead</a>@endif</p>
            @else
                <p class="hint" id="email-hint">We send a confirmation link here.</p>
            @endif
        </div>

        <div class="field">
            <label class="label" for="password">Password</label>
            <div class="password-wrap">
                <input class="input" id="password" name="password" type="password" autocomplete="new-password" required
                    aria-describedby="pw-rules{{ $passwordError ? ' password-error' : '' }}" @if ($passwordError) aria-invalid="true" @endif>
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
            <label class="label" for="password_confirmation">Confirm password</label>
            <div class="password-wrap">
                <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                <button class="reveal" type="button" data-reveal="password_confirmation" aria-controls="password_confirmation" aria-pressed="false">Show</button>
            </div>
        </div>

        <fieldset class="auth-group" aria-describedby="where-hint">
            <legend>Where you are based</legend>
            <p class="hint" id="where-hint">Kept on your account for billing. Your sites can sell anywhere.</p>
            <div class="field-row">
                @include('auth.partials.field', ['id' => 'city', 'label' => 'City', 'autocomplete' => 'address-level2', 'maxlength' => 255])
                @include('auth.partials.field', ['id' => 'state', 'label' => 'State', 'autocomplete' => 'address-level1', 'maxlength' => 255])
            </div>
            <div class="field-row">
                @include('auth.partials.field', ['id' => 'postal_code', 'label' => 'Postal code', 'autocomplete' => 'postal-code', 'maxlength' => 20])
                @include('auth.partials.field', ['id' => 'country', 'label' => 'Country', 'autocomplete' => 'country-name', 'maxlength' => 255])
            </div>
        </fieldset>

        @php($legal = app(\App\Services\Company::class)->pages())
        @if (isset($legal['terms'], $legal['privacy-policy']))<p class="hint">By creating an account you accept the <a class="link" href="{{ url('/terms') }}" target="_blank" rel="noopener">terms</a> and the <a class="link" href="{{ url('/privacy-policy') }}" target="_blank" rel="noopener">privacy policy</a>.</p>@endif
        <div class="form-actions"><button class="btn btn--action btn--lg btn--block" type="submit">Create account</button></div>
    </form>
@endsection
