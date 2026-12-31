{{-- Stock history. Needs $movements; $withItem shows the product. --}}
<table class="table table--stack inv-table">
    <caption class="sr-only">Stock changes, newest first</caption>
    <thead><tr><th scope="col">When</th>@if ($withItem ?? false)<th scope="col">Product</th>@endif<th scope="col">What</th><th scope="col">Where</th><th scope="col" class="r">Pieces</th><th scope="col" class="r">Stock after</th></tr></thead>
    <tbody>
    @foreach ($movements as $m)
        <tr>
            <td><time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</time></td>
            @if ($withItem ?? false)<td><a class="row-link" href="{{ route('inventory.items.show', $m->item_id) }}">{{ $m->item->name }}</a><div class="hint">{{ $m->item->sku }}</div></td>@endif
            <td>{{ $m->label() }}@if ($m->user)<span class="hint"> by {{ $m->user->name }}</span>@endif @if ($m->note)<div class="hint cal-wrap">{{ $m->note }}</div>@endif</td>
            <td data-label="Where">@if ($m->toPlace){{ $m->place?->name }} → {{ $m->toPlace->name }}@else{{ $m->channel?->name ?? $m->place?->name ?? 'Here' }}@if ($m->channel && $m->place)<div class="hint">From {{ $m->place->name }}</div>@endif @endif @if ($m->order)<div class="hint">Order {{ $m->order->number }}</div>@endif @if ($m->purchase)<div class="hint"><a href="{{ route('inventory.purchases.show', $m->purchase_id) }}">{{ $m->purchase->number() }}</a></div>@endif</td>
            <td class="r" data-label="Pieces"><span @class(['num', 'inv-plus' => $m->quantity > 0, 'inv-minus' => $m->quantity < 0])>{{ $m->quantity > 0 ? '+' : ($m->quantity < 0 ? '−' : '') }}{{ number_format(abs($m->quantity)) }}</span>@if ($m->moved)<div class="hint">{{ number_format($m->moved) }} moved</div>@endif</td>
            <td class="r" data-label="Stock after">{{ number_format($m->balance) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@include('inventory.partials.pages', ['rows' => $movements])
