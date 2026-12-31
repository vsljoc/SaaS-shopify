{{-- The keys of a marketplace. Needs $market and $saved (what may be shown again: never a secret). --}}
@foreach ($market['fields'] as $name => $field)
    <div class="field">
        <label class="label" for="key-{{ $name }}">{{ $field['label'] }} @if ($field['optional'] ?? false)<span class="opt">(optional)</span>@endif</label>
        @if ($field['type'] === 'select')
            <select class="select" id="key-{{ $name }}" name="{{ $name }}">@foreach (\App\Platform\MarketplaceCatalog::options($field['options']) as $value => $label)<option value="{{ $value }}" @selected(old($name, $saved[$name] ?? '') === $value)>{{ $label }}</option>@endforeach</select>
        @else
            <input class="input" id="key-{{ $name }}" name="{{ $name }}" type="{{ $field['type'] }}" @if ($field['type'] !== 'password') value="{{ old($name, $saved[$name] ?? '') }}" @endif maxlength="2000" autocomplete="{{ $field['type'] === 'password' ? 'new-password' : 'off' }}" spellcheck="false" @required(! ($field['optional'] ?? false)) data-miss="Copy it from your seller account" @error($name) aria-invalid="true" @enderror>
        @endif
        @isset($field['hint'])<p class="hint">{{ $field['hint'] }}</p>@endisset
    </div>
@endforeach
