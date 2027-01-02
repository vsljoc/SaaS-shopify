@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', $item->name)
@php([$colour, $words] = $item->level())
@php($several = $places->count() > 1)
@section('content')
<div class="page-head"><div><p class="crumbs"><a href="{{ route('inventory.stock', ['workspace' => $workspace->id]) }}">Stock</a></p><h1 class="cal-wrap">{{ $item->name }}</h1><p>{{ $item->sku }}@if ($item->is_bundle) · bundle @endif · <span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span></p></div>
    <div class="page-head__actions"><a class="btn btn--secondary" href="#details">Edit details</a>@if ($item->is_bundle)@tool('inventory.bundles')@unless ($item->archived_at)<a class="btn" href="{{ route('inventory.bundles.edit', $item->id) }}" data-job-link>Change what is in it</a>@endunless @endtool @elseif (! $item->archived_at)<a class="btn" href="#change-stock">Change the stock</a>@endif</div></div>
@include('inventory.partials.nav', ['tab' => 'stock'])

<x-pages :of="array_filter(['parts' => $item->is_bundle ? 'What is in it' : null, 'places' => $several ? 'Where they are' : null, 'sold' => 'Where it is sold', 'prices' => $changes?->isNotEmpty() ? 'Price changes' : null, 'bundles' => $item->bundles->isNotEmpty() ? 'In bundles' : null, 'history' => 'History'])" />
@if ($item->is_bundle)
<dl class="inv-numbers">
    <div><dt>You can sell</dt><dd>{{ number_format($item->available()) }}</dd></div>
    @if ($item->costMinor() !== null)<div><dt>Its products cost</dt><dd>{{ \App\Support\Money::format($item->costMinor(), $item->currency) }}</dd></div>@endif
</dl>
<section data-page="parts" class="sheet cal-sheet" id="parts">
    <h2>What is in it</h2>
    <table class="table table--stack inv-table">
        <caption class="sr-only">The products of this bundle</caption>
        <thead><tr><th scope="col">Product</th><th scope="col" class="r">In one bundle</th><th scope="col" class="r">Offered</th><th scope="col" class="r">Enough for</th></tr></thead>
        <tbody>
        @foreach ($item->parts as $part)
            @php($for = intdiv($part->available(), max(1, $part->pivot->pieces)))
            <tr>
                <td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $part->id) }}">{{ $part->name }}</x-open><span>{{ $part->sku }}@if ($part->archived_at) · archived, so the bundle cannot be sold @endif</span></div></div></td>
                <td class="r" data-label="In one bundle">{{ number_format($part->pivot->pieces) }}</td>
                <td class="r" data-label="Offered">{{ number_format($part->available()) }}</td>
                <td class="r" data-label="Enough for">{{ number_format($for) }} {{ \Illuminate\Support\Str::plural('bundle', $for) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="hint inv-foot">A bundle has no stock of its own. When one is sold, its products come off your stock, on every channel.</p>
</section>
@else
<dl class="inv-numbers">
    <div><dt>You have</dt><dd>{{ number_format($item->on_hand) }}</dd></div>
    <div><dt>Kept back</dt><dd>{{ number_format($item->buffer) }}</dd></div>
    <div><dt>Offered everywhere</dt><dd>{{ number_format($item->available()) }}</dd></div>
    @if ($changes !== null && $item->price_minor !== null)<div><dt>Your price</dt><dd>{{ \App\Support\Money::format($item->price_minor, $item->currency) }}</dd></div>@endif
</dl>
@endif
@if ($plan)
    @php([$level, $say] = \App\Services\Inventory\ReorderReport::LABELS[$plan->state])
    <p class="inv-plan"><span @class(['badge', 'badge--'.$level => $level])>{{ $say }}</span>
        <span>@if ($plan->a_day === null){{ $plan->why }}.@elseif ($plan->lasts > 365)Sold {{ number_format($plan->sold) }} in 30 days. What you have lasts more than a year.
        @elseif ($plan->state === 'coming')Sold {{ number_format($plan->sold) }} in 30 days. {{ number_format($plan->coming) }} {{ $plan->coming === 1 ? 'is' : 'are' }} on the way{{ $plan->arrives ? ', expected '.$plan->arrives->format('j M') : '' }}: enough for now.
        @elseif ($plan->state === 'out')Sold {{ number_format($plan->sold) }} in 30 days. Order {{ number_format($plan->quantity) }} to have enough again.
        @else Sold {{ number_format($plan->sold) }} in 30 days. What you have lasts until {{ $plan->runs_out->format('j M Y') }}: @if ($plan->quantity)order {{ number_format($plan->quantity) }} {{ $plan->state === 'now' ? 'now' : 'by '.$plan->order_by->format('j M') }}.@else order again by {{ $plan->order_by->format('j M Y') }}.@endif @endif</span>
        <a href="{{ route('inventory.reorder', ['workspace' => $workspace->id]) }}">See all products to order</a></p>
@endif
@if ($item->on_hand < 0)
    <div class="alert alert--warn" role="note"><x-icon name="alert" /><span><strong>Sold {{ abs($item->on_hand) }} more than you had.</strong> Two channels sold the last pieces at nearly the same moment. Cancel an order, or add the pieces when they arrive.</span></div>
@endif

@if ($several)
<section data-page="places" class="sheet cal-sheet" id="places">
    <div class="cal-head"><h2>Where they are</h2>@if (! $item->archived_at && count(array_filter($there, fn ($n) => $n > 0)))<a class="btn btn--secondary btn--sm" href="#move">Move some</a>@endif</div>
    <table class="table table--stack inv-table">
        <caption class="sr-only">Pieces of {{ $item->name }} at each place</caption>
        <thead><tr><th scope="col">Place</th><th scope="col" class="r">Pieces</th></tr></thead>
        <tbody>
        @foreach ($places as $place)
            <tr><td><x-open href="{{ route('inventory.places.show', $place->id) }}">{{ $place->name }}</x-open>@if ($place->is_main) <span class="hint">Main place</span>@endif</td><td class="r" data-label="Pieces">{{ number_format($there[$place->id] ?? 0) }}</td></tr>
        @endforeach
        </tbody>
    </table>
</section>
@if (! $item->archived_at && count(array_filter($there, fn ($n) => $n > 0)))
@php($from = (int) old('from', collect($there)->sortDesc()->keys()->first()))
<section class="sheet cal-sheet" id="move" data-job="Move to another place" data-job-note="{{ $item->name }}: you have {{ number_format($item->on_hand) }}" data-then="Your total stays the same|No store or marketplace changes" @if ($errors->hasAny(['from', 'to']) || (old('from') !== null && $errors->has('pieces'))) data-job-open @endif>
    <h2 data-job-hide>Move to another place</h2>
    <form class="inv-form" method="POST" action="{{ route('inventory.items.carry', $item->id) }}">@csrf
        <div class="field"><label class="label" for="ca-from">From</label><select class="select" id="ca-from" name="from" required data-decides="pieces">@foreach ($places as $place)@continue(($there[$place->id] ?? 0) < 1)<option value="{{ $place->id }}" @selected($from === $place->id)>{{ $place->name }} ({{ number_format($there[$place->id]) }})</option>@endforeach</select></div>
        <div class="field"><label class="label" for="ca-to">To</label><select class="select" id="ca-to" name="to" required data-differs="from" data-wrong="Choose another place than the one they leave">@foreach ($places as $place)<option value="{{ $place->id }}" @selected((int) old('to', $places->first(fn ($p) => $p->id !== $from)->id) === $place->id)>{{ $place->name }}</option>@endforeach</select></div>
        <div class="field"><label class="label" for="ca-pieces">Pieces</label><input class="input" id="ca-pieces" name="pieces" type="number" min="1" max="{{ \App\Http\Controllers\InventoryController::MAX }}" inputmode="numeric" value="{{ old('from') !== null ? old('pieces') : '' }}" required data-miss="How many pieces?" data-limits="{{ json_encode($places->filter(fn ($p) => ($there[$p->id] ?? 0) > 0)->map(fn ($p) => ['from', (string) $p->id, 1, $there[$p->id], 'There '.($there[$p->id] === 1 ? 'is' : 'are').' '.number_format($there[$p->id]).' at '.$p->name])->values()->all()) }}"></div>
        <div class="field"><label class="label" for="ca-note">Note <span class="opt">(optional)</span></label><input class="input" id="ca-note" name="note" value="{{ old('from') !== null ? old('note') : '' }}" maxlength="300"></div>
        <div class="form-actions"><button class="btn">Move them</button></div>
    </form>
</section>
@endif
@endif

@unless ($item->is_bundle)
    <section class="sheet cal-sheet" id="change-stock" data-job="Change the stock" data-job-note="{{ $item->name }}: you have {{ number_format($item->on_hand) }}" @if (old('from') === null && $errors->hasAny(['reason', 'pieces', 'note', 'place'])) data-job-open @endif>
        <h2 data-job-hide>Change the stock</h2>
        @if ($item->archived_at)
            <p class="hint">This product is archived and offered nowhere.</p>
        @else
        <form class="inv-form" method="POST" action="{{ route('inventory.items.move', $item->id) }}">@csrf
            @if ($several)@foreach ($there as $id => $n)<input type="hidden" name="known[{{ $id }}]" value="{{ $n }}">@endforeach @else<input type="hidden" name="was" value="{{ $item->on_hand }}">@endif

            <div class="field"><label class="label" for="mv-reason">What happened</label>
                <select class="select" id="mv-reason" name="reason" data-decides="pieces">
                    @foreach (['received' => 'New stock arrived (adds)', 'returned' => 'A buyer sent it back, it is fine (adds)', 'damaged' => 'Damaged or lost (takes away)', 'count' => 'I counted: set the number'] as $key => $label)
                        <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
                    @endforeach
                </select></div>
            @if ($several)
            <div class="field"><label class="label" for="mv-place">Where</label><select class="select" id="mv-place" name="place" required data-decides="pieces">@foreach ($places as $place)<option value="{{ $place->id }}" @selected((int) old('place', $places->first()->id) === $place->id)>{{ $place->name }} ({{ number_format($there[$place->id] ?? 0) }})</option>@endforeach</select><p class="hint">“I counted” sets the number of this place only.</p></div>
            @endif
            <div class="field"><label class="label" for="mv-pieces">Pieces</label><input class="input" id="mv-pieces" name="pieces" type="number" min="0" max="{{ \App\Http\Controllers\InventoryController::MAX }}" inputmode="numeric" value="{{ old('pieces') }}" required data-miss="How many pieces?" data-limits="{{ json_encode([['reason', 'received', 1, \App\Http\Controllers\InventoryController::MAX, 'At least 1 piece'], ['reason', 'returned', 1, \App\Http\Controllers\InventoryController::MAX, 'At least 1 piece'], ['reason', 'damaged', 1, max(0, $item->on_hand), $item->on_hand > 0 ? 'You have '.number_format($item->on_hand).'. If that is wrong, choose “I counted” instead' : 'You have none to take away. If that is wrong, choose “I counted” instead']]) }}"></div>
            <div class="field"><label class="label" for="mv-note">Note <span class="opt">(optional)</span></label><input class="input" id="mv-note" name="note" value="{{ old('note') }}" maxlength="300"></div>
            <div class="form-actions"><button class="btn">Save the change</button></div>
        </form>
        @endif
    </section>
@endunless

    <section data-page="sold" class="sheet cal-sheet" style="margin-top:20px">
        <h2>Where it is sold</h2>
        @if ($listings->isEmpty())
            <p class="hint">Nowhere yet. A listing with the SKU {{ $item->sku }} links itself. You can also link one by hand under <a href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Stores &amp; marketplaces</a>.</p>
        @else
        <ul class="cal-list">
            @foreach ($listings as $listing)
                <li class="cal-row">
                    <div class="cal-row__what">
                        <x-open class="cal-row__title" href="{{ route('inventory.channels.show', $listing->channel_id) }}">{{ $listing->channel->name }}</x-open>
                        <span class="hint cal-wrap">{{ $listing->title ?: $listing->sku }}@if ($listing->sku !== '' && $listing->sku !== $item->sku) · {{ $listing->sku }}@endif</span>
                        @if ($listing->error)<span class="error">{{ $listing->error }}</span>@endif
                    </div>
                    <span class="hint">
                        @if ($listing->fulfilled_by_channel) Shipped by {{ $listing->channel->kindLabel() }}, not set by us
                        @elseif ($listing->channel->isByFile()) By file
                        @elseif ($listing->quantity === null) Waiting to be sent
                        @else Shows {{ number_format($listing->quantity) }}@if ($listing->sent_at), sent {{ $listing->sent_at->diffForHumans() }}@endif @endif
                        @if ($changes !== null && $listing->price_minor !== null && ! $listing->channel->isByFile()) · <a href="{{ route('inventory.prices.show', ['channel' => $listing->channel_id, 'show' => 'all', 'q' => $listing->sku]) }}">{{ \App\Support\Money::format($listing->price_minor, $listing->price_currency) }}</a>@endif
                    </span>
                </li>
            @endforeach
        </ul>
        @endif
    </section>

@if ($changes?->isNotEmpty())
<section data-page="prices" class="sheet cal-sheet" style="margin-top:20px">
    <h2>Price changes</h2>
    <ul class="cal-list">
        @foreach ($changes as $change)
            <li class="cal-row"><div class="cal-row__what"><span>{{ $change->label() }}: @if ($change->old_minor !== null)<s class="hint">{{ \App\Support\Money::format($change->old_minor, $change->currency) }}</s> @endif<strong>{{ $change->new_minor === null ? 'no price' : \App\Support\Money::format($change->new_minor, $change->currency) }}</strong></span>@if ($change->what === \App\Models\Inventory\PriceChange::HERE && ($change->user || $change->channel))<span class="hint">{{ $change->channel ? 'from '.$change->channel->name : 'by '.$change->user->name }}</span>@endif</div><span class="hint">{{ $change->happened_at->diffForHumans() }}</span></li>
        @endforeach
    </ul>
</section>
@endif

@if ($item->bundles->isNotEmpty())
<section data-page="bundles" class="sheet cal-sheet" style="margin-top:20px">
    <h2>Part of these bundles</h2>
    <ul class="cal-list">
        @foreach ($item->bundles as $bundle)
            <li class="cal-row"><div class="cal-row__what"><x-open class="cal-row__title" href="{{ route('inventory.items.show', $bundle->id) }}">{{ $bundle->name }}</x-open><span class="hint">{{ $bundle->sku }}@if ($bundle->archived_at) · archived @endif</span></div><span class="hint">{{ number_format($bundle->pivot->pieces) }} in one bundle</span></li>
        @endforeach
    </ul>
</section>
@endif

<section data-page="history" class="sheet cal-sheet" style="margin-top:20px">
    <h2>History</h2>
    @if ($item->is_bundle)<p class="hint">Sales of the bundle stand in the history of its products.</p>@endif
    @if ($movements->isNotEmpty())@include('inventory.partials.movements', ['movements' => $movements])@endif
</section>

<section class="sheet cal-sheet" id="details" data-job="{{ $item->name }}" data-job-note="Name, SKU and rules" data-job-edit @if ($errors->hasAny(['name', 'sku', 'buffer', 'low_at', 'lead_days', 'cost', 'price'])) data-job-open @endif>
    <h2 data-job-hide>Details</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.items.update', $item->id) }}">@csrf @method('PUT')
        @include('inventory.partials.product-fields', ['item' => $item, 'prefix' => 'ed'])
        <div class="form-actions"><button class="btn">Save details</button></div>
    </form>
    <form class="cal-delete" method="POST" action="{{ route('inventory.items.archive', $item->id) }}" @unless ($item->archived_at) data-confirm="Every connected store and marketplace shows it as sold out from now on.{{ $item->bundles->whereNull('archived_at')->isNotEmpty() ? ' So '.($item->bundles->whereNull('archived_at')->count() === 1 ? 'is the bundle ' : 'are the bundles ').$item->bundles->whereNull('archived_at')->pluck('name')->take(3)->implode(', ').'.' : '' }} Its history stays, and you can bring it back." data-confirm-title="Archive {{ $item->name }}?" data-confirm-danger data-confirm-ok-label="Archive product" @endunless>@csrf
        <button class="btn btn--ghost">{{ $item->archived_at ? 'Bring it back' : 'Archive this product' }}</button>
    </form>
    @tool('inventory.bundles')
    @if ($item->is_bundle)
    <form class="cal-delete" method="POST" action="{{ route('inventory.bundles.destroy', $item->id) }}" data-confirm="It gets stock of its own again, starting at 0, so your stores show it as sold out until you count it. Its products stay as they are." data-confirm-title="Is {{ $item->name }} no bundle any more?" data-confirm-danger data-confirm-ok-label="Make it an ordinary product">@csrf @method('DELETE')<button class="btn btn--ghost">Make it an ordinary product</button></form>
    @elseif (! $item->archived_at && $item->bundles->isEmpty())
    <p class="cal-delete"><a class="btn btn--ghost" href="{{ route('inventory.bundles.edit', $item->id) }}">It is a set or a pack of other products</a></p>
    @endif
    @endtool
</section>
@endsection
