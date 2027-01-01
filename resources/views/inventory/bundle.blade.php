@extends('layouts.admin', ['nav' => 'inventory'])
@php
    $new = $item === null;
    $turn = $item && ! $item->is_bundle;
    $title = $new ? 'Make a bundle' : ($turn ? 'Make it a bundle' : 'What is in it');
@endphp
@section('title', $title)
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ $new ? route('inventory.stock', ['workspace' => $workspace->id]) : route('inventory.items.show', $item->id) }}">{{ $new ? 'Stock' : $item->name }}</a></p><h1>{{ $title }}</h1></div></div>
@include('inventory.partials.nav', ['tab' => 'stock'])
<div class="sheet cal-sheet" data-job-page="{{ $title }}" data-job-note="{{ $new ? 'A set or a pack made of products you have' : $item->name }}" @unless ($new || $turn) data-job-edit @endunless
    data-then="{{ $turn && $item->on_hand !== 0 ? 'The '.number_format($item->on_hand).' counted for it now '.($item->on_hand === 1 ? 'is' : 'are').' taken out of your stock|' : '' }}It can be sold as often as its products allow|Every sale of it takes its products off your stock">
    <form class="inv-form inv-cost" method="POST" action="{{ $new ? route('inventory.bundles.store', ['workspace' => $workspace->id]) : route('inventory.bundles.update', $item->id) }}">@csrf @unless ($new)@method('PUT')@endunless
        @if ($turn && $item->on_hand !== 0)
        <div class="alert alert--warn" role="note"><x-icon name="alert" /><span>You have {{ number_format($item->on_hand) }} of it counted. A bundle has no stock of its own, so that number goes to 0. If the packs are made up already, add their products to your stock afterwards.</span></div>
        @endif
        @if ($new)
        <div data-step="Name">
            <div class="field"><label class="label" for="bu-name">Name</label><input class="input" id="bu-name" name="name" value="{{ old('name') }}" maxlength="255" required data-miss="What is the bundle called?" placeholder="Diwali gift box"></div>
            <div class="field"><label class="label" for="bu-sku">SKU</label><input class="input" id="bu-sku" name="sku" value="{{ old('sku') }}" maxlength="100" required data-miss="A bundle needs its own SKU" spellcheck="false"><p class="hint">Use the SKU the bundle has in your stores and marketplaces, and its listings link themselves.</p></div>
            <div class="field"><label class="label" for="bu-price">Your price <span class="opt">(optional)</span></label><input class="input" id="bu-price" name="price" type="number" min="0" max="100000000" step="0.01" inputmode="decimal" value="{{ old('price') }}"><p class="hint">@tool('inventory.prices')Stores and marketplaces that send your prices make theirs from it. @else For your own use. It changes no price in your stores. @endtool</p></div>
        </div>
        @endif
        <div data-step="What is in it">
            <p class="hint">Two products or more, or several pieces of one: a pack of 6 is one product with 6 pieces.</p>
            @include('inventory.partials.lines', ['rows' => $item ? $item->parts->map(fn ($p) => ['sku' => $p->sku, 'pieces' => $p->pivot->pieces])->all() : [], 'most' => \App\Services\Inventory\Bundles::MOST_PIECES])
        </div>
        <div class="form-actions"><button class="btn">{{ $new ? 'Make the bundle' : ($turn ? 'Make it a bundle' : 'Save') }}</button></div>
    </form>
</div>
@endsection
@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
