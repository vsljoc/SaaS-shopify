@extends('layouts.admin', ['nav' => 'inventory'])
@php
    $new = $purchase === null;
    $title = $new ? 'New purchase order' : 'Change '.$purchase->number();
    $chosen = (string) old('supplier', $purchase?->supplier_id ?? ($suppliers->count() === 1 ? $suppliers->first()->id : ''));
    $today = \App\Services\Inventory\Days::today();
@endphp
@section('title', $title)
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ $new ? route('inventory.purchases.index', ['workspace' => $workspace->id]) : route('inventory.purchases.show', $purchase->id) }}">{{ $new ? 'Purchase orders' : $purchase->number() }}</a></p><h1>{{ $title }}</h1></div></div>
@include('inventory.partials.nav', ['tab' => 'purchases'])
<div class="sheet cal-sheet" data-job-page="{{ $title }}" data-job-note="{{ $new ? 'What you order, from whom, and when it comes' : 'From '.$purchase->supplier->name }}" @unless ($new) data-job-edit @endunless data-then="Nothing is sent to the supplier by us|Your stock changes only when you book in what arrived">
    <x-needs :items="$room" />
    <form class="inv-form inv-cost" method="POST" action="{{ $new ? route('inventory.purchases.store', ['workspace' => $workspace->id]) : route('inventory.purchases.update', $purchase->id) }}">@csrf @unless ($new)@method('PUT')@endunless
        <div data-step="Supplier">
            @if ($suppliers->isNotEmpty())
            <div class="field"><label class="label" for="po-supplier">Supplier</label>
                <select class="select" id="po-supplier" name="supplier" required data-miss="Who do you order from?">
                    <option value="">Choose one</option>
                    @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected($chosen === (string) $s->id)>{{ $s->name }}</option>@endforeach
                    <option value="new" @selected($chosen === 'new')>A new supplier</option>
                </select>@error('supplier')<p class="error">{{ $message }}</p>@enderror</div>
            @endif
            <div @if ($suppliers->isNotEmpty()) data-when="supplier=new" data-when-only @endif class="inv-form">
                <div class="field"><label class="label" for="po-sname">Name of the supplier</label><input class="input" id="po-sname" name="supplier_name" value="{{ old('supplier_name') }}" maxlength="120" @if ($suppliers->isEmpty()) required @else data-need-if="supplier=new" @endif data-miss="What is the supplier called?" data-taken="{{ json_encode($suppliers->pluck('name')->all()) }}" data-taken-say="You have this supplier already. Choose it above">@error('supplier_name')<p class="error">{{ $message }}</p>@enderror</div>
                <div class="field-row">
                    <div class="field"><label class="label" for="po-semail">Email <span class="opt">(optional)</span></label><input class="input" id="po-semail" name="supplier_email" type="email" value="{{ old('supplier_email') }}" maxlength="190">@error('supplier_email')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="field"><label class="label" for="po-sphone">Phone <span class="opt">(optional)</span></label><input class="input" id="po-sphone" name="supplier_phone" type="tel" value="{{ old('supplier_phone') }}" maxlength="40"></div>
                </div>
            </div>
        </div>
        <div data-step="Products">
            @include('inventory.partials.lines', ['rows' => $rows, 'most' => \App\Services\Inventory\Purchases::MOST_PIECES, 'prices' => true])
            <p class="hint">Prices are optional. With them you see what the order costs, and can take them over as the cost of your products.</p>
        </div>
        <div data-step="Arrival">
            <div class="field-row">
                <div class="field"><label class="label" for="po-when">When should it arrive?</label><input class="input" id="po-when" name="expected_on" type="date" value="{{ old('expected_on', $expected) }}" min="{{ min($today->format('Y-m-d'), $purchase?->expected_on?->format('Y-m-d') ?? '9999') }}" max="{{ $today->addYears(2)->subDay()->format('Y-m-d') }}" @if ($new || $purchase->status === 'ordered') required data-miss="When should it arrive?" @endif>@error('expected_on')<p class="error">{{ $message }}</p>@enderror<p class="hint">You are told when it is late.</p></div>
                @if ($places->count() > 1)
                <div class="field"><label class="label" for="po-place">Where to?</label><select class="select" id="po-place" name="place">@foreach ($places as $place)<option value="{{ $place->id }}" @selected((int) old('place', $purchase?->place_id ?? $places->first()->id) === $place->id)>{{ $place->name }}</option>@endforeach</select></div>
                @endif
            </div>
            <div class="field"><label class="label" for="po-note">Note <span class="opt">(optional)</span></label><input class="input" id="po-note" name="note" value="{{ old('note', $purchase?->note) }}" maxlength="500" placeholder="Terms, colours, who you spoke to"></div>
            @if ($new)
            <fieldset class="inv-choice"><legend class="label" style="margin-bottom:10px">Did you order it already?</legend>
                <label class="check"><input type="radio" name="do" value="draft" @checked(old('do', 'draft') === 'draft')><span>Not yet<span class="hint">You get a list to send to the supplier.</span></span></label>
                <label class="check"><input type="radio" name="do" value="order" @checked(old('do') === 'order')><span>Yes, it is on its way<span class="hint">Its pieces count as coming when we tell you what to order.</span></span></label>
            </fieldset>
            @endif
        </div>
        <div class="form-actions"><button class="btn">{{ $new ? 'Save the order' : 'Save' }}</button></div>
    </form>
</div>
@endsection
@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
