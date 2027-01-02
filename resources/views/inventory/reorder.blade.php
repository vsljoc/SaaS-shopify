@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'When to order again')
@use('App\Services\Inventory\Days')
@use('App\Services\Inventory\ReorderReport')
@use('App\Support\Money')
@use('Illuminate\Support\Str')
@php
    $base = array_filter(['workspace' => $workspace->id, 'days' => (int) $filters['days'] === 30 ? null : $filters['days'], 'q' => $filters['q']]);
    $time = ReorderReport::BASES[(int) $filters['days']];
    $today = Days::today();
    $day = static fn (\Carbon\CarbonImmutable $d): string => $d->equalTo($today) ? 'Today' : ($d->equalTo($today->addDay()) ? 'Tomorrow' : $d->format($d->year === $today->year ? 'j M' : 'j M Y'));
    $rate = static fn (float $a): string => $a >= 10 ? number_format($a, 0) : ($a >= 0.1 ? number_format($a, 1) : '1 in '.number_format(1 / $a, 0).' days');
@endphp
@section('content')
<div class="page-head"><div><h1>Inventory</h1><p>What runs out, and when to order it again so your shops never show “sold out”.</p></div>@if (array_sum($counts))<a class="btn btn--secondary" href="#times">Delivery times</a>@endif</div>
@include('inventory.partials.nav', ['tab' => 'reorder'])

@if (array_sum($counts) === 0)
    <div class="empty">
        <h2>{{ $archived ? 'All your products are archived' : 'No products yet' }}</h2>
        <p>{{ $archived ? 'Archived products are offered nowhere, so there is nothing to order.' : 'Connect a store and its products and stock come in by themselves. After a week of sales this page tells you what to order, how many and by when.' }}</p>
        <a class="btn" href="{{ route($archived ? 'inventory.stock' : 'inventory.channels.index', ['workspace' => $workspace->id]) }}">{{ $archived ? 'Go to your stock' : 'Connect a store or marketplace' }}</a>
    </div>
@else
<form method="GET" class="inv-filters" role="search" aria-label="Choose what to show" data-filters>
    <input type="hidden" name="workspace" value="{{ $workspace->id }}">@if ($filters['show'])<input type="hidden" name="show" value="{{ $filters['show'] }}">@endif
    <div class="field field--short"><label class="label" for="re-days">Worked out from</label><select class="select" id="re-days" name="days">@foreach (ReorderReport::BASES as $key => $label)<option value="{{ $key }}" @selected((int) $filters['days'] === $key)>{{ Str::ucfirst(Str::after($label, 'the ')) }}</option>@endforeach</select></div>
    <div class="field"><label class="label" for="re-q">Find a product</label><input class="input" type="search" id="re-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Name or SKU"></div>
    <button class="btn btn--secondary">Search</button>
    @if ($rows->total())@include('inventory.partials.downloads', ['to' => 'inventory.reorder.export', 'with' => ['show' => $show] + $base])@endif
</form>

<section class="cal-stats" aria-label="At a glance">
    <div class="sheet cal-stat"><span>Order now</span><strong>{{ number_format($urgent) }}</strong><small>{{ $urgent ? 'Sold out, or gone before new stock arrives' : 'Nothing is late' }}</small></div>
    <div class="sheet cal-stat"><span>Order in the next {{ ReorderReport::SOON_DAYS }} days</span><strong>{{ number_format($soon) }}</strong><small>{{ $soon ? 'Still enough for a few days' : 'Nothing coming up' }}</small></div>
    <div class="sheet cal-stat"><span>What that costs you</span><strong>{{ $cost ?? ($uncosted ? 'Not known' : '–') }}</strong><small>{{ $uncosted ? number_format($uncosted).' '.Str::plural('product', $uncosted).' without a cost price' : 'For everything on the list' }}</small></div>
    <div class="sheet cal-stat"><span>Money in what does not sell</span><strong>{{ $stuck ?? ($stuckUncosted ? 'Not known' : '–') }}</strong><small>{{ $stuckUncosted ? number_format($stuckUncosted).' '.Str::plural('product', $stuckUncosted).' without a cost price' : ($counts['still'] ? number_format($counts['still']).' '.Str::plural('product', $counts['still']).', no sale in '.$time : ($counts['unknown'] ? 'None found so far' : 'Everything in stock sells')) }}</small></div>
</section>

<nav class="inv-pills" aria-label="Show">
    @foreach (['order' => 'To order', 'coming' => 'On its way', 'enough' => 'Enough', 'still' => 'Not selling', 'unknown' => 'Too early to say'] as $key => $label)
        @continue($key !== $show && $counts[$key] === 0)
        <a href="{{ route('inventory.reorder', ['show' => $key] + $base) }}" @if ($show === $key) aria-current="true" @endif>{{ $label }} <span>{{ number_format($counts[$key]) }}</span></a>
    @endforeach
</nav>

@if ($rows->isEmpty())
    <p class="cal-empty">{{ $filters['q'] ? 'No product matches.' : ($show === 'order' ? 'Nothing to order. Everything that sells has enough stock.' : 'No products here.') }}</p>
@elseif (in_array($show, ['order', 'coming', 'enough'], true))
@php($buy = $show === 'order' && app(\App\Services\ToolSwitches::class)->on('inventory.purchases'))
@if ($buy)
<form class="inv-buy" id="to-buy" method="GET" action="{{ route('inventory.purchases.create') }}"><input type="hidden" name="workspace" value="{{ $workspace->id }}">
    <button class="btn">Make a purchase order</button><span class="hint">Tick what you order from one supplier. The numbers below are filled in for you.</span></form>
@endif
<table class="table table--stack inv-table" data-short="Find a product">
    <caption class="sr-only">{{ $show === 'order' ? 'Products to order again, most urgent first' : ($show === 'coming' ? 'Products that run low, but more is on its way' : 'Products with enough stock, the first to run out on top') }}</caption>
    <thead><tr>@if ($buy)<th scope="col" class="inv-tick"><span class="sr-only">Order it</span></th>@endif<th scope="col">Product</th><th scope="col">State</th><th scope="col" class="r">Offered now</th><th scope="col" class="r">Sold a day</th><th scope="col" class="r">Runs out</th><th scope="col" class="r">{{ $show === 'coming' ? 'More arrives' : 'Order by' }}</th>@if ($show === 'order')<th scope="col" class="r">How many</th>@endif</tr></thead>
    <tbody>
    @foreach ($rows as $row)
        @php([$colour, $words] = ReorderReport::LABELS[$row->state])
        <tr>
            @if ($buy)<td class="inv-tick"><label class="check"><input type="checkbox" name="products[]" value="{{ $row->id }}" form="to-buy"><span class="sr-only">Order {{ $row->name }}</span></label></td>@endif
            <td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $row->id) }}">{{ $row->name }}</x-open><span>{{ $row->sku }}</span></div></div></td>
            <td data-label="State"><span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span></td>
            <td class="r" data-label="Offered now">{{ number_format($row->offered) }}@if ($row->on_hand < 0)<div class="hint">{{ number_format(-$row->on_hand) }} owed to buyers</div>@endif @if ($row->coming)<div class="hint">+{{ number_format($row->coming) }} on the way</div>@endif</td>
            <td class="r" data-label="Sold a day">@if ($row->a_day === null)<span class="hint">{{ $row->why }}</span>@else{{ $rate($row->a_day) }}<div class="hint">{{ $row->why ?: number_format($row->sold).' in '.$filters['days'].' days' }}</div>@endif</td>
            <td class="r" data-label="Runs out">@if ($row->runs_out === null)–@elseif ($row->lasts === 0){{ $row->offered ? 'Today' : 'Already out' }}@elseif ($row->lasts > 365)In more than a year @else{{ $day($row->runs_out) }}<div class="hint">in {{ $row->lasts }} {{ Str::plural('day', $row->lasts) }}</div>@endif</td>
            @if ($show === 'coming')<td class="r" data-label="More arrives">{{ $row->arrives ? $day($row->arrives) : 'Not known' }}@if ($row->runs_out && $row->arrives?->greaterThan($row->runs_out))<div class="hint">{{ $row->offered ? 'Runs out before that' : 'Sold out until then' }}</div>@endif</td>@else
            <td class="r" data-label="Order by">@if ($row->order_by === null)–@elseif ($row->order_by->lessThanOrEqualTo($today))<strong>Now</strong>@elseif ($row->lasts > 365)–@else{{ $day($row->order_by) }}@endif @if ($row->order_by)<div class="hint">{{ $row->lead }} {{ Str::plural('day', $row->lead) }} to arrive</div>@endif</td>@endif
            @if ($show === 'order')<td class="r" data-label="How many">@if ($row->quantity === null)<span class="hint">You decide</span>@else<strong>{{ number_format($row->quantity) }}</strong>@if ($row->cost_minor !== null)<div class="hint">{{ Money::format($row->quantity * $row->cost_minor, $row->currency) }}</div>@endif @endif</td>@endif
        </tr>
    @endforeach
    </tbody>
</table>
@elseif ($show === 'still')
<table class="table table--stack inv-table" data-short="Find a product">
    <caption class="sr-only">Products in stock that nobody bought in {{ $time }}</caption>
    <thead><tr><th scope="col">Product</th><th scope="col" class="r">You have</th><th scope="col" class="r">Last sold</th><th scope="col" class="r">Money in it</th></tr></thead>
    <tbody>
    @foreach ($rows as $row)
        <tr>
            <td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $row->id) }}">{{ $row->name }}</x-open><span>{{ $row->sku }}</span></div></div></td>
            <td class="r" data-label="You have">{{ number_format($row->on_hand) }}<div class="hint">{{ $row->why }}</div></td>
            <td class="r" data-label="Last sold">@isset($last[$row->id]){{ $last[$row->id]->format('j M Y') }}@else<span class="hint">Never, as far as we know</span>@endisset</td>
            <td class="r" data-label="Money in it">@if ($row->cost_minor === null)@include('inventory.partials.cost', ['id' => $row->id, 'name' => $row->name, 'currency' => $row->currency])@else{{ Money::format($row->on_hand * $row->cost_minor, $row->currency) }}@endif</td>
        </tr>
    @endforeach
    </tbody>
</table>
@else
<table class="table table--stack inv-table" data-short="Find a product">
    <caption class="sr-only">Products without an estimate yet</caption>
    <thead><tr><th scope="col">Product</th><th scope="col" class="r">Offered now</th><th scope="col">Why there is no estimate</th></tr></thead>
    <tbody>
    @foreach ($rows as $row)
        <tr>
            <td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $row->id) }}">{{ $row->name }}</x-open><span>{{ $row->sku }}</span></div></div></td>
            <td class="r" data-label="Offered now">{{ number_format($row->offered) }}</td>
            <td data-label="Why">{{ $row->why }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@endif
@include('inventory.partials.pages', ['rows' => $rows])

<section class="sheet cal-sheet inv-times" id="times" data-job="Delivery times" data-job-note="For all your products" data-then="Every date on this page changes with it|Products with their own delivery time keep it" @if ($errors->hasAny(['lead_days', 'cover_days'])) data-job-open @endif>
    <h2 data-job-hide>Delivery times</h2>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.reorder.times', ['workspace' => $workspace->id]) }}">@csrf @method('PUT')
        <div class="field"><label class="label" for="re-lead">Days until new stock arrives</label><input class="input" id="re-lead" name="lead_days" type="number" min="1" max="{{ ReorderReport::MAX_DAYS }}" inputmode="numeric" value="{{ old('lead_days', $times['lead_days']) }}" required data-miss="How many days does a delivery take?" data-warn-over="90" data-warn="That is more than three months. Most products would have to be ordered now."><p class="hint">From the day you order until you can sell it. A product that takes longer can have its own number on its page.</p></div>
        <div class="field"><label class="label" for="re-cover">Days one order should last</label><input class="input" id="re-cover" name="cover_days" type="number" min="1" max="{{ ReorderReport::MAX_DAYS }}" inputmode="numeric" value="{{ old('cover_days', $times['cover_days']) }}" required data-miss="How long should an order last?" data-warn-over="180" data-warn="That is half a year of stock in one order."><p class="hint">How many pieces we suggest depends on this.</p></div>
        <div class="form-actions"><button class="btn">Save</button></div>
    </form>
</section>

<details class="inv-more inv-how"><summary>How these dates are worked out</summary>
    <ul>
        <li>Sold a day is what was sold in {{ $time }}, divided by the days the product could be bought. Days without stock are left out, so a product that was sold out does not look slow.</li>
        <li>It runs out when what you offer now is sold at that pace. Pieces you keep back are not counted as offered.</li>
        <li>Order by is that day, less the days a delivery takes.</li>
        <li>The number to order lasts {{ $times['cover_days'] }} days, less what is still there when it arrives and less what is on its way already.</li>
        <li>A bundle is never ordered. What it sells counts for the products it is made of.</li>
        <li>A product with less than {{ ReorderReport::ENOUGH_DAYS }} days to go by gets no estimate. A sale, a festival or a new season is not foreseen: look at the numbers before you order.</li>
    </ul>
</details>
@endif
@endsection
