{{--
    One required text field with its label, optional hint and its validation error.
    @include('auth.partials.field', ['id' => 'city', 'label' => 'City', 'autocomplete' => 'address-level2', 'maxlength' => 255, 'hint' => null])
--}}
@php
    $error = $errors->first($id);
    $describedBy = trim((! empty($hint) ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div class="field">
    <label class="label" for="{{ $id }}">{{ $label }}</label>
    <input class="input" id="{{ $id }}" name="{{ $id }}" type="{{ $type ?? 'text' }}" value="{{ old($id) }}"
        @if (! empty($autocomplete)) autocomplete="{{ $autocomplete }}" @endif
        @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif
        required @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @if ($error) aria-invalid="true" @endif>
    @if (! empty($hint))<p class="hint" id="{{ $id }}-hint">{{ $hint }}</p>@endif
    @if ($error)<p class="error" id="{{ $id }}-error">{{ $error }}</p>@endif
</div>
