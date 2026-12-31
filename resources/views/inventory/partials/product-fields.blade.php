{{-- Name, SKU and rules of a product. Needs $item (or null) and $prefix for ids; $places when a new one can be at several. A bundle has no stock, cost or delivery time of its own. --}}
@php($value = fn (string $key, $saved) => old($key, $saved))
@php($bundle = (bool) $item?->is_bundle)
<div data-step="Product">
<div class="field"><label class="label" for="{{ $prefix }}-name">Name</label><input class="input" id="{{ $prefix }}-name" name="name" value="{{ $value('name', $item?->name) }}" maxlength="255" required data-miss="What is the product called?"></div>
<div class="field"><label class="label" for="{{ $prefix }}-sku">SKU</label><input class="input" id="{{ $prefix }}-sku" name="sku" value="{{ $value('sku', $item?->sku) }}" maxlength="100" required data-miss="Every product needs its own SKU" spellcheck="false" aria-describedby="{{ $prefix }}-sku-hint"><p class="hint" id="{{ $prefix }}-sku-hint">Use the same SKU everywhere and new listings link themselves.</p></div>
</div>
<div data-step="{{ $item ? 'Stock rules' : 'How many you have' }}">
@unless ($item)<div class="field"><label class="label" for="{{ $prefix }}-on-hand">Pieces you have</label><input class="input" id="{{ $prefix }}-on-hand" name="on_hand" type="number" min="0" max="{{ \App\Http\Controllers\InventoryController::MAX }}" inputmode="numeric" value="{{ old('on_hand', 0) }}" required data-miss="Write 0 if you have none yet" data-warn-under="1" data-warn="With 0 pieces it shows as sold out until you add stock."></div>
@if (($places ?? collect())->count() > 1)<div class="field"><label class="label" for="{{ $prefix }}-place">Where are they?</label><select class="select" id="{{ $prefix }}-place" name="place">@foreach ($places as $place)<option value="{{ $place->id }}" @selected((int) old('place', $places->first()->id) === $place->id)>{{ $place->name }}</option>@endforeach</select></div>@endif
@endunless
<div class="field-row">
    @unless ($bundle)<div class="field"><label class="label" for="{{ $prefix }}-buffer">Pieces kept back</label><input class="input" id="{{ $prefix }}-buffer" name="buffer" type="number" min="0" inputmode="numeric" value="{{ $value('buffer', $item?->buffer ?? 0) }}" @if ($item) data-warn-over="{{ max(0, $item->on_hand - 1) }}" data-warn="You have {{ $item->on_hand }}, so nothing would be offered anywhere." @endif><p class="hint">Never offered anywhere. Protects against selling the last one twice.</p></div>@endunless
    <div class="field"><label class="label" for="{{ $prefix }}-low">Running low at</label><input class="input" id="{{ $prefix }}-low" name="low_at" type="number" min="0" inputmode="numeric" value="{{ $value('low_at', $item?->low_at ?? 5) }}"><p class="hint">You get a warning from this number down.</p></div>
</div>
@unless ($bundle)@tool('inventory.analytics')<div class="field"><label class="label" for="{{ $prefix }}-lead">Days until new stock arrives <span class="opt">(optional)</span></label><input class="input" id="{{ $prefix }}-lead" name="lead_days" type="number" min="1" max="{{ \App\Services\Inventory\ReorderReport::MAX_DAYS }}" inputmode="numeric" value="{{ $value('lead_days', $item?->lead_days) }}"><p class="hint">Only if it differs from your other products. It decides when we tell you to order.</p></div>@endtool @endunless
</div>
<div data-step="Money (optional)">
<div class="field-row">
    @unless ($bundle)<div class="field"><label class="label" for="{{ $prefix }}-cost">What it costs you <span class="opt">(optional)</span></label><input class="input" id="{{ $prefix }}-cost" name="cost" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $value('cost', $item?->cost_minor !== null ? $item->cost_minor / 100 : '') }}"><p class="hint">Saved with every sale, so you see your profit.</p></div>@endunless
    <div class="field"><label class="label" for="{{ $prefix }}-price">Usual price <span class="opt">(optional)</span></label><input class="input" id="{{ $prefix }}-price" name="price" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $value('price', $item?->price_minor !== null ? $item->price_minor / 100 : '') }}"><p class="hint">For your own use. It changes no price in your stores.</p></div>
</div>
</div>
