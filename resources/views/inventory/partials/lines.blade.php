{{--
  Rows of "product, how many" (App\Http\Controllers\Concerns\InventoryForms).
  Needs $rows (sku, pieces, cost), $skus (what the field offers) and $most (pieces); $prices asks what one costs. The page loads admin-ops.js.
--}}
@php
    $lines = array_values(old('lines', $rows) ?: [['sku' => '', 'pieces' => null, 'cost' => null]]);
    $prices ??= false;
@endphp
<datalist id="inv-skus">@foreach ($skus as $s)<option value="{{ $s->sku }}" @if ($s->cost_minor !== null) data-cost="{{ $s->cost_minor / 100 }}" @endif>{{ $s->name }}</option>@endforeach</datalist>
@if ($errors->has('lines'))<p class="error" id="ln-err">{{ $errors->first('lines') }}</p>@endif
<div @class(['rep', 'rep--lines', 'rep--priced' => $prices]) data-rep="lines" data-rep-prefix="ln" data-rep-noun="product" role="group" aria-label="Products">
    <div class="rep__head" aria-hidden="true"><span>Product (SKU)</span><span>Pieces</span>@if ($prices)<span>Price of one</span>@endif<span></span></div>
    @foreach ($lines as $i => $line)
        <div class="rep__row" data-rep-row>
            <div class="rep__cell">
                <label class="sr-only" for="ln-{{ $i }}-sku">Product <span data-rep-n>{{ $loop->iteration }}</span>: SKU</label>
                <input class="input" id="ln-{{ $i }}-sku" name="lines[{{ $i }}][sku]" value="{{ $line['sku'] ?? '' }}" list="inv-skus" maxlength="100" autocomplete="off" spellcheck="false" placeholder="Name or SKU" data-row-full data-no-twice data-miss="Which product?" data-listed="{{ $skus->count() < 1000 ? 'None of your products has this SKU. Choose one from the list' : '' }}" data-need-any="Choose at least one product" @if ($errors->has("lines.$i.sku")) aria-invalid="true" aria-describedby="ln-{{ $i }}-sku-err" @endif>
                @if ($errors->has("lines.$i.sku"))<p class="error" id="ln-{{ $i }}-sku-err">{{ $errors->first("lines.$i.sku") }}</p>@endif
            </div>
            <div class="rep__cell">
                <label class="sr-only" for="ln-{{ $i }}-pieces">Product <span data-rep-n>{{ $loop->iteration }}</span>: pieces</label>
                <input class="input" id="ln-{{ $i }}-pieces" name="lines[{{ $i }}][pieces]" value="{{ $line['pieces'] ?? '' }}" type="number" min="1" max="{{ $most }}" inputmode="numeric" placeholder="Pieces" data-row-full data-miss="How many?" @if ($errors->has("lines.$i.pieces")) aria-invalid="true" aria-describedby="ln-{{ $i }}-pieces-err" @endif>
                @if ($errors->has("lines.$i.pieces"))<p class="error" id="ln-{{ $i }}-pieces-err">{{ $errors->first("lines.$i.pieces") }}</p>@endif
            </div>
            @if ($prices)
            <div class="rep__cell">
                <label class="sr-only" for="ln-{{ $i }}-cost">Product <span data-rep-n>{{ $loop->iteration }}</span>: price of one</label>
                <input class="input" id="ln-{{ $i }}-cost" name="lines[{{ $i }}][cost]" value="{{ $line['cost'] ?? '' }}" type="number" min="0" max="100000000" step="0.01" inputmode="decimal" placeholder="Price" @if ($errors->has("lines.$i.cost")) aria-invalid="true" aria-describedby="ln-{{ $i }}-cost-err" @endif>
                @if ($errors->has("lines.$i.cost"))<p class="error" id="ln-{{ $i }}-cost-err">{{ $errors->first("lines.$i.cost") }}</p>@endif
            </div>
            @endif
            <button class="rep__del" type="button" data-rep-del hidden aria-label="Remove product {{ $loop->iteration }}"><x-icon name="trash" /></button>
        </div>
    @endforeach
    <button class="btn btn--secondary btn--sm rep__add" type="button" data-rep-add hidden><x-icon name="plus" />Add a product</button>
</div>
