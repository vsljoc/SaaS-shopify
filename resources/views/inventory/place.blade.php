@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', $place->name)
@use('Illuminate\Support\Str')
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ route('inventory.places.index', ['workspace' => $workspace->id]) }}">Places</a></p><h1 class="cal-wrap">{{ $place->name }}</h1>
        <p>@if ($place->is_main)<span class="badge badge--info">Main place</span> @endif{{ number_format($sums['pieces']) }} {{ Str::plural('piece', abs($sums['pieces'])) }} of {{ number_format($sums['products']) }} {{ Str::plural('product', $sums['products']) }}@if ($place->note) · {{ $place->note }}@endif</p></div>
    <div class="page-head__actions"><a class="btn btn--secondary" href="#edit">Edit</a>@if ($places->count() > 1)<a class="btn" href="{{ route('inventory.places.index', ['workspace' => $workspace->id]) }}#move">Move stock</a>@endif</div></div>
@include('inventory.partials.nav', ['tab' => 'places'])

@if ($sums['products'] === 0)
    <p class="cal-empty">Nothing here yet. Move pieces here, or choose this place when new stock arrives.</p>
@else
<form method="GET" class="inv-filters" role="search" aria-label="Find a product" data-filters>
    <div class="field"><label class="sr-only" for="pl-q">Search</label><input class="input" type="search" id="pl-q" name="q" value="{{ $q }}" maxlength="100" placeholder="Name or SKU"></div><button class="btn btn--secondary">Search</button>
    @if ($q !== '')<a class="btn btn--ghost" href="{{ route('inventory.places.show', $place->id) }}">Clear</a>@endif
</form>
@if ($items->isEmpty())
    <p class="cal-empty">No product matches.</p>
@else
<table class="table table--stack inv-table">
    <caption class="sr-only">What is at {{ $place->name }}</caption>
    <thead><tr><th scope="col">Product</th><th scope="col" class="r">Here</th><th scope="col" class="r">At all places</th></tr></thead>
    <tbody>
    @foreach ($items as $item)
        <tr>
            <td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $item->id) }}">{{ $item->name }}</x-open><span>{{ $item->sku }}@if ($item->archived_at) · archived @endif</span></div></div></td>
            <td class="r" data-label="Here">
                <form class="inv-count" method="POST" action="{{ route('inventory.items.move', $item->id) }}">@csrf
                    <input type="hidden" name="reason" value="count"><input type="hidden" name="place" value="{{ $place->id }}"><input type="hidden" name="known[{{ $place->id }}]" value="{{ (int) $item->here }}">
                    <button class="btn btn--secondary btn--sm">Save</button>
                    <input class="input" name="pieces" type="number" min="0" inputmode="numeric" value="{{ (int) $item->here }}" aria-label="Pieces of {{ $item->name }} at {{ $place->name }}" required max="{{ \App\Http\Controllers\InventoryController::MAX }}" data-miss="Write a number">
                </form>
            </td>
            <td class="r" data-label="At all places">{{ number_format($item->on_hand) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@include('inventory.partials.pages', ['rows' => $items])
@endif
@endif

<section class="sheet cal-sheet" id="edit" data-job="{{ $place->name }}" data-job-note="Name and note" data-job-edit @if ($errors->hasAny(['name', 'note'])) data-job-open @endif>
    <h2 data-job-hide>Name and note</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.places.update', $place->id) }}">@csrf @method('PUT')
        <div class="field"><label class="label" for="pl-name">Name</label><input class="input" id="pl-name" name="name" value="{{ old('name', $place->name) }}" maxlength="120" required data-miss="What is the place called?" data-taken="{{ json_encode($places->where('id', '<>', $place->id)->pluck('name')->values()->all()) }}"></div>
        <div class="field"><label class="label" for="pl-note">Note <span class="opt">(optional)</span></label><input class="input" id="pl-note" name="note" value="{{ old('note', $place->note) }}" maxlength="300"></div>
        <div class="form-actions"><button class="btn">Save</button></div>
    </form>
</section>
<div class="cal-delete inv-actions">
    @unless ($place->is_main)
    <form method="POST" action="{{ route('inventory.places.main', $place->id) }}" data-confirm="New stock and returns go here from now on, unless you choose another place. No piece is moved." data-confirm-title="Make {{ $place->name }} your main place?" data-confirm-ok-label="Make it the main place">@csrf<button class="btn btn--secondary">Make it the main place</button></form>
    @endunless
    @if ($places->count() === 1)
    <form method="POST" action="{{ route('inventory.places.destroy', $place->id) }}" data-confirm="Your stock is counted without places again. No number changes." data-confirm-title="Stop using places?" data-confirm-ok-label="Stop using places">@csrf @method('DELETE')<button class="btn btn--ghost">Stop using places</button></form>
    @elseif (! $place->is_main && $sums['products'] === 0)
    <form method="POST" action="{{ route('inventory.places.destroy', $place->id) }}" data-confirm="It is empty, so no number changes. Its name stays in the history." data-confirm-title="Remove {{ $place->name }}?" data-confirm-danger data-confirm-ok-label="Remove place">@csrf @method('DELETE')<button class="btn btn--ghost">Remove this place</button></form>
    @elseif (! $place->is_main)
    <p class="hint">To remove this place, move what is here to another one first.</p>
    @endif
</div>
@endsection
