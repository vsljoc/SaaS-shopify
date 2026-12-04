{{-- One value of a product option. $o, $v (indexes), $label, $swatch, $new (trailing blank row). --}}
@php $ok = preg_match('/\A#[0-9a-fA-F]{6}\z/', (string) $swatch) === 1; @endphp
<li class="cat-value{{ $new ? ' cat-value--new' : '' }}">
    <span class="cat-dot{{ $ok ? '' : ' cat-dot--none' }}" @if($ok) style="--c:{{ strtolower($swatch) }}" @endif aria-hidden="true"></span>
    <input class="input cat-input--sm" type="text" data-value-label data-name="options[{o}][values][{v}][label]" name="options[{{ $o }}][values][{{ $v }}][label]" value="{{ $label }}" maxlength="40" autocomplete="off" aria-label="Value" @if($new) placeholder="Add a value" @endif>
    <span class="cat-value__hex"><input class="input cat-input--sm" type="text" data-value-hex data-name="options[{o}][values][{v}][swatch]" name="options[{{ $o }}][values][{{ $v }}][swatch]" value="{{ $swatch }}" maxlength="7" placeholder="#rrggbb" spellcheck="false" autocomplete="off" aria-label="Swatch colour, like #2e3a5c"><input type="color" data-value-color value="{{ $ok ? strtolower($swatch) : '#000000' }}" tabindex="-1" aria-hidden="true" hidden></span>
    <button class="cat-ib cat-ib--bad cat-value__remove" type="button" data-value-remove aria-label="Remove this value" title="Remove"><x-icon name="close" /></button>
</li>
