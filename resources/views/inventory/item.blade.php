@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', $item->name)
@php([$colour, $words] = $item->level())
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ route('inventory.stock', ['workspace' => $workspace->id]) }}">Stock</a></p><h1 class="cal-wrap">{{ $item->name }}</h1><p>{{ $item->sku }} · <span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span></p></div>
    <div class="page-head__actions"><a class="btn btn--secondary" href="#details">Edit details</a>@unless ($item->archived_at)<a class="btn" href="#change-stock">Change the stock</a>@endunless</div></div>
@include('inventory.partials.nav', ['tab' => 'stock'])

<dl class="inv-numbers">
    <div><dt>You have</dt><dd>{{ number_format($item->on_hand) }}</dd></div>
    <div><dt>Kept back</dt><dd>{{ number_format($item->buffer) }}</dd></div>
    <div><dt>Offered everywhere</dt><dd>{{ number_format($item->available()) }}</dd></div>
</dl>
@if ($plan)
    @php([$level, $say] = \App\Services\Inventory\ReorderReport::LABELS[$plan->state])
    <p class="inv-plan"><span @class(['badge', 'badge--'.$level => $level])>{{ $say }}</span>
        <span>@if ($plan->a_day === null){{ $plan->why }}.@elseif ($plan->lasts > 365)Sold {{ number_format($plan->sold) }} in 30 days. What you have lasts more than a year.
        @elseif ($plan->state === 'out')Sold {{ number_format($plan->sold) }} in 30 days. Order {{ number_format($plan->quantity) }} to have enough again.
        @else Sold {{ number_format($plan->sold) }} in 30 days. What you have lasts until {{ $plan->runs_out->format('j M Y') }}: @if ($plan->quantity)order {{ number_format($plan->quantity) }} {{ $plan->state === 'now' ? 'now' : 'by '.$plan->order_by->format('j M') }}.@else order again by {{ $plan->order_by->format('j M Y') }}.@endif @endif</span>
        <a href="{{ route('inventory.reorder', ['workspace' => $workspace->id]) }}">See all products to order</a></p>
@endif
@if ($item->on_hand < 0)
    <div class="alert alert--warn" role="note"><x-icon name="alert" /><span><strong>Sold {{ abs($item->on_hand) }} more than you had.</strong> Two channels sold the last pieces at nearly the same moment. Cancel an order, or add the pieces when they arrive.</span></div>
@endif

    <section class="sheet cal-sheet" id="change-stock" data-job="Change the stock" data-job-note="{{ $item->name }}: you have {{ number_format($item->on_hand) }}" @if ($errors->hasAny(['reason', 'pieces', 'note'])) data-job-open @endif>
        <h2 data-job-hide>Change the stock</h2>
        @if ($item->archived_at)
            <p class="hint">This product is archived and offered nowhere.</p>
        @else
        <form class="inv-form" method="POST" action="{{ route('inventory.items.move', $item->id) }}">@csrf
            <input type="hidden" name="was" value="{{ $item->on_hand }}">
            <div class="field"><label class="label" for="mv-reason">What happened</label>
                <select class="select" id="mv-reason" name="reason">
                    @foreach (['received' => 'New stock arrived (adds)', 'returned' => 'A buyer sent it back, it is fine (adds)', 'damaged' => 'Damaged or lost (takes away)', 'count' => 'I counted: set the number'] as $key => $label)
                        <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
                    @endforeach
                </select></div>
            <div class="field"><label class="label" for="mv-pieces">Pieces</label><input class="input" id="mv-pieces" name="pieces" type="number" min="0" max="{{ \App\Http\Controllers\InventoryController::MAX }}" inputmode="numeric" value="{{ old('pieces') }}" required data-miss="How many pieces?" data-limits="{{ json_encode([['reason', 'received', 1, \App\Http\Controllers\InventoryController::MAX, 'At least 1 piece'], ['reason', 'returned', 1, \App\Http\Controllers\InventoryController::MAX, 'At least 1 piece'], ['reason', 'damaged', 1, max(0, $item->on_hand), $item->on_hand > 0 ? 'You have '.number_format($item->on_hand).'. If that is wrong, choose “I counted” instead' : 'You have none to take away. If that is wrong, choose “I counted” instead']]) }}"></div>
            <div class="field"><label class="label" for="mv-note">Note <span class="opt">(optional)</span></label><input class="input" id="mv-note" name="note" value="{{ old('note') }}" maxlength="300"></div>
            <div class="form-actions"><button class="btn">Save the change</button></div>
        </form>
        @endif
    </section>

    <section class="sheet cal-sheet" style="margin-top:20px">
        <h2>Where it is sold</h2>
        @if ($listings->isEmpty())
            <p class="hint">Nowhere yet. A listing with the SKU {{ $item->sku }} links itself. You can also link one by hand under <a href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Stores &amp; marketplaces</a>.</p>
        @else
        <ul class="cal-list">
            @foreach ($listings as $listing)
                <li class="cal-row">
                    <div class="cal-row__what">
                        <a class="cal-row__title" href="{{ route('inventory.channels.show', $listing->channel_id) }}">{{ $listing->channel->name }}</a>
                        <span class="hint cal-wrap">{{ $listing->title ?: $listing->sku }}@if ($listing->sku !== '' && $listing->sku !== $item->sku) · {{ $listing->sku }}@endif</span>
                        @if ($listing->error)<span class="error">{{ $listing->error }}</span>@endif
                    </div>
                    <span class="hint">
                        @if ($listing->fulfilled_by_channel) Shipped by {{ $listing->channel->kindLabel() }}, not set by us
                        @elseif ($listing->channel->isByFile()) By file
                        @elseif ($listing->quantity === null) Waiting to be sent
                        @else Shows {{ number_format($listing->quantity) }}@if ($listing->sent_at), sent {{ $listing->sent_at->diffForHumans() }}@endif @endif
                    </span>
                </li>
            @endforeach
        </ul>
        @endif
    </section>

<section class="sheet cal-sheet" style="margin-top:20px">
    <h2>History</h2>
    @include('inventory.partials.movements', ['movements' => $movements])
</section>

<section class="sheet cal-sheet" id="details" data-job="{{ $item->name }}" data-job-note="Name, SKU and rules" data-job-edit @if ($errors->hasAny(['name', 'sku', 'buffer', 'low_at', 'lead_days', 'cost', 'price'])) data-job-open @endif>
    <h2 data-job-hide>Details</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.items.update', $item->id) }}">@csrf @method('PUT')
        @include('inventory.partials.product-fields', ['item' => $item, 'prefix' => 'ed'])
        <div class="form-actions"><button class="btn">Save details</button></div>
    </form>
    <form class="cal-delete" method="POST" action="{{ route('inventory.items.archive', $item->id) }}" @unless ($item->archived_at) data-confirm="Every connected store and marketplace shows it as sold out from now on. Its history stays, and you can bring it back." data-confirm-title="Archive {{ $item->name }}?" data-confirm-danger data-confirm-ok-label="Archive product" @endunless>@csrf
        <button class="btn btn--ghost">{{ $item->archived_at ? 'Bring it back' : 'Archive this product' }}</button>
    </form>
</section>
@endsection
