{{-- One "Product details" row. $i (index or '#'), $label, $value, $new (trailing blank row), $errors. --}}
@php
    $n = is_int($i) ? $i + 1 : '#';
    $error = is_int($i) ? ($errors->first('details.'.$i.'.label') ?: $errors->first('details.'.$i.'.value')) : null;
@endphp
<li class="cat-row{{ $new ? ' cat-row--new' : '' }}">
    <input class="input cat-input--sm" type="text" data-name="details[#][label]" data-aria="Label, row #" name="details[{{ $i }}][label]" value="{{ $label }}" maxlength="60" autocomplete="off" aria-label="Label, row {{ $n }}" @if($new) placeholder="Label, like Fabric" @endif @if($error) aria-invalid="true" @endif>
    <input class="input cat-input--sm" type="text" data-name="details[#][value]" data-aria="Value, row #" name="details[{{ $i }}][value]" value="{{ $value }}" maxlength="300" autocomplete="off" aria-label="Value, row {{ $n }}" @if($new) placeholder="Value, like Cotton canvas" @endif @if($error) aria-invalid="true" @endif>
    <button class="cat-ib cat-ib--bad cat-row__remove" type="button" aria-label="Remove this row" title="Remove"><x-icon name="close" /></button>
    @if ($error)<p class="error cat-row__error">{{ $error }}</p>@endif
</li>
