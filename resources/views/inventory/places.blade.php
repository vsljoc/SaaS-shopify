@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Places')
@use('Illuminate\Support\Str')
@php($first = $places->isEmpty())
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>Where your pieces are: warehouses, shops, a shelf at home. Your channels always offer the total.</p></div>
    <div class="page-head__actions">@if ($places->count() > 1)<a class="btn btn--secondary" href="#move">Move stock</a>@endif <a class="btn" href="#new-place">Add a place</a></div></div>
@include('inventory.partials.nav', ['tab' => 'places'])

@if ($first)
    <div class="empty">
        <h2>All your stock is in one place</h2>
        <p>Do you keep pieces somewhere else too? Add that place. Then you can say what is where, move pieces between them, and choose which place each store or marketplace ships from.</p>
        <a class="btn" href="#new-place">Add a second place</a>
    </div>
@else
<table class="table table--stack inv-table" data-short="Find a place">
    <caption class="sr-only">Your places and what is there</caption>
    <thead><tr><th scope="col">Place</th><th scope="col" class="r">Products</th><th scope="col" class="r">Pieces</th></tr></thead>
    <tbody>
    @foreach ($places as $place)
        <tr>
            <td><div class="id-cell"><div><x-open href="{{ route('inventory.places.show', $place->id) }}">{{ $place->name }}</x-open>@if ($place->is_main) <span class="badge badge--info">Main place</span>@endif @if ($place->note)<span>{{ $place->note }}</span>@endif</div></div></td>
            <td class="r" data-label="Products">{{ number_format($sums[$place->id]['products']) }}</td>
            <td class="r" data-label="Pieces">{{ number_format($sums[$place->id]['pieces']) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="hint inv-foot">New stock and returns go to the main place unless you choose another one. A sale is taken from the place its channel ships from, and from the others when that one has none left.</p>

<section class="sheet cal-sheet" id="move" data-job="Move stock" data-job-note="From one of your places to another" data-job-size="wide" data-then="Your total stays the same|No store or marketplace changes" @if ($errors->hasAny(['from', 'to', 'lines', 'lines.*'])) data-job-open @endif>
    <h2 data-job-hide>Move stock</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.places.carry', ['workspace' => $workspace->id]) }}">@csrf
        <div data-step="From where to where">
        <div class="field-row">
            <div class="field"><label class="label" for="pl-from">From</label><select class="select" id="pl-from" name="from" required data-decides="lines">@foreach ($places as $place)<option value="{{ $place->id }}" @selected((int) old('from', $places->first()->id) === $place->id)>{{ $place->name }}</option>@endforeach</select></div>
            <div class="field"><label class="label" for="pl-to">To</label><select class="select" id="pl-to" name="to" required data-differs="from" data-wrong="Choose another place than the one they leave">@foreach ($places as $place)<option value="{{ $place->id }}" @selected((int) old('to', $places[1]->id) === $place->id)>{{ $place->name }}</option>@endforeach</select></div>
        </div>
        </div>
        <div data-step="What you move">
            @include('inventory.partials.lines', ['rows' => [], 'most' => \App\Http\Controllers\InventoryController::MAX])
            <div class="field"><label class="label" for="pl-why">Note <span class="opt">(optional)</span></label><input class="input" id="pl-why" name="note" value="{{ old('note') }}" maxlength="300"></div>
        </div>
        <div class="form-actions"><button class="btn">Move them</button></div>
    </form>
</section>
@endif

<section class="sheet cal-sheet" id="new-place" data-job="Add a place" data-job-note="Where else do you keep stock?" data-then="It starts empty|Your numbers and your channels stay as they are" @if ($errors->hasAny(['name', 'main'])) data-job-open @endif>
    <h2 data-job-hide>Add a place</h2>
    <x-needs :items="$room" />
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.places.store', ['workspace' => $workspace->id]) }}">@csrf
        @if ($first)
        <div class="field"><label class="label" for="np-main">What do you call the place your stock is at now?</label><input class="input" id="np-main" name="main" value="{{ old('main') }}" maxlength="120" required data-miss="Give it a name, like Shop" placeholder="Shop"><p class="hint">It becomes your main place. Everything you have stays there.</p></div>
        @endif
        <div class="field"><label class="label" for="np-name">Name of the new place</label><input class="input" id="np-name" name="name" value="{{ old('name') }}" maxlength="120" required data-miss="What is the place called?" data-taken="{{ json_encode($places->pluck('name')->all()) }}" @if ($first) data-differs="main" data-wrong="The two places need different names" @endif placeholder="Warehouse"></div>
        <div class="field"><label class="label" for="np-note">Note <span class="opt">(optional)</span></label><input class="input" id="np-note" name="note" value="{{ old('note') }}" maxlength="300" placeholder="Address, who has the key"></div>
        <div class="form-actions"><button class="btn">Add the place</button></div>
    </form>
</section>
@endsection
@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
