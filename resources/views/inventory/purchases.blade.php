@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Purchase orders')
@use('App\Support\Money')
@use('Illuminate\Support\Str')
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>What you order from your suppliers. It joins your stock when you book it in.</p></div>@if ($products)<a class="btn" href="{{ route('inventory.purchases.create', ['workspace' => $workspace->id]) }}" data-job-link>New purchase order</a>@endif</div>
@include('inventory.partials.nav', ['tab' => 'purchases'])

<x-pages :of="['orders' => 'Purchase orders', 'suppliers' => 'Suppliers']" />
<div data-page="orders" class="inv-orders">
@if (! $products)
    <div class="empty">
        <h2>No products to order yet</h2>
        <p>Connect a store and its products come in by themselves, or add them by hand.</p>
        <a class="btn" href="{{ route('inventory.stock', ['workspace' => $workspace->id]) }}">Go to your stock</a>
    </div>
@elseif ($counts['open'] + $counts['done'] === 0)
    <div class="empty">
        <h2>No purchase orders yet</h2>
        <p>Write down what you order and when it should arrive. Then you see what is on its way, and when it comes you book it in with one click.</p>
        <a class="btn" href="{{ route('inventory.purchases.create', ['workspace' => $workspace->id]) }}" data-job-link>New purchase order</a>
    </div>
@else
    <nav class="inv-pills" aria-label="Show">
        @foreach (['open' => 'Open', 'done' => 'Finished'] as $key => $label)
            <a href="{{ route('inventory.purchases.index', array_filter(['workspace' => $workspace->id, 'show' => $key === 'open' ? null : $key])) }}" @if ($show === $key) aria-current="true" @endif>{{ $label }} <span>{{ number_format($counts[$key]) }}</span></a>
        @endforeach
    </nav>
    @if ($purchases->isEmpty())
        <p class="cal-empty">{{ $show === 'open' ? 'Nothing is on its way.' : 'None finished yet.' }}</p>
    @else
    <table class="table table--stack inv-table">
        <caption class="sr-only">{{ $show === 'open' ? 'Open purchase orders, the next to arrive first' : 'Finished purchase orders, newest first' }}</caption>
        <thead><tr><th scope="col">Order</th><th scope="col">State</th><th scope="col">{{ $show === 'open' ? 'Arrives' : 'Finished' }}</th><th scope="col" class="r">Pieces</th><th scope="col" class="r">Costs</th></tr></thead>
        <tbody>
        @foreach ($purchases as $p)
            @php([$colour, $words] = $p->state())
            @php([$ordered, $here] = [(int) $p->lines->sum('pieces'), (int) $p->lines->sum('received')])
            <tr>
                <td><div class="id-cell"><div><x-open href="{{ route('inventory.purchases.show', $p->id) }}">{{ $p->number() }}</x-open><span>{{ $p->supplier->name }}</span></div></div></td>
                <td data-label="State"><span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span></td>
                <td data-label="{{ $show === 'open' ? 'Arrives' : 'Finished' }}">{{ $show === 'open' ? ($p->expected_on?->format('j M Y') ?? 'Not known') : $p->closed_at?->local()->format('j M Y') }}</td>
                <td class="r" data-label="Pieces">{{ number_format($ordered) }}@if ($here)<div class="hint">{{ number_format($here) }} arrived</div>@endif</td>
                <td class="r" data-label="Costs">{{ $p->totalMinor() ? Money::format($p->totalMinor(), $p->currency) : '–' }}@if ($p->totalMinor() && $p->lines->whereNull('unit_cost_minor')->isNotEmpty())<div class="hint">Some without a price</div>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @include('inventory.partials.pages', ['rows' => $purchases])
    @endif
@endif
</div>

@if ($suppliers->isNotEmpty())
<section data-page="suppliers" class="sheet cal-sheet" style="margin-top:20px">
    <h2>Suppliers</h2>
    <ul class="cal-list" data-short="Find a supplier">
        @foreach ($suppliers as $s)
            <li class="cal-row"><div class="cal-row__what"><a class="cal-row__title" href="#supplier-{{ $s->id }}">{{ $s->name }}</a><span class="hint cal-wrap">{{ collect([$s->email, $s->phone])->filter()->implode(' · ') ?: 'No contact details' }}</span></div>
                <span class="hint">{{ number_format($s->purchases_count) }} {{ Str::plural('order', $s->purchases_count) }}</span></li>
        @endforeach
    </ul>
</section>
@foreach ($suppliers as $s)
<section class="sheet cal-sheet" id="supplier-{{ $s->id }}" data-job="{{ $s->name }}" data-job-note="How you reach them" data-job-edit @if ((int) old('supplier_id') === $s->id && $errors->hasAny(['name', 'email', 'phone'])) data-job-open @endif>
    <h2 data-job-hide>{{ $s->name }}</h2>
    @php($was = fn (string $key) => (int) old('supplier_id') === $s->id ? old($key) : $s->{$key})
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.suppliers.update', $s->id) }}">@csrf @method('PUT')<input type="hidden" name="supplier_id" value="{{ $s->id }}">
        <div class="field"><label class="label" for="su-{{ $s->id }}-name">Name</label><input class="input" id="su-{{ $s->id }}-name" name="name" value="{{ $was('name') }}" maxlength="120" required data-miss="What is the supplier called?" data-taken="{{ json_encode($suppliers->where('id', '<>', $s->id)->pluck('name')->values()->all()) }}"></div>
        <div class="field"><label class="label" for="su-{{ $s->id }}-email">Email <span class="opt">(optional)</span></label><input class="input" id="su-{{ $s->id }}-email" name="email" type="email" value="{{ $was('email') }}" maxlength="190"></div>
        <div class="field"><label class="label" for="su-{{ $s->id }}-phone">Phone <span class="opt">(optional)</span></label><input class="input" id="su-{{ $s->id }}-phone" name="phone" type="tel" value="{{ $was('phone') }}" maxlength="40"></div>
        <div class="form-actions"><button class="btn">Save</button></div>
    </form>
    <form class="cal-delete" method="POST" action="{{ route('inventory.suppliers.destroy', $s->id) }}" data-confirm="You can no longer choose it for new orders. Orders you wrote keep the name." data-confirm-title="Remove {{ $s->name }}?" data-confirm-danger data-confirm-ok-label="Remove supplier">@csrf @method('DELETE')<button class="btn btn--ghost">Remove this supplier</button></form>
</section>
@endforeach
@endif
@endsection
