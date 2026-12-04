{{--
    Account settings (design/notes/ACCOUNT.md §2, §3). Designs: design/pages/store-account-settings.html,
    store-account-settings--errors.html. Needs $customer (name, email, phone, marketing_opt_in) and
    $hasOrders. Four forms, each with its own error bag: profile, email, password, delete.
--}}
@extends('layouts.storefront')
@use('Illuminate\Support\Str')

@php
    $brand = $content['brand_name'] ?? ($site->store_name ?? 'this shop');
    $hasOrders = (bool) ($hasOrders ?? false);
    $bags = [
        'profile' => $errors->getBag('profile'),
        'email' => $errors->getBag('email'),
        'password' => $errors->getBag('password'),
        'delete' => $errors->getBag('delete'),
    ];
    // Field ids carry the form's name: several forms here have a current_password.
    $err = fn (string $bag, string $field) => $bags[$bag]->first($field);
    $invalid = fn (string $bag, string $field) => $bags[$bag]->has($field) ? 'aria-invalid="true"' : '';
    $describe = fn (string $bag, string $field, ?string $hint = null) => trim(($bags[$bag]->has($field) ? $bag.'-'.$field.'-error ' : '').($hint ?? ''));
    $failed = collect($bags)->filter(fn ($bag) => $bag->any())->keys()->first();
    $verbs = ['profile' => 'save your profile', 'email' => 'change your email', 'password' => 'change your password', 'delete' => 'delete your account'];

    // Old input belongs to the form that was sent; the others fall back to the saved values.
    $marketing = old('marketing_opt_in') !== null ? old('marketing_opt_in') === '1' : (bool) $customer->marketing_opt_in;
@endphp

@section('title', 'Account settings')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <h1 class="sf-page__title display">Account settings</h1>
        <div class="sf-account">
            @include('storefront.partials.account-nav', ['current' => 'settings'])
            <div class="sfc-stack sfc-settings">
                @if (session('status'))<p class="sf-alert sf-alert--ok" role="status">{{ session('status') }}</p>@endif

                {{-- Profile --}}
                <section class="sf-panel sfc-setting" id="profile" aria-labelledby="profile-title">
                    <div class="sfc-setting__intro">
                        <h2 id="profile-title">Profile</h2>
                        <p>Your name and phone fill in the delivery details at checkout.</p>
                    </div>
                    <form class="sfc-form" method="POST" action="{{ route('storefront.settings.profile') }}" novalidate>
                        @csrf
                        @method('PUT')
                        @include('storefront.account.partials.error-summary', ['bag' => $bags['profile'], 'form' => 'profile', 'verb' => $verbs['profile'], 'focus' => $failed === 'profile'])
                        <div class="sf-field">
                            <label class="sf-label" for="profile-name">Full name</label>
                            <input class="sf-input" id="profile-name" name="name" type="text" autocomplete="name" maxlength="120" required value="{{ old('name', $customer->name) }}" {!! $invalid('profile', 'name') !!} @if ($err('profile', 'name')) aria-describedby="profile-name-error" @endif>
                            @if ($err('profile', 'name'))<p class="sf-error" id="profile-name-error">{{ $err('profile', 'name') }}</p>@endif
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="profile-phone">Phone <span class="sfc-optional">(optional)</span></label>
                            <input class="sf-input" id="profile-phone" name="phone" type="tel" autocomplete="tel" maxlength="20" value="{{ old('phone', $customer->phone) }}" {!! $invalid('profile', 'phone') !!} aria-describedby="{{ $describe('profile', 'phone', 'profile-phone-hint') }}">
                            @if ($err('profile', 'phone'))<p class="sf-error" id="profile-phone-error">{{ $err('profile', 'phone') }}</p>@endif
                            <p class="sf-hint" id="profile-phone-hint">For questions about your orders.</p>
                        </div>
                        <div class="sf-field">
                            <input type="hidden" name="marketing_opt_in" value="0">
                            <label class="sfc-switch" for="profile-marketing">
                                <span class="sfc-switch__text"><strong>Store news by email</strong><span class="sfc-fine" id="profile-marketing-hint">New arrivals and offers from {{ $brand }}. Order updates come either way.</span></span>
                                <input type="checkbox" role="switch" id="profile-marketing" name="marketing_opt_in" value="1" @checked($marketing) aria-describedby="profile-marketing-hint">
                            </label>
                        </div>
                        <button class="sf-btn" type="submit">Save profile</button>
                    </form>
                </section>

                {{-- Email --}}
                <section class="sf-panel sfc-setting" id="email" aria-labelledby="email-title">
                    <div class="sfc-setting__intro">
                        <h2 id="email-title">Email</h2>
                        <p>You sign in with <strong class="sfc-wrap-any">{{ $customer->email }}</strong>. Order updates go there too.</p>
                    </div>
                    <form class="sfc-form" method="POST" action="{{ route('storefront.settings.email') }}" novalidate>
                        @csrf
                        @method('PUT')
                        @include('storefront.account.partials.error-summary', ['bag' => $bags['email'], 'form' => 'email', 'verb' => $verbs['email'], 'focus' => $failed === 'email'])
                        <div class="sf-field">
                            <label class="sf-label" for="email-email">New email</label>
                            <input class="sf-input" id="email-email" name="email" type="email" autocomplete="email" maxlength="254" required value="{{ old('email') }}" {!! $invalid('email', 'email') !!} @if ($err('email', 'email')) aria-describedby="email-email-error" @endif>
                            @if ($err('email', 'email'))<p class="sf-error" id="email-email-error">{{ $err('email', 'email') }}</p>@endif
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="email-current_password">Current password</label>
                            <input class="sf-input" id="email-current_password" name="current_password" type="password" autocomplete="current-password" required {!! $invalid('email', 'current_password') !!} aria-describedby="{{ $describe('email', 'current_password', 'email-current_password-hint') }}">
                            @if ($err('email', 'current_password'))<p class="sf-error" id="email-current_password-error">{{ $err('email', 'current_password') }}</p>@endif
                            <p class="sf-hint" id="email-current_password-hint">To check it’s you.</p>
                        </div>
                        <button class="sf-btn sf-btn--ghost" type="submit">Change email</button>
                    </form>
                </section>

                {{-- Password --}}
                <section class="sf-panel sfc-setting" id="password" aria-labelledby="password-title">
                    <div class="sfc-setting__intro">
                        <h2 id="password-title">Password</h2>
                        <p>Changing it signs you out on your other devices. This one stays signed in.</p>
                    </div>
                    <form class="sfc-form" method="POST" action="{{ route('storefront.settings.password') }}" novalidate>
                        @csrf
                        @method('PUT')
                        {{-- Lets password managers store the new password against this account. --}}
                        <input type="email" autocomplete="username" value="{{ $customer->email }}" readonly hidden>
                        @include('storefront.account.partials.error-summary', ['bag' => $bags['password'], 'form' => 'password', 'verb' => $verbs['password'], 'focus' => $failed === 'password'])
                        <div class="sf-field">
                            <label class="sf-label" for="password-current_password">Current password</label>
                            <input class="sf-input" id="password-current_password" name="current_password" type="password" autocomplete="current-password" required {!! $invalid('password', 'current_password') !!} @if ($err('password', 'current_password')) aria-describedby="password-current_password-error" @endif>
                            @if ($err('password', 'current_password'))<p class="sf-error" id="password-current_password-error">{{ $err('password', 'current_password') }}</p>@endif
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="password-password">New password</label>
                            <input class="sf-input" id="password-password" name="password" type="password" autocomplete="new-password" minlength="8" required {!! $invalid('password', 'password') !!} aria-describedby="{{ $describe('password', 'password', 'password-rules') }}">
                            @if ($err('password', 'password'))<p class="sf-error" id="password-password-error">{{ $err('password', 'password') }}</p>@endif
                            <ul class="sfc-rules" id="password-rules">
                                <li>At least 8 characters</li>
                                <li>Not your email address</li>
                                <li>Different from your current password</li>
                            </ul>
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="password-password_confirmation">Type the new password again</label>
                            <input class="sf-input" id="password-password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required {!! $invalid('password', 'password_confirmation') !!} @if ($err('password', 'password_confirmation')) aria-describedby="password-password_confirmation-error" @endif>
                            @if ($err('password', 'password_confirmation'))<p class="sf-error" id="password-password_confirmation-error">{{ $err('password', 'password_confirmation') }}</p>@endif
                        </div>
                        <button class="sf-btn sf-btn--ghost" type="submit">Change password</button>
                    </form>
                </section>

                {{-- Delete account --}}
                <section class="sf-panel sfc-setting sfc-danger" id="delete" aria-labelledby="delete-title">
                    <div class="sfc-setting__intro">
                        <h2 id="delete-title">Delete account</h2>
                        <p>What happens when you delete it:</p>
                        <ul class="sfc-consequences">
                            <li>Your name, email, phone and saved addresses are removed.</li>
                            @if ($hasOrders)
                                <li>Your orders stay with {{ $brand }} for its records.</li>
                            @else
                                <li>You have no orders here, so nothing else is kept.</li>
                            @endif
                            <li>You are signed out, and you can’t undo it.</li>
                        </ul>
                    </div>
                    <form class="sfc-form" method="POST" action="{{ route('storefront.account.destroy') }}" novalidate>
                        @csrf
                        @method('DELETE')
                        @include('storefront.account.partials.error-summary', ['bag' => $bags['delete'], 'form' => 'delete', 'verb' => $verbs['delete'], 'focus' => $failed === 'delete'])
                        <div class="sf-field">
                            <label class="sf-label" for="delete-current_password">Current password</label>
                            <input class="sf-input" id="delete-current_password" name="current_password" type="password" autocomplete="current-password" required {!! $invalid('delete', 'current_password') !!} @if ($err('delete', 'current_password')) aria-describedby="delete-current_password-error" @endif>
                            @if ($err('delete', 'current_password'))<p class="sf-error" id="delete-current_password-error">{{ $err('delete', 'current_password') }}</p>@endif
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="delete-confirm">Type DELETE to confirm</label>
                            <input class="sf-input sfc-confirm-word" id="delete-confirm" name="confirm" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" required {!! $invalid('delete', 'confirm') !!} @if ($err('delete', 'confirm')) aria-describedby="delete-confirm-error" @endif>
                            @if ($err('delete', 'confirm'))<p class="sf-error" id="delete-confirm-error">{{ $err('delete', 'confirm') }}</p>@endif
                        </div>
                        <button class="sf-btn sfc-btn-bad" type="submit">Delete my account</button>
                    </form>
                </section>
            </div>
        </div>
    </div>
</div>
@endsection

@if ($failed)
    @push('scripts')
        <script>document.getElementById('{{ $failed }}-error-summary')?.focus();</script>
    @endpush
@endif
