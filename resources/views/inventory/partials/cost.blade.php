{{-- The cost price of one product, right where it is missing. Needs $id, $name and $currency. --}}
<form class="inv-count inv-count--cost" method="POST" action="{{ route('inventory.items.cost', $id) }}">@csrf
    <button class="btn btn--secondary btn--sm">Save</button>
    <input class="input" name="cost" type="number" min="0" max="100000000" step="0.01" inputmode="decimal" placeholder="Its cost" aria-label="What one {{ $name }} costs you, in {{ $currency }}" required data-miss="Write what one piece costs you">
</form>
