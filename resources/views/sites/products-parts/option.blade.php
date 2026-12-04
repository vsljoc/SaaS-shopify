{{-- One product option with its values and a trailing blank value. $o, $option (name, swatches, values), $new (the "add an option" block). --}}
<fieldset class="cat-option{{ $option['swatches'] ? ' has-swatches' : '' }}{{ $new ? ' cat-option--new' : '' }}">
    <legend class="sr-only">{{ $new ? 'New option' : 'Option '.($o + 1) }}</legend>
    <div class="cat-option__head">
        <div class="field">
            <label class="label" for="option-{{ $o }}-name">{{ $new ? 'Add an option' : 'Option name' }}</label>
            @if (! empty($error))<p class="error" id="option-{{ $o }}-error">{{ $error }}</p>@endif
            <input class="input" type="text" id="option-{{ $o }}-name" data-option-name data-name="options[{o}][name]" name="options[{{ $o }}][name]" value="{{ $option['name'] }}" maxlength="40" list="option-names" autocomplete="off" @if($new) placeholder="Like Colour, Size or Fabric" @endif @if(! empty($error)) aria-invalid="true" aria-describedby="option-{{ $o }}-error" @endif>
        </div>
        <div class="cat-option__tools">
            <label class="check"><input type="checkbox" data-swatch-toggle data-name="options[{o}][swatches]" name="options[{{ $o }}][swatches]" value="1" @checked($option['swatches'])>Colour swatches</label>
            <button class="btn btn--ghost btn--sm" type="button" data-option-remove>Remove option</button>
        </div>
    </div>
    <ul class="cat-values" data-values aria-label="Values">
        @foreach ($option['values'] as $v => $value)
            @include('sites.products-parts.value-row', ['v' => $v, 'label' => $value['label'], 'swatch' => $value['swatch'] ?? '', 'new' => false])
        @endforeach
        @if (count($option['values']) < \App\Models\Tenant\SiteProductOption::MAX_VALUES)
            @include('sites.products-parts.value-row', ['v' => count($option['values']), 'label' => '', 'swatch' => '', 'new' => true])
        @endif
    </ul>
</fieldset>
