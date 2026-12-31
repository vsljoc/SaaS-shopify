@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Inventory')
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>One stock for all your stores and marketplaces. Change a number here and it changes everywhere.</p></div><div class="page-head__actions">@if ($counts['all'] > 0)@tool('inventory.bundles')<a class="btn btn--secondary" href="{{ route('inventory.bundles.create', ['workspace' => $workspace->id]) }}" data-job-link>Make a bundle</a>@endtool @endif <a class="btn" href="#new-item">Add a product</a></div></div>
@include('inventory.partials.nav', ['tab' => 'stock'])
@php($url = fn (string $show) => route('inventory.stock', array_filter(['workspace' => $workspace->id, 'show' => $show, 'q' => $filters['q']])))

@if ($counts['all'] + $counts['archived'] === 0)
    <div class="empty">
        <h2>Start with one of your stores</h2>
        <p>Connect a store and its products and stock come in by themselves. Then add your marketplaces: products with the same SKU link on their own.</p>
        <a class="btn" href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Connect a store or marketplace</a>
    </div>
@else
    <nav class="inv-pills" aria-label="Show">
        @foreach (['' => 'All', 'low' => 'Running low', 'out' => 'Sold out', 'oversold' => 'Oversold', 'unsold' => 'Not sold anywhere', 'bundles' => 'Bundles', 'archived' => 'Archived'] as $key => $label)
            @continue($key !== '' && $key !== $filters['show'] && $counts[$key] === 0)
            <a href="{{ $url($key) }}" @if ($filters['show'] === $key) aria-current="true" @endif>{{ $label }} <span>{{ number_format($counts[$key ?: 'all']) }}</span></a>
        @endforeach
    </nav>
    <form method="GET" class="inv-filters" role="search" aria-label="Find a product">
        <input type="hidden" name="workspace" value="{{ $workspace->id }}">@if ($filters['show'])<input type="hidden" name="show" value="{{ $filters['show'] }}">@endif
        <div class="field"><label class="sr-only" for="inv-q">Search</label><input class="input" type="search" id="inv-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Name or SKU"></div>
        <button class="btn btn--secondary">Search</button>
        @if ($filters['q'] !== '')<a class="btn btn--ghost" href="{{ route('inventory.stock', array_filter(['workspace' => $workspace->id, 'show' => $filters['show']])) }}">Clear</a>@endif
        @if ($alerts)<a class="btn btn--ghost" href="#low-mail">Low-stock email: {{ $alerts['on'] && $alerts['to'] ? 'on' : 'off' }}</a>@endif
    </form>
    @if ($items->isEmpty())
        <p class="cal-empty">No product matches.</p>
    @else
    <table class="table table--stack inv-table">
        <caption class="sr-only">Your products and their stock</caption>
        <thead><tr><th scope="col">Product</th><th scope="col">Sold on</th><th scope="col">State</th><th scope="col" class="r">You have</th><th scope="col" class="r">Offered</th></tr></thead>
        <tbody>
        @foreach ($items as $item)
            @php([$colour, $words] = $item->level())
            <tr>
                <td><div class="id-cell"><div><a class="row-link" href="{{ route('inventory.items.show', $item->id) }}">{{ $item->name }}</a><span>{{ $item->sku }}@if ($item->is_bundle) · bundle @endif</span></div></div></td>
                <td data-label="Sold on"><span class="inv-where">
                    @forelse ($item->listings->pluck('channel')->filter()->unique('id') as $channel)<a href="{{ route('inventory.channels.show', $channel->id) }}">{{ $channel->name }}</a>@empty<span class="hint">Nowhere yet</span>@endforelse
                </span></td>
                <td data-label="State"><span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span></td>
                <td class="r" data-label="You have">
                    @if ($item->is_bundle)
                        @include('inventory.partials.made-of', ['item' => $item])
                    @elseif ($item->archived_at)
                        {{ number_format($item->on_hand) }}
                    @elseif (isset($elsewhere[$item->id]) && $places->count() > 1)
                        <a href="{{ route('inventory.items.show', $item->id) }}#places">{{ number_format($item->on_hand) }}</a><div class="hint">See where they are</div>
                    @else
                    <form class="inv-count" method="POST" action="{{ route('inventory.items.move', $item->id) }}">@csrf
                        <input type="hidden" name="reason" value="count"><input type="hidden" name="was" value="{{ $item->on_hand }}">
                        <button class="btn btn--secondary btn--sm">Save</button>
                        <input class="input" name="pieces" type="number" min="0" inputmode="numeric" value="{{ $item->on_hand }}" aria-label="Pieces of {{ $item->name }} you have" required max="{{ \App\Http\Controllers\InventoryController::MAX }}" data-miss="Write a number">
                    </form>
                    @endif
                </td>
                <td class="r" data-label="Offered">{{ number_format($item->available()) }}@if ($item->buffer)<div class="hint">{{ number_format($item->buffer) }} kept back</div>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @include('inventory.partials.pages', ['rows' => $items])
    @endif
@endif

@if ($alerts)
<section class="sheet cal-sheet" id="low-mail" data-job="Low-stock email" data-job-note="At 8 in the morning, only when something new runs low" data-job-edit @if ($errors->hasAny(['on', 'to', 'to.*'])) data-job-open @endif>
    <h2 data-job-hide>Low-stock email</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.low-mail', ['workspace' => $workspace->id]) }}">@csrf @method('PUT')
        <fieldset class="inv-choice"><legend class="sr-only">Send it?</legend>
            <label class="check"><input type="radio" name="on" value="1" @checked((bool) old('on', $alerts['on']))><span>Send it<span class="hint">One email a day at most, with the products that ran low or sold out since the last one, and how many to order.</span></span></label>
            <label class="check"><input type="radio" name="on" value="0" @checked(! (bool) old('on', $alerts['on']))><span>Do not send it<span class="hint">You still see it here and on your Home page.</span></span></label>
        </fieldset>
        <fieldset class="inv-choice" data-when="on=1" data-when-only data-need-one="Choose who gets it"><legend class="label" style="margin-bottom:10px">Who gets it?</legend>
            @foreach ($alerts['people'] as $person)
            <label class="check"><input type="checkbox" name="to[]" value="{{ $person->id }}" @checked(in_array($person->id, array_map('intval', (array) old('to', $alerts['to'] ?: [auth()->id()])), true))><span>{{ $person->name }}<span class="hint">{{ $person->email }}</span></span></label>
            @endforeach
            @if ($alerts['people']->isEmpty())<p class="hint">Nobody who manages this stock has confirmed their email address yet. Do that first, under your account.</p>@endif
        </fieldset>
        <div class="form-actions"><button class="btn">Save</button></div>
    </form>
</section>
@endif

<section class="sheet cal-sheet" id="new-item" data-job="Add a product" data-job-note="By hand, to the stock of {{ $workspace->name }}" data-then="It joins your stock|Listings with the same SKU link themselves" @if ($errors->hasAny(['name', 'sku', 'on_hand'])) data-job-open @endif>
    <h2 data-job-hide>Add a product by hand</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.items.store', ['workspace' => $workspace->id]) }}">@csrf
        @include('inventory.partials.product-fields', ['item' => null, 'prefix' => 'new'])
        <div class="form-actions"><button class="btn">Add product</button></div>
    </form>
</section>
@endsection
