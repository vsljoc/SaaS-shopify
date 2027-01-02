@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', $channel->name)
@php
    [$colour, $words] = $channel->state();
    $review = $channel->status === \App\Models\Inventory\Channel::REVIEW;
    $byFile = $channel->isByFile();
    $url = fn (string $to) => route('inventory.channels.show', ['channel' => $channel->id, 'show' => $to]);
@endphp
@section('content')
<div class="page-head">
    <div><p class="crumbs"><a href="{{ route('inventory.channels.index', ['workspace' => $workspace->id]) }}">Stores &amp; marketplaces</a></p><h1>{{ $channel->name }}</h1>
        <p>{{ $channel->kindLabel() }} · <span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span>@if ($channel->setting('location_name')) · stock at {{ $channel->setting('location_name') }}@endif @if ($channel->synced_at && ! $byFile) · checked {{ $channel->synced_at->diffForHumans() }}@endif</p></div>
    <div class="page-head__actions">
        @if ($channel->isSignedIn() && $channel->status === \App\Models\Inventory\Channel::PROBLEM)<a class="btn" href="{{ route('inventory.channels.sign-in.again', $channel->id) }}">{{ $channel->credentials === null ? 'Install it again' : 'Sign in again' }}</a>@endif
        @if (! $byFile && ! $reading)<form method="POST" action="{{ route('inventory.channels.read', $channel->id) }}">@csrf<button class="btn btn--secondary">Read again</button></form>@endif
        @if ($channel->status === \App\Models\Inventory\Channel::ACTIVE)<form method="POST" action="{{ route('inventory.channels.pause', $channel->id) }}" data-confirm="{{ $channel->name }} keeps the numbers it shows now, and its sales are taken off your stock only after you go on." data-confirm-title="Pause {{ $channel->name }}?" data-confirm-ok-label="Pause">@csrf<button class="btn btn--secondary">Pause</button></form>@endif
        @if ($channel->status === \App\Models\Inventory\Channel::PAUSED)<form method="POST" action="{{ route('inventory.channels.resume', $channel->id) }}">@csrf<button class="btn">Go on</button></form>@endif
    </div>
</div>
@include('inventory.partials.nav', ['tab' => 'channels'])

@if ($channel->last_error)<div class="alert alert--{{ $channel->status === 'problem' ? 'bad' : 'warn' }}" role="alert" style="margin-bottom:20px"><x-icon name="alert" /><span>{{ $channel->last_error }} @if ($channel->status === 'problem') Nothing is sent and no orders are read until this is fixed. @elseif ($channel->next_try_at?->isFuture()) We try again {{ $channel->next_try_at->diffForHumans() }}. @endif</span></div>@endif
@if ($reading)<div class="alert alert--info" role="status" data-reload-after="6" style="margin-bottom:20px"><x-icon name="info" /><span>Reading your listings: {{ number_format($counts['all']) }} so far. This page refreshes by itself.</span></div>@endif
@if ($channel->losesSoldOut())
<div class="alert alert--warn" role="alert" style="margin-bottom:20px"><x-icon name="alert" /><div><p style="margin:0 0 10px"><strong>eBay ends your listings when they are sold out.</strong> Their reviews and sales rank would be lost. With eBay's out-of-stock setting they are only hidden and come back with new stock. {{ $review ? 'Switch it on before you start.' : 'Until it is on we send no 0 to eBay.' }}</p>
    <form method="POST" action="{{ route('inventory.channels.keep-sold-out', $channel->id) }}" data-confirm="This changes your selling preferences at eBay, for all your fixed-price listings. You can switch it off there again." data-confirm-title="Switch on eBay's out-of-stock setting?" data-confirm-ok-label="Switch it on">@csrf<button class="btn btn--secondary btn--sm">Switch it on at eBay</button></form></div></div>
@endif
@if (! $byFile && $channel->setting('elsewhere'))<div class="alert alert--warn" role="note" style="margin-bottom:20px"><x-icon name="alert" /><span>{{ number_format($channel->setting('elsewhere')) }} {{ \Illuminate\Support\Str::plural('item', $channel->setting('elsewhere')) }} also {{ $channel->setting('elsewhere') === 1 ? 'has' : 'have' }} stock at another {{ $channel->kindLabel() }} warehouse. We set only {{ $channel->setting('location_name') ?: 'one of them' }}, so set the other ones to 0 there, or more is offered than you have.</span></div>@endif
@if ($byFile && $twins->contains(fn ($c) => $c->isActive()))<div class="alert alert--warn" role="note" style="margin-bottom:20px"><x-icon name="alert" /><span>{{ $twins->pluck('name')->join(', ', ' and ') }} is connected directly now. Is it the same {{ $channel->kindLabel() }} account? Then disconnect this one: its orders come in by themselves.</span></div>
@elseif ($byFile && $direct && $twins->isEmpty() && $market['by'] === 'signin')<div class="alert" role="note" style="margin-bottom:20px"><x-icon name="info" /><span>{{ $channel->kindLabel() }} can be connected directly now, without files. <a class="link" href="{{ route('inventory.channels.create', ['kind' => $channel->kind, 'workspace' => $workspace->id]) }}" data-job-link data-job-size="small">Connect it directly</a></span></div>@endif

<x-pages :of="array_filter(['start' => 'Compare, then start', 'files' => 'Stock and order files', 'listings' => 'Listings', 'prices' => app(\App\Services\ToolSwitches::class)->on('inventory.prices') ? 'Prices' : null, 'ships-from' => $places->count() > 1 ? 'Ships from' : null, 'connection' => 'Connection'])" />
@if ($review && ! $reading && $channel->listings_read_at)
<section data-page="start" class="sheet cal-sheet">
    <h2>Compare, then start</h2>
    <p>{{ number_format($counts['all'] - $counts['unlinked']) }} of {{ number_format($counts['all']) }} listings belong to a product of yours. @if ($counts['differ']) In {{ number_format($counts['differ']) }} of them the numbers differ (listed below). @else All their numbers agree. @endif Nothing is sent before you start.</p>
    @if (! $byFile && $twins->isNotEmpty())<p class="inv-foot"><strong>You also keep {{ $twins->pluck('name')->join(', ', ' and ') }} by file.</strong> If it is the same account, upload its last order file now, start here, and then disconnect it.</p>@endif
    <form class="inv-form" method="POST" action="{{ route('inventory.channels.start', $channel->id) }}" style="margin-top:16px" data-confirm="From now on every sale and every change is carried over between your stock and {{ $channel->name }}. You can pause it at any time." data-confirm-title="Start {{ $channel->name }}?" data-confirm-ok-label="Start">@csrf
        @if ($counts['differ'])
        <fieldset class="inv-choice"><legend class="label" style="margin-bottom:10px">Where they differ, whose numbers are right?</legend>
            <label class="check"><input type="radio" name="side" value="ours" @checked(old('side', 'ours') === 'ours')><span>My stock here<span class="hint">{{ $channel->name }} gets these numbers.</span></span></label>
            <label class="check"><input type="radio" name="side" value="theirs" @checked(old('side') === 'theirs')><span>{{ $channel->name }}<span class="hint">Your stock here takes its numbers, and so do your other channels.</span></span></label>
        </fieldset>
        @else
        <input type="hidden" name="side" value="ours">
        @endif
        <div class="form-actions"><button class="btn" @disabled($channel->losesSoldOut())>Start {{ $channel->name }}</button>@if ($channel->losesSoldOut())<span class="hint">Switch on eBay's out-of-stock setting first (above).</span>@endif</div>
    </form>
</section>
@endif

@if ($byFile && $channel->isActive())
<div data-page="files" class="inv-two" style="margin-bottom:20px">
    <section class="sheet cal-sheet">
        <h2>Send your stock</h2>
        <form class="inv-form" method="POST" action="{{ route('inventory.channels.stock-sheet', $channel->id) }}" enctype="multipart/form-data">@csrf
            <div class="field"><label class="label" for="f-sheet">Their stock sheet</label><input class="input" type="file" id="f-sheet" name="file" accept=".xlsx,.xlsm,.csv,.txt,.tsv,text/csv" required data-max-kb="8192" data-miss="Choose the sheet you downloaded" data-wrong="Choose an Excel (.xlsx) or CSV file. An older .xls has to be saved as .xlsx in Excel first"><p class="hint">Excel or CSV, as they gave it to you. You get the same sheet back with your numbers in its stock column. Everything else stays as it was.</p></div>
            <details><summary class="hint" style="cursor:pointer">Its columns have unusual names?</summary>
                <div class="field-row" style="margin-top:12px"><div class="field"><label class="label" for="f-sku">SKU column</label><input class="input" id="f-sku" name="sku_column" maxlength="100"></div><div class="field"><label class="label" for="f-stock">Stock column</label><input class="input" id="f-stock" name="stock_column" maxlength="100"></div></div>
            </details>
            <div class="form-actions"><button class="btn" data-no-pending>Fill in my stock</button><a class="btn btn--ghost" href="{{ route('inventory.channels.stock-file', ['channel' => $channel->id, 'as' => 'xlsx']) }}">Or a simple list of all products</a></div>
        </form>
    </section>
    <section class="sheet cal-sheet">
        <h2>Take in their orders</h2>
        <form class="inv-form" method="POST" action="{{ route('inventory.channels.order-file', $channel->id) }}" enctype="multipart/form-data">@csrf
            <div class="field"><label class="label" for="f-orders">Their order file</label><input class="input" type="file" id="f-orders" name="file" accept=".xlsx,.xlsm,.csv,.txt,.tsv,text/csv" required data-max-kb="8192" data-miss="Choose the order file you downloaded" data-wrong="Choose an Excel (.xlsx) or CSV file. An older .xls has to be saved as .xlsx in Excel first"><p class="hint">Excel or CSV. Needs an order number, SKU and quantity. The same file twice counts once. Orders from before {{ $channel->counting_from?->local()->format('j M Y, H:i') }} are kept but not taken off your stock.</p></div>
            <div class="form-actions"><button class="btn">Read orders</button>@if ($channel->orders_checked_at)<span class="hint">Last file {{ $channel->orders_checked_at->diffForHumans() }}</span>@endif</div>
        </form>
    </section>
</div>
@endif

@if ($counts['all'] > 0)
<section data-page="listings" class="sheet cal-sheet">
    <div class="cal-head"><h2>Listings</h2>
        @if ($counts['unlinked'] && ! $reading)<form method="POST" action="{{ route('inventory.channels.listings.add', $channel->id) }}" data-confirm="They join your stock with the number {{ $channel->name }} shows. Link the ones you already have first, or you get them twice." data-confirm-title="Add {{ number_format($counts['unlinked']) }} {{ \Illuminate\Support\Str::plural('listing', $counts['unlinked']) }} as new products?" data-confirm-ok-label="Add them">@csrf<button class="btn btn--secondary btn--sm">Add all {{ number_format($counts['unlinked']) }} unlinked as products</button></form>@endif
    </div>
    <nav class="inv-pills" aria-label="Show">
        @foreach (['all' => 'All', 'differ' => $review ? 'Numbers differ' : 'Being updated', 'unlinked' => 'Not linked', 'errors' => 'With a problem'] as $key => $label)
            @continue($key !== 'all' && $key !== $show && ($counts[$key] === 0 || ($byFile && $key === 'differ')))
            <a href="{{ $url($key) }}" @if ($show === $key) aria-current="true" @endif>{{ $label }} <span>{{ number_format($counts[$key]) }}</span></a>
        @endforeach
    </nav>
    <form method="GET" class="inv-filters" role="search" aria-label="Find a listing" data-filters><input type="hidden" name="show" value="{{ $show }}">
        <div class="field"><label class="sr-only" for="ls-q">Search</label><input class="input" type="search" id="ls-q" name="q" value="{{ $q }}" maxlength="100" placeholder="Name or SKU"></div><button class="btn btn--secondary">Search</button>
    </form>
    @if ($skus->isNotEmpty())<datalist id="inv-skus">@foreach ($skus as $s)<option value="{{ $s->sku }}">{{ $s->name }}</option>@endforeach</datalist>@endif
    @if ($listings->isEmpty())
        <p class="cal-empty">Nothing here.</p>
    @else
    <table class="table table--stack inv-table">
        <caption class="sr-only">Listings on {{ $channel->name }}</caption>
        <thead><tr><th scope="col">On {{ $channel->name }}</th>@unless ($byFile)<th scope="col" class="r">Shows</th>@endunless<th scope="col" class="r">You offer</th><th scope="col" class="r">Your product</th></tr></thead>
        <tbody>
        @foreach ($listings as $l)
            <tr>
                <td><div class="id-cell"><div><strong>{{ $l->title ?: $l->sku }}</strong><span>{{ $l->sku ?: 'No SKU' }}</span>@if ($l->error)<span class="error">{{ $l->error }}</span>@endif</div></div></td>
                @unless ($byFile)<td class="r" data-label="Shows">{{ $l->quantity === null ? ($review ? 'Not tracked' : 'Sending') : number_format($l->quantity) }}</td>@endunless
                <td class="r" data-label="You offer">{{ $l->fulfilled_by_channel ? '—' : ($l->item ? number_format($l->item->available()) : '—') }}</td>
                <td class="r" data-label="Your product">
                    @if ($l->fulfilled_by_channel)
                        <span class="hint">Shipped by {{ $channel->kindLabel() }}: we leave its stock alone</span>
                    @elseif ($l->item)
                        <div class="inv-link"><x-open href="{{ route('inventory.items.show', $l->item_id) }}">{{ $l->item->name }}</x-open>
                            <form method="POST" action="{{ route('inventory.channels.listings.link', [$channel->id, $l->id]) }}" data-confirm="{{ $channel->name }} keeps the number it shows, and its sales no longer change your stock." data-confirm-title="Unlink this listing?" data-confirm-danger data-confirm-ok-label="Unlink">@csrf<input type="hidden" name="do" value="unlink"><button class="btn btn--ghost btn--sm">Unlink<span class="sr-only"> {{ $l->title }}</span></button></form></div>
                    @else
                        <div class="inv-link">
                            <form method="POST" action="{{ route('inventory.channels.listings.link', [$channel->id, $l->id]) }}">@csrf<input type="hidden" name="do" value="link"><input class="input" name="sku" list="inv-skus" maxlength="100" placeholder="SKU of your product" aria-label="SKU of your product for {{ $l->title ?: $l->sku }}" required data-miss="Which product is it?" autocomplete="off"><button class="btn btn--secondary btn--sm">Link</button></form>
                            <form method="POST" action="{{ route('inventory.channels.listings.link', [$channel->id, $l->id]) }}">@csrf<input type="hidden" name="do" value="new"><button class="btn btn--ghost btn--sm">Add as new<span class="sr-only"> {{ $l->title }}</span></button></form>
                        </div>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @include('inventory.partials.pages', ['rows' => $listings])
    @endif
</section>
@elseif (! $reading && $channel->listings_read_at)
    <p class="cal-empty">{{ $channel->isSite() ? 'This store has no products of your own yet. Products you add there appear here by themselves.' : 'We found no listings in this account.' }}</p>
@endif

@tool('inventory.prices')
@if ($counts['all'] > 0)
@php([$priceColour, $priceWords] = $channel->priceState())
<section data-page="prices" class="sheet cal-sheet" id="prices">
    <div class="cal-head"><h2>Prices</h2><a class="btn btn--secondary btn--sm" href="{{ route('inventory.prices.show', $channel->id) }}">{{ $channel->price_rule === null ? 'Set up' : 'Open prices' }}</a></div>
    <p><span @class(['badge', 'badge--'.$priceColour => $priceColour])>{{ $priceWords }}</span> {{ $channel->price_rule === null ? $channel->name.' keeps the prices it has. It can follow yours, for example with 12% on top.' : \App\Services\Inventory\PriceRule::of($channel)->words(\App\Services\Inventory\PriceBook::currency($channel)).'.' }}</p>
</section>
@endif
@endtool
@if ($places->count() > 1)
<section data-page="ships-from" class="sheet cal-sheet" id="ships-from">
    <h2>Ships from</h2>
    <form class="inv-filters" style="margin-bottom:0" method="POST" action="{{ route('inventory.channels.place', $channel->id) }}">@csrf @method('PUT')
        <div class="field"><label class="sr-only" for="ch-place">Place</label><select class="select" id="ch-place" name="place">@foreach ($places as $place)<option value="{{ $place->id }}" @selected($place->id === ($channel->place_id ?? $places->first()->id))>{{ $place->name }}</option>@endforeach</select></div>
        <button class="btn btn--secondary">Save</button>
    </form>
    <p class="hint inv-foot">Sales at {{ $channel->name }} are taken from this place first, and from your others when it has none left. The number it shows is still your total.</p>
</section>
@endif

<div data-page="connection" class="inv-connection">
@if ($channel->isSignedIn())
@if ($channel->credentials !== null)<div class="cal-hook__actions"><a class="btn btn--secondary" href="{{ route('inventory.channels.sign-in.again', $channel->id) }}">Sign in at {{ $channel->kindLabel() }} again</a></div>@endif
@isset($market['notice'])<p class="hint inv-foot">{{ $market['notice'] }}</p>@endisset
@elseif (! $channel->isSite() && ! $byFile)
<div class="cal-hook__actions"><a class="btn btn--secondary" href="#keys">Change the keys</a></div>
@if ($toApp)<p class="hint inv-foot">{{ $channel->kindLabel() }} has an app for this now, so you need no keys any more. <a class="link" href="{{ route('inventory.channels.create', ['kind' => $channel->kind, 'workspace' => $workspace->id]) }}" data-job-link data-job-size="small">Install it on this store</a>, and everything here goes on as it is.</p>@endif
<section id="keys" data-job="Change the keys" data-job-note="Of the same {{ $channel->kindLabel() }} account" @if ($errors->hasAny(array_keys($market['fields']))) data-job-open @endif>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.channels.keys', $channel->id) }}" autocomplete="off">@csrf @method('PUT')
        @include('inventory.partials.keys', ['saved' => array_intersect_key($channel->credentials ?? [], array_filter($market['fields'], fn ($f) => $f['type'] !== 'password'))])
        <div class="form-actions"><button class="btn">Save keys</button></div>
    </form>
</section>
@endif

<form class="cal-delete" method="POST" action="{{ route('inventory.channels.destroy', $channel->id) }}" data-confirm="It keeps the stock it shows now, and its sales no longer change yours. Your products, its past sales and the history stay. To use it again you connect it anew." data-confirm-title="Disconnect {{ $channel->name }}?" data-confirm-danger data-confirm-ok-label="Disconnect">@csrf @method('DELETE')
    <button class="btn btn--danger">Disconnect {{ $channel->name }}</button>
</form>
</div>
@endsection
