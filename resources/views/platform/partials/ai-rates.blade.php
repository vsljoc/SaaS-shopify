{{-- Three prices. Needs $of: the model they belong to now, or null. --}}
<p class="hint">Credits for one million tokens. An answer also counts what the model thinks before it writes.</p>
<div class="ai-form-grid">
@foreach (['input_rate' => 'What it reads', 'cached_rate' => 'What it reads again', 'output_rate' => 'What it writes'] as $field => $label)
<label>{{ $label }}<input class="input" type="number" name="{{ $field }}" min="0" max="9999999" step="0.000001" inputmode="decimal" value="{{ $of ? $credit($of->$field) : '' }}" required data-miss="Write a price, or 0 for free" data-warn-under="0.000001" data-warn="0 means this part is free for customers"></label>
@endforeach
</div>
