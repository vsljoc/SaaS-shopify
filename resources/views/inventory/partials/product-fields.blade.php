{{-- Name, SKU and rules of a product. Needs $item (or null) and $prefix for ids. --}}
@php($value = fn (string $key, $saved) => old($key, $saved))
<div class="field"><label class="label" for="{{ $prefix }}-name">Name</label><input class="input" id="{{ $prefix }}-name" name="name" value="{{ $value('name', $item?->name) }}" maxlength="255" required></div>
<div class="field"><label class="label" for="{{ $prefix }}-sku">SKU</label><input class="input" id="{{ $prefix }}-sku" name="sku" value="{{ $value('sku', $item?->sku) }}" maxlength="100" required spellcheck="false" aria-describedby="{{ $prefix }}-sku-hint"><p class="hint" id="{{ $prefix }}-sku-hint">Use the same SKU everywhere and new listings link themselves.</p></div>
<div class="field-row">
    <div class="field"><label class="label" for="{{ $prefix }}-buffer">Pieces kept back</label><input class="input" id="{{ $prefix }}-buffer" name="buffer" type="number" min="0" inputmode="numeric" value="{{ $value('buffer', $item?->buffer ?? 0) }}"><p class="hint">Never offered anywhere. Protects against selling the last one twice.</p></div>
    <div class="field"><label class="label" for="{{ $prefix }}-low">Running low at</label><input class="input" id="{{ $prefix }}-low" name="low_at" type="number" min="0" inputmode="numeric" value="{{ $value('low_at', $item?->low_at ?? 5) }}"></div>
</div>
<div class="field-row">
    <div class="field"><label class="label" for="{{ $prefix }}-cost">What it costs you <span class="opt">(optional)</span></label><input class="input" id="{{ $prefix }}-cost" name="cost" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $value('cost', $item?->cost_minor !== null ? $item->cost_minor / 100 : '') }}"><p class="hint">Saved with every sale, so profit can be shown later.</p></div>
    <div class="field"><label class="label" for="{{ $prefix }}-price">Usual price <span class="opt">(optional)</span></label><input class="input" id="{{ $prefix }}-price" name="price" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $value('price', $item?->price_minor !== null ? $item->price_minor / 100 : '') }}"><p class="hint">For your own use. It changes no price in your stores.</p></div>
</div>
