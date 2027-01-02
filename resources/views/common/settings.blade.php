@extends('layouts.admin', ['nav' => 'settings'])

@section('title', 'Account settings')
@section('main_class', 'app-main--narrow')

@php
    // Design: design/pages/account-settings.html. Profile errors use the default bag,
    // password errors their own 'password' bag (UpdatePasswordRequest), so each panel shows its own.
    $pw = $errors->password;
    $pwField = function (string $name, string $label, string $autocomplete, ?string $hint = null, bool $rules = false) use ($pw) {
        return compact('name', 'label', 'autocomplete', 'hint', 'rules') + ['error' => $pw->first($name)];
    };
    $passwordFields = [
        $pwField('current_password', 'Current password', 'current-password'),
        $pwField('password', 'New password', 'new-password', 'At least 8 characters, with upper and lower case letters, a number and a symbol.', true),
        $pwField('password_confirmation', 'Confirm new password', 'new-password'),
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Account settings</h1>
            <p>Your name, sign-in email and password. These apply to every site you work on.</p>
        </div>
    </div>

    <x-pages :of="['profile' => 'Profile', 'password' => 'Password', 'notifications' => 'Notifications', 'two-step' => 'Two-step sign-in']" />
    <div class="settings">
        <section data-page="profile" class="settings__row" aria-labelledby="s-profile">
            <div class="settings__label">
                <h2 id="s-profile">Profile</h2>
                <p>Your name shows on the Team page of every site you belong to.</p>
            </div>
            <form class="settings__panel" method="POST" action="{{ route('settings.profile') }}" novalidate>
                @csrf
                @method('PUT')
                <div class="field">
                    <label class="label" for="name">Name</label>
                    @error('name')<p class="error" id="name-error">{{ $message }}</p>@enderror
                    <input class="input" type="text" id="name" name="name" maxlength="255" required autocomplete="name" value="{{ old('name', $user->name) }}" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                </div>
                <div class="field">
                    <p class="label" id="email-label">Email address</p>
                    <p class="readonly-line" aria-labelledby="email-label">
                        <span>{{ $user->email }}</span>
                        @if ($user->hasVerifiedEmail())<span class="badge badge--ok">Confirmed</span>@else<span class="badge badge--warn">Not confirmed yet</span>@endif
                    </p>
                    <p class="hint">You sign in with this address. It can't be changed here.</p>
                </div>
                <div class="form-actions form-actions--end"><button class="btn" type="submit">Save name</button></div>
            </form>
        </section>

        <section data-page="password" class="settings__row" aria-labelledby="s-password">
            <div class="settings__label">
                <h2 id="s-password">Password</h2>
                <p>You stay signed in on this device after changing it.</p>
            </div>
            <div class="stack stack--tight">
                @if ($pw->any())
                    <div class="alert alert--bad" role="alert"><x-icon name="alert" /><span><strong>Password not changed.</strong> Fix the {{ $pw->count() === 1 ? 'field' : $pw->count().' fields' }} below.</span></div>
                @endif
                <div class="settings__panel settings__closed" data-job-hide><p>Use one that you use nowhere else.</p><a class="btn btn--secondary" href="#password-job">Change password</a></div>
                <form class="settings__panel" id="password-job" data-job="Change your password" data-job-note="It applies to every site you work on" @if ($pw->any()) data-job-open @endif method="POST" action="{{ route('settings.password') }}" novalidate>
                    @csrf
                    @method('PUT')
                    @foreach ($passwordFields as $f)
                        @php($describedBy = trim(($f['hint'] ? $f['name'].'-hint ' : '').($f['error'] ? $f['name'].'-error ' : '').($f['rules'] ? $f['name'].'-rules' : '')))
                        <div class="field">
                            <label class="label" for="{{ $f['name'] }}">{{ $f['label'] }}</label>
                            @if ($f['error'])<p class="error" id="{{ $f['name'] }}-error">{{ $f['error'] }}</p>@endif
                            <div class="password-wrap">
                                <input class="input" type="password" id="{{ $f['name'] }}" name="{{ $f['name'] }}" autocomplete="{{ $f['autocomplete'] }}" required data-miss="{{ ['current_password' => 'Enter your current password', 'password' => 'Choose a new password', 'password_confirmation' => 'Write the new password once more'][$f['name']] }}"
                                    @if ($f['name'] === 'password') minlength="8" pattern="(?=.*\p{Ll})(?=.*\p{Lu})(?=.*\p{N})(?=.*[\p{Z}\p{S}\p{P}]).*" data-wrong="It needs an upper and a lower case letter, a number and a symbol" @elseif ($f['name'] === 'password_confirmation') data-same="password" data-wrong="The two new passwords are not the same" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif @if($f['error']) aria-invalid="true" @endif>
                                <button class="reveal" type="button" data-reveal="{{ $f['name'] }}" aria-pressed="false" aria-label="Show {{ strtolower($f['label']) }}">Show</button>
                            </div>
                            @if ($f['hint'])<p class="hint" id="{{ $f['name'] }}-hint">{{ $f['hint'] }}</p>@endif
                            @if ($f['rules'])
                                <ul class="pw-rules" id="{{ $f['name'] }}-rules" data-pw-rules="password" data-pw-confirm="password_confirmation" aria-label="Password checks">
                                    <li data-rule="min:8">8 characters or more</li>
                                    <li data-rule="match">Both new passwords match</li>
                                </ul>
                            @endif
                        </div>
                    @endforeach
                    <div class="form-actions form-actions--end"><button class="btn btn--secondary" type="submit">Change password</button></div>
                </form>
            </div>
        </section>
        @include('common.partials.notifications')
        <div data-page="two-step" class="settings-two-step">@include('common.partials.two-step')</div>
    </div>
@endsection
