@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', $purchase->number())
@use('App\Support\Money')
@use('Illuminate\Support\Str')
@php
    [$colour, $words] = $purchase->state();
    $draft = $purchase->status === 'draft';
    $ordered = $purchase->status === 'ordered';
    $left = $purchase->lines->filter(fn ($l) => $l->left() > 0);
    $today = \App\Services\Inventory\Days::today();
    $list = $purchase->lines->take(40)->map(fn ($l) => $l->pieces.' x '.$l->item->name.' ('.$l->item->sku.')')->implode("\n");
    $mail = $purchase->supplier->email ? 'mailto:'.rawurlencode($purchase->supplier->email).'?subject='.rawurlencode('Order '.$purchase->number().' from '.$workspace->name).'&body='.rawurlencode("Hello,\n\nwe would like to order:\n\n".$list.($purchase->lines->count() > 40 ? "\n(the full list is attached)" : '')."\n\nPlease confirm the prices and the day of delivery.\n\n".$workspace->name) : null;
    $total = $purchase->totalMinor();
@endphp
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ route('inventory.purchases.index', ['workspace' => $workspace->id]) }}">Purchase orders</a></p><h1>{{ $purchase->number() }}</h1>
        <p>{{ $purchase->supplier->name }} · <span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span></p></div>
    <div class="page-head__actions">
        @if ($purchase->isOpen())<a class="btn btn--secondary" href="{{ route('inventory.purchases.edit', $purchase->id) }}" data-job-link>Change it</a>@endif
        @if ($draft)<a class="btn" href="#ordered">Mark as ordered</a>@elseif ($ordered)<a class="btn" href="#arrived">Book in what arrived</a>@endif
    </div></div>
@include('inventory.partials.nav', ['tab' => 'purchases'])

@if ($purchase->isLate())
    <div class="alert alert--warn" role="note" style="margin-bottom:20px"><x-icon name="alert" /><span><strong>It should have arrived on {{ $purchase->expected_on->format('j M Y') }}.</strong> Ask {{ $purchase->supplier->name }}, then set the new day under “Change it”. If it is here, book it in.</span></div>
@endif

<dl class="inv-numbers">
    <div><dt>{{ $purchase->isOpen() ? 'Arrives' : 'Finished' }}</dt><dd>{{ $purchase->isOpen() ? ($purchase->expected_on?->format('j M Y') ?? 'Not known') : $purchase->closed_at?->timezone('Asia/Kolkata')->format('j M Y') }}</dd></div>
    <div><dt>Pieces</dt><dd>{{ number_format($purchase->lines->sum('pieces')) }}</dd></div>
    <div><dt>Arrived</dt><dd>{{ number_format($purchase->lines->sum('received')) }}</dd></div>
    <div><dt>Costs</dt><dd>{{ $total ? Money::format($total, $purchase->currency) : '–' }}</dd></div>
</dl>

@if ($draft)
<section class="sheet cal-sheet">
    <h2>Send it to {{ $purchase->supplier->name }}</h2>
    <p>We send nothing by ourselves. Take the list along or write the email here, then mark the order as ordered.</p>
    <div class="form-actions"><a class="btn btn--secondary" href="{{ route('inventory.purchases.file', ['purchase' => $purchase->id, 'as' => 'xlsx']) }}">Download the list for Excel</a>@if ($mail)<a class="btn btn--secondary" href="{{ $mail }}">Write the email</a>@endif</div>
</section>
@endif

<section class="sheet cal-sheet">
    <div class="cal-head"><h2>Products</h2>@unless ($draft)<a class="btn btn--ghost btn--sm" href="{{ route('inventory.purchases.file', ['purchase' => $purchase->id, 'as' => 'xlsx']) }}">Download for Excel</a>@endunless</div>
    <table class="table table--stack inv-table">
        <caption class="sr-only">What was ordered and what arrived</caption>
        <thead><tr><th scope="col">Product</th><th scope="col" class="r">Ordered</th><th scope="col" class="r">Arrived</th><th scope="col" class="r">Price of one</th><th scope="col" class="r">Total</th></tr></thead>
        <tbody>
        @foreach ($purchase->lines as $l)
            <tr>
                <td><div class="id-cell"><div><a class="row-link" href="{{ route('inventory.items.show', $l->item_id) }}">{{ $l->item->name }}</a><span>{{ $l->item->sku }}</span></div></div></td>
                <td class="r" data-label="Ordered">{{ number_format($l->pieces) }}</td>
                <td class="r" data-label="Arrived">{{ number_format($l->received) }}@if ($l->left() > 0 && $l->received > 0)<div class="hint">{{ number_format($l->left()) }} to come</div>@endif</td>
                <td class="r" data-label="Price of one">{{ $l->unit_cost_minor === null ? '–' : Money::format($l->unit_cost_minor, $purchase->currency) }}</td>
                <td class="r" data-label="Total">{{ $l->unit_cost_minor === null ? '–' : Money::format($l->pieces * $l->unit_cost_minor, $purchase->currency) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="hint inv-foot">Written {{ $purchase->created_at->timezone('Asia/Kolkata')->format('j M Y') }}@if ($purchase->author) by {{ $purchase->author->name }}@endif @if ($purchase->ordered_on) · ordered {{ $purchase->ordered_on->format('j M Y') }}@endif @if ($purchase->place) · goes to {{ $purchase->place->name }}@endif @if ($purchase->supplier->phone) · {{ $purchase->supplier->phone }}@endif</p>
    @if ($purchase->note)<p class="cal-wrap">{{ $purchase->note }}</p>@endif
</section>

@if ($draft)
<section class="sheet cal-sheet" id="ordered" data-job="Mark as ordered" data-job-note="{{ $purchase->number() }} at {{ $purchase->supplier->name }}" data-then="Its pieces count as on their way|Your stock changes only when you book them in" @if ($errors->has('expected_on')) data-job-open @endif>
    <h2 data-job-hide>Mark as ordered</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.purchases.order', $purchase->id) }}">@csrf
        <div class="field"><label class="label" for="or-when">When should it arrive?</label><input class="input" id="or-when" name="expected_on" type="date" value="{{ old('expected_on', max($today->format('Y-m-d'), $purchase->expected_on?->format('Y-m-d') ?? $today->addDays($lead)->format('Y-m-d'))) }}" min="{{ $today->format('Y-m-d') }}" max="{{ $today->addYears(2)->subDay()->format('Y-m-d') }}" required data-miss="When should it arrive?" data-low="This day has passed"><p class="hint">You are told when it is late.</p></div>
        <div class="form-actions"><button class="btn">It is ordered</button></div>
    </form>
</section>
<form class="cal-delete" method="POST" action="{{ route('inventory.purchases.destroy', $purchase->id) }}" data-confirm="It was never ordered, so nothing else changes. This cannot be undone." data-confirm-title="Delete {{ $purchase->number() }}?" data-confirm-danger data-confirm-ok-label="Delete">@csrf @method('DELETE')<button class="btn btn--ghost">Delete this order</button></form>
@elseif ($ordered)
<section class="sheet cal-sheet" id="arrived" data-job="Book in what arrived" data-job-note="{{ $purchase->number() }} from {{ $purchase->supplier->name }}" data-job-size="wide" data-then="These pieces join your stock|Your stores and marketplaces follow in a moment" @if ($errors->hasAny(['arrived', 'arrived.*', 'place'])) data-job-open @endif>
    <h2 data-job-hide>Book in what arrived</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.purchases.receive', $purchase->id) }}">@csrf
        <div data-step="Pieces that arrived">
            <p class="hint">Filled in as if everything came. Write less where some are missing: the rest stays on its way.</p>
            @foreach ($left as $l)
            <div class="field inv-arrived"><label class="label" for="ar-{{ $l->id }}">{{ $l->item->name }} <span class="opt">{{ $l->item->sku }} · {{ number_format($l->left()) }} to come</span></label>
                <input type="hidden" name="known[{{ $l->id }}]" value="{{ $l->received }}">
                <input class="input" id="ar-{{ $l->id }}" data-pieces name="arrived[{{ $l->id }}]" type="number" min="0" max="{{ \App\Services\Inventory\Purchases::MOST_PIECES }}" inputmode="numeric" value="{{ old('arrived.'.$l->id, $l->left()) }}" required data-miss="Write 0 if none came" data-warn-over="{{ $l->left() }}" data-warn="That is more than you ordered. All of it joins your stock.">
                @error('arrived.'.$l->id)<p class="error">{{ $message }}</p>@enderror</div>
            @endforeach
        </div>
        <div data-step="Where and what it costs">
            @if ($places->count() > 1)
            <div class="field"><label class="label" for="ar-place">Where are they now?</label><select class="select" id="ar-place" name="place">@foreach ($places as $place)<option value="{{ $place->id }}" @selected((int) old('place', $purchase->place_id ?? $places->first()->id) === $place->id)>{{ $place->name }}</option>@endforeach</select></div>
            @endif
            @if ($left->whereNotNull('unit_cost_minor')->isNotEmpty())
            <label class="check"><input type="checkbox" name="costs" value="1" data-say="these prices are the cost from now on" @checked(old('costs'))><span>The prices of this order are what these products cost me now<span class="hint">Your profit is worked out with them from the next sale on.</span></span></label>
            @endif
            <div class="field"><label class="label" for="ar-note">Note <span class="opt">(optional)</span></label><input class="input" id="ar-note" name="note" value="{{ old('note') }}" maxlength="300" placeholder="2 came broken"></div>
        </div>
        <div class="form-actions"><button class="btn">Add to my stock</button></div>
    </form>
</section>
@php($some = $purchase->lines->sum('received') > 0)
<form class="cal-delete" method="POST" action="{{ route('inventory.purchases.close', $purchase->id) }}" data-confirm="{{ $some ? 'What arrived stays in your stock. The other '.number_format($left->sum(fn ($l) => $l->left())).' '.Str::plural('piece', $left->sum(fn ($l) => $l->left())).' no longer count as on their way.' : 'Its pieces no longer count as on their way. Tell the supplier too: we send nothing.' }}" data-confirm-title="{{ $some ? 'Close '.$purchase->number().'?' : 'Cancel '.$purchase->number().'?' }}" data-confirm-danger data-confirm-ok-label="{{ $some ? 'Close the order' : 'Cancel the order' }}">@csrf<button class="btn btn--ghost">{{ $some ? 'The rest will not come' : 'Cancel this order' }}</button></form>
@endif
@endsection
