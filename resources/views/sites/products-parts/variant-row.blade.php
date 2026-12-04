{{--
    One row of the variant table. $i (index or '#' in the template), $row (null for the template:
    id, key, values, title, swatch, sku, price, stock, stock_was, active, media_id), $images (gallery),
    $priceHint, $errors.
--}}
@php
    $row ??= null;
    $title = $row['title'] ?? '';
    $aria = fn (string $what) => $row ? $what.' for '.$title : null;
    $err = fn (string $field) => is_int($i) ? $errors->first('variants.'.$i.'.'.$field) : null;
@endphp
<tr data-values="{{ $row ? json_encode((object) $row['values'], JSON_UNESCAPED_UNICODE) : '{}' }}" @if($row && ! $row['active']) class="is-off" @endif>
    <td class="c-var">
        <div>@if ($row === null || $row['swatch'] !== '')<span class="cat-dot" @if($row) style="--c:{{ $row['swatch'] }}" @endif aria-hidden="true"></span>@endif<strong data-f="title">{{ $title }}</strong></div>
        <input type="hidden" data-f="key" data-name="variants[#][key]" name="variants[{{ $i }}][key]" value="{{ $row['key'] ?? '' }}">
        <input type="hidden" data-f="id" data-name="variants[#][id]" name="variants[{{ $i }}][id]" value="{{ $row['id'] ?? '' }}">
        <input type="hidden" data-f="stock_was" data-name="variants[#][stock_was]" name="variants[{{ $i }}][stock_was]" value="{{ $row['stock_was'] ?? '' }}">
    </td>
    <td data-label="SKU">
        @if ($err('sku'))<span class="error">{{ $err('sku') }}</span>@endif
        <input class="input cat-input--sm" type="text" data-f="sku" data-name="variants[#][sku]" data-aria="SKU for #" name="variants[{{ $i }}][sku]" value="{{ $row['sku'] ?? '' }}" maxlength="64" autocomplete="off" spellcheck="false" @if($aria('SKU')) aria-label="{{ $aria('SKU') }}" @endif @if($err('sku')) aria-invalid="true" @endif>
    </td>
    <td data-label="Price">
        @if ($err('price'))<span class="error">{{ $err('price') }}</span>@endif
        <div class="input-affix"><span class="affix" aria-hidden="true">₹</span><input class="input" type="text" inputmode="decimal" data-f="price" data-name="variants[#][price]" data-aria="Price for #" name="variants[{{ $i }}][price]" value="{{ $row['price'] ?? '' }}" placeholder="{{ $priceHint }}" autocomplete="off" @if($aria('Price')) aria-label="{{ $aria('Price') }}" @endif @if($err('price')) aria-invalid="true" @endif></div>
    </td>
    <td data-label="Stock">
        @if ($err('stock'))<span class="error">{{ $err('stock') }}</span>@endif
        <input class="input cat-input--sm" type="number" min="0" max="1000000" step="1" inputmode="numeric" data-f="stock" data-name="variants[#][stock]" data-aria="Stock for #" name="variants[{{ $i }}][stock]" value="{{ $row['stock'] ?? '0' }}" @if($aria('Stock')) aria-label="{{ $aria('Stock') }}" @endif @if($err('stock')) aria-invalid="true" @endif>
    </td>
    <td data-label="Picture">
        <select class="select cat-input--sm" data-f="media_id" data-name="variants[#][media_id]" data-aria="Picture for #" name="variants[{{ $i }}][media_id]" @if($aria('Picture')) aria-label="{{ $aria('Picture') }}" @endif>
            <option value="">Main picture</option>
            @foreach ($images as $n => $image)
                @continue($n === 0)
                <option value="{{ $image['media_id'] }}" @selected($row && (string) $row['media_id'] === (string) $image['media_id'])>Picture {{ $n + 1 }}</option>
            @endforeach
        </select>
    </td>
    <td class="c-on" data-label="On sale"><label class="switch"><input type="checkbox" data-f="active" data-name="variants[#][active]" data-aria="# is on sale" name="variants[{{ $i }}][active]" value="1" @checked($row === null || $row['active']) @if($row) aria-label="{{ $title }} is on sale" @endif><span></span></label><span class="cat-on-label" aria-hidden="true">On sale</span></td>
</tr>
