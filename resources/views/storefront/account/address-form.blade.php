{{--
    Add or edit a saved address (design/notes/ACCOUNT.md §2, §3). Designs:
    design/pages/store-account-address-form.html, store-account-address-form--errors.html.
    Needs $customer, $address (null = new, else the CustomerAddress), $states (list of names) and
    $isFirst (the first address becomes the default). Fields: label (home | work | other) with
    label_other, name, phone, line_1, line_2, city, state, postal_code, is_default.
--}}
@extends('layouts.storefront')
@use('Illuminate\Support\Str')

@php
    $editing = $address !== null;
    $isFirst = (bool) ($isFirst ?? false);
    $isDefault = $editing && (bool) $address->is_default;

    // The stored label is "home", "work" or the shopper's own name for it ("other" before a name).
    $stored = $editing ? (string) $address->label : '';
    $storedKind = in_array($stored, ['home', 'work'], true) ? $stored : (in_array($stored, ['', 'default'], true) ? 'home' : 'other');
    $storedOther = $storedKind === 'other' && $stored !== 'other' ? $stored : '';
    $label = (string) old('label', $storedKind);
    $labelOther = (string) old('label_other', $storedOther);
    // The hidden 0 means an unticked box comes back as '0' after a validation error.
    $makeDefault = old('is_default') !== null ? old('is_default') === '1' : false;

    $err = fn (string $field) => $errors->first($field);
    $describe = fn (string $field, ?string $hint = null) => trim(($err($field) ? $field.'-error ' : '').($hint ?? ''));
    $anchors = ['label' => 'label-home'];
    $value = fn (string $field) => (string) old($field, $editing ? ($address->{$field} ?? '') : '');
    // The parcel is most often for the shopper: their own name and phone fill an empty recipient.
    $recipient = fn (string $field) => (string) old($field, filled($editing ? ($address->{$field} ?? null) : null) ? $address->{$field} : ($customer->{$field} ?? ''));

    // A saved state that is no longer in the list stays selectable.
    $stateList = array_values(array_map('strval', (array) ($states ?? [])));
    $currentState = $value('state');

    $title = $editing ? 'Edit address' : 'Add an address';
    $action = $editing ? route('storefront.addresses.update', $address->id) : route('storefront.addresses.store');
@endphp

@section('title', $title)

@section('content')
<div class="sf-page">
    <div class="wrap">
        <h1 class="sf-page__title display">{{ $title }}</h1>
        <div class="sf-account">
            @include('storefront.partials.account-nav', ['current' => 'addresses'])
            <div class="sfc-stack sfc-narrow">
                <form class="sf-panel sfc-form sfc-acct-form" method="POST" action="{{ $action }}" novalidate>
                    @csrf
                    @if ($editing) @method('PUT') @endif

                    @if ($errors->any())
                        <div class="sf-alert sf-alert--bad sfc-errors" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-title">
                            <h2 id="error-title">Check {{ count($errors->keys()) }} {{ Str::plural('field', count($errors->keys())) }} to save this address</h2>
                            <ul>
                                @foreach ($errors->keys() as $field)
                                    <li><a href="#{{ $anchors[$field] ?? $field }}">{{ $errors->first($field) }}</a></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <fieldset class="sfc-choice-set" @if ($err('label')) aria-describedby="label-error" @endif>
                        <legend>Label</legend>
                        <div class="sfc-choices">
                            @foreach (['home' => 'Home', 'work' => 'Work', 'other' => 'Other'] as $key => $text)
                                <label><input type="radio" id="label-{{ $key }}" name="label" value="{{ $key }}" @checked($label === $key) @if ($loop->first) required @endif> <span>{{ $text }}</span></label>
                            @endforeach
                        </div>
                        @if ($err('label'))<p class="sf-error" id="label-error">{{ $err('label') }}</p>@endif
                    </fieldset>

                    <div class="sf-field sfc-label-other">
                        <label class="sf-label" for="label_other">Name for this address</label>
                        <input class="sf-input" id="label_other" name="label_other" type="text" maxlength="40" autocomplete="off" value="{{ $labelOther }}" @if ($err('label_other')) aria-invalid="true" @endif aria-describedby="{{ $describe('label_other', 'label_other-hint') }}">
                        @if ($err('label_other'))<p class="sf-error" id="label_other-error">{{ $err('label_other') }}</p>@endif
                        <p class="sf-hint" id="label_other-hint">For example, Mom’s place. Up to 40 characters.</p>
                    </div>

                    <div class="sf-fields">
                        <div>
                            <label class="sf-label" for="name">Full name</label>
                            <input class="sf-input" id="name" name="name" type="text" autocomplete="name" maxlength="120" required value="{{ $recipient('name') }}" @if ($err('name')) aria-invalid="true" @endif aria-describedby="{{ $describe('name', 'name-hint') }}">
                            @if ($err('name'))<p class="sf-error" id="name-error">{{ $err('name') }}</p>@endif
                            <p class="sf-hint" id="name-hint">Who receives the parcel.</p>
                        </div>
                        <div>
                            <label class="sf-label" for="phone">Phone</label>
                            <input class="sf-input" id="phone" name="phone" type="tel" autocomplete="tel" maxlength="20" required value="{{ $recipient('phone') }}" @if ($err('phone')) aria-invalid="true" @endif aria-describedby="{{ $describe('phone', 'phone-hint') }}">
                            @if ($err('phone'))<p class="sf-error" id="phone-error">{{ $err('phone') }}</p>@endif
                            <p class="sf-hint" id="phone-hint">For the courier, on the day of delivery.</p>
                        </div>
                    </div>

                    <div class="sf-field">
                        <label class="sf-label" for="line_1">Address</label>
                        <input class="sf-input" id="line_1" name="line_1" type="text" autocomplete="address-line1" maxlength="255" required value="{{ $value('line_1') }}" @if ($err('line_1')) aria-invalid="true" @endif aria-describedby="{{ $describe('line_1', 'line_1-hint') }}">
                        @if ($err('line_1'))<p class="sf-error" id="line_1-error">{{ $err('line_1') }}</p>@endif
                        <p class="sf-hint" id="line_1-hint">House or flat number, building and street.</p>
                    </div>
                    <div class="sf-field">
                        <label class="sf-label" for="line_2">Area or landmark <span class="sfc-optional">(optional)</span></label>
                        <input class="sf-input" id="line_2" name="line_2" type="text" autocomplete="address-line2" maxlength="255" value="{{ $value('line_2') }}" @if ($err('line_2')) aria-invalid="true" aria-describedby="line_2-error" @endif>
                        @if ($err('line_2'))<p class="sf-error" id="line_2-error">{{ $err('line_2') }}</p>@endif
                    </div>

                    <div class="sf-fields">
                        <div>
                            <label class="sf-label" for="city">City</label>
                            <input class="sf-input" id="city" name="city" type="text" autocomplete="address-level2" maxlength="100" required value="{{ $value('city') }}" @if ($err('city')) aria-invalid="true" aria-describedby="city-error" @endif>
                            @if ($err('city'))<p class="sf-error" id="city-error">{{ $err('city') }}</p>@endif
                        </div>
                        <div>
                            <label class="sf-label" for="state">State</label>
                            <select class="sf-select sfc-select" id="state" name="state" autocomplete="address-level1" required @if ($err('state')) aria-invalid="true" aria-describedby="state-error" @endif>
                                <option value="">Choose a state</option>
                                @if ($currentState !== '' && ! in_array($currentState, $stateList, true))
                                    <option value="{{ $currentState }}" selected>{{ $currentState }}</option>
                                @endif
                                @foreach ($stateList as $name)
                                    <option value="{{ $name }}" @selected($currentState === $name)>{{ $name }}</option>
                                @endforeach
                            </select>
                            @if ($err('state'))<p class="sf-error" id="state-error">{{ $err('state') }}</p>@endif
                        </div>
                    </div>

                    <div class="sf-field">
                        <label class="sf-label" for="postal_code">PIN code</label>
                        <input class="sf-input sfc-postal" id="postal_code" name="postal_code" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="7" pattern="[0-9 ]{6,7}" required value="{{ $value('postal_code') }}" @if ($err('postal_code')) aria-invalid="true" @endif aria-describedby="{{ $describe('postal_code', 'postal_code-hint') }}">
                        @if ($err('postal_code'))<p class="sf-error" id="postal_code-error">{{ $err('postal_code') }}</p>@endif
                        <p class="sf-hint" id="postal_code-hint">6 digits.</p>
                    </div>

                    @if ($isFirst || $isDefault)
                        <input type="hidden" name="is_default" value="1">
                        <p class="sfc-default-note">{{ $isFirst ? 'Your first address becomes your default. It is filled in for you at checkout.' : 'This is your default address. To change that, make another address the default.' }}</p>
                    @else
                        <div class="sf-field">
                            <input type="hidden" name="is_default" value="0">
                            <label class="sf-check" for="is_default"><input type="checkbox" id="is_default" name="is_default" value="1" @checked($makeDefault) aria-describedby="is_default-hint"> <span>Make this my default address</span></label>
                            <p class="sf-hint sfc-check-hint" id="is_default-hint">The default is filled in for you at checkout.</p>
                        </div>
                    @endif

                    <div class="sfc-form-actions">
                        <button class="sf-btn" type="submit">Save address</button>
                        <a class="sf-link" href="{{ route('storefront.addresses') }}">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@if ($errors->any())
    @push('scripts')
        <script>document.getElementById('error-summary')?.focus();</script>
    @endpush
@endif
