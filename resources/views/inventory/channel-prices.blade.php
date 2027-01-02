@extends('layouts.admin', ['nav' => 'inventory'])
@section('title', 'Prices at '.$channel->name)
@php
    use App\Services\Inventory\PriceBook;
    use App\Services\Inventory\PriceRule;
    use App\Services\Inventory\Prices;
    [$colour, $words] = $channel->priceState();
    $byFile = $channel->isByFile();
    $ruled = $channel->price_rule !== null;
    $on = $channel->prices_on_at !== null;
    $money = fn (?int $minor, ?string $in) => \App\Support\Money::format($minor, $in ?? 'INR');
    $url = fn (string $to) => route('inventory.prices.show', ['channel' => $channel->id, 'show' => $to]);
    $many = fn (int $n, string $word) => number_format($n).' '.\Illuminate\Support\Str::plural($word, $n);
@endphp
@section('content')
<div class="page-head">
    <div><p class="crumbs"><a href="{{ route('inventory.prices', ['workspace' => $workspace->id]) }}">Prices</a></p><h1>Prices at {{ $channel->name }}</h1>
        <p>{{ $channel->kindLabel() }} · <span @class(['badge', 'badge--'.$colour => $colour])>{{ $words }}</span>@if (! $byFile && ! $channel->isSite() && $channel->listings_read_at) · read {{ $channel->listings_read_at->diffForHumans() }}@endif</p></div>
    <div class="page-head__actions">
        @if (! $byFile && ! $reading)<form method="POST" action="{{ route('inventory.prices.read', $channel->id) }}">@csrf<button class="btn btn--secondary">Read again</button></form>@endif
        @if ($on)<form method="POST" action="{{ route('inventory.prices.stop', $channel->id) }}" data-confirm="{{ $channel->name }} keeps the prices it shows now. Its stock goes on as before, and your rule stays for later." data-confirm-title="Stop sending prices to {{ $channel->name }}?" data-confirm-ok-label="Stop sending">@csrf<button class="btn btn--secondary">Stop sending</button></form>@endif
    </div>
</div>
@include('inventory.partials.nav', ['tab' => 'prices'])

@if ($channel->price_error)<div class="alert alert--warn" role="alert" style="margin-bottom:20px"><x-icon name="alert" /><div><p style="margin:0 0 10px">{{ $channel->price_error }} Its stock is not touched by this. @if ($channel->price_next_try_at?->isFuture()) We try again {{ $channel->price_next_try_at->diffForHumans() }}. @endif</p>
    <form method="POST" action="{{ route('inventory.prices.again', $channel->id) }}">@csrf<button class="btn btn--secondary btn--sm">Try again now</button></form></div></div>
@elseif ($on && $channel->price_next_try_at?->isFuture())<div class="alert alert--info" role="status" style="margin-bottom:20px"><x-icon name="info" /><span>{{ $channel->kindLabel() }} wanted a break. The other prices go out {{ $channel->price_next_try_at->diffForHumans() }}.</span></div>@endif
@if ($reading)<div class="alert alert--info" role="status" data-reload-after="6" style="margin-bottom:20px"><x-icon name="info" /><span>Reading the prices at {{ $channel->name }}. This page refreshes by itself.</span></div>@endif
@if ($ruled && ! $byFile && ! $channel->isActive())<div class="alert alert--warn" role="note" style="margin-bottom:20px"><x-icon name="alert" /><span>Prices are sent after the stock, and the stock of {{ $channel->name }} is not running. <a class="link" href="{{ route('inventory.channels.show', $channel->id) }}">{{ $channel->status === \App\Models\Inventory\Channel::REVIEW ? 'Start it' : 'Look at it' }}</a> first.</span></div>@endif

<section class="sheet cal-sheet">
    <div class="cal-head"><h2>Its rule</h2><a class="btn {{ $ruled ? 'btn--secondary btn--sm' : '' }}" href="#rule">{{ $ruled ? 'Change the rule' : 'Give it a rule' }}</a></div>
    @if ($ruled)
        <p><strong>{{ $rule->words($currency) }}.</strong>
        @foreach ($pairs as [$from, $to]) @if ($rate = $rule->rates[PriceRule::pair($from, $to)] ?? null) 1 {{ $to }} is {{ rtrim(rtrim(number_format($rate, 6, '.', ''), '0'), '.') }} {{ $from }}.@endif @endforeach
        {{ $byFile ? 'Prices below your cost are marked in the list.' : ($rule->belowCost ? 'Prices below your cost are allowed.' : 'Prices below your cost wait for your yes.') }}</p>
    @else
        <p>{{ $channel->name }} keeps the prices it has. With a rule it follows yours: the same price, or for example 12% more to cover its fees.</p>
    @endif
    @if ($note)<p class="hint inv-foot">{{ $channel->setting('by_app') === true && $channel->kind === 'shopify' ? 'The price before a sale stays as it is.' : $note }}</p>@endif
</section>

@if ($missing && ! $reading)
<div class="alert" role="note" style="margin:20px 0"><x-icon name="info" /><div><p style="margin:0 0 10px"><strong>{{ $many($missing, 'product') }} {{ $missing === 1 ? 'has' : 'have' }} no price here yet, but one at {{ $channel->name }}.</strong> Take {{ $missing === 1 ? 'it' : 'them' }} over{{ $rule->isPlain() ? '' : ', with the rule taken off again' }}. {{ $ruled && $rule->round !== PriceRule::EXACT ? 'Prices there stay, unless your rule rounds them to another ending.' : 'Nothing changes there.' }}</p>
    <form method="POST" action="{{ route('inventory.prices.take', $channel->id) }}" data-confirm="They become your prices here. Your other channels that send prices follow them, each with its own rule." data-confirm-title="Take over {{ $many($missing, 'price') }} from {{ $channel->name }}?" data-confirm-ok-label="Take over">@csrf<button class="btn btn--secondary btn--sm">Take over {{ $many($missing, 'price') }}</button></form></div></div>
@endif

@if ($ruled && ! $byFile && ! $on && $channel->isActive() && ! $reading)
<section class="sheet cal-sheet" id="start">
    <h2>Compare, then start</h2>
    @if (! $fresh)
        <p>The prices we know are from {{ $channel->listings_read_at?->diffForHumans() ?? 'before' }}. Read them again first, so you compare with what buyers see now.</p>
        <form class="inv-form" method="POST" action="{{ route('inventory.prices.read', $channel->id) }}">@csrf<div class="form-actions"><button class="btn">Read the prices</button></div></form>
    @else
        <p>@if ($counts['change'])<strong>{{ $many($counts['change'], 'price') }} will change</strong> at {{ $channel->name }}@if ($show === 'change') (listed below)@else: <a class="link" href="{{ $url('change') }}">see {{ $counts['change'] === 1 ? 'it' : 'them' }}</a>@endif. @else Nothing changes now: {{ $channel->name }} shows your prices already. @endif
            @if ($counts['check']) {{ number_format($counts['check']) }} {{ $counts['check'] === 1 ? 'needs' : 'need' }} a look from you first and {{ $counts['check'] === 1 ? 'stays as it is' : 'stay as they are' }} until then. @endif
            @if ($counts['none']) {{ $many($counts['none'], 'product') }} without a price here {{ $counts['none'] === 1 ? 'stays' : 'stay' }} as {{ $counts['none'] === 1 ? 'it is' : 'they are' }}. @endif
            Nothing is sent before you start.</p>
        <form class="inv-form" method="POST" action="{{ route('inventory.prices.start', $channel->id) }}" data-confirm="{{ $counts['change'] ? 'Buyers at '.$channel->name.' see '.($counts['change'] === 1 ? 'a new price' : number_format($counts['change']).' new prices').' within minutes. ' : '' }}From then on every price you change here is sent there too. You can stop at any time; prices that were sent stay." data-confirm-title="Send your prices to {{ $channel->name }}?" data-confirm-ok-label="Start">@csrf
            <input type="hidden" name="seen" value="{{ $mark }}">
            <div class="form-actions"><button class="btn">{{ $counts['change'] ? 'Send '.$many($counts['change'], 'price').' and start' : 'Start' }}</button></div>
        </form>
    @endif
</section>
@endif

@if ($byFile)
@if ($ruled)
<section class="sheet cal-sheet">
    <h2>Send your prices</h2>
    <form class="inv-form" method="POST" action="{{ route('inventory.prices.sheet', $channel->id) }}" enctype="multipart/form-data">@csrf
        <div class="field"><label class="label" for="p-sheet">Their price or stock sheet</label><input class="input" type="file" id="p-sheet" name="file" accept=".xlsx,.xlsm,.csv,.txt,.tsv,text/csv" required data-max-kb="8192" data-miss="Choose the sheet you downloaded" data-wrong="Choose an Excel (.xlsx) or CSV file. An older .xls has to be saved as .xlsx in Excel first"><p class="hint">Excel or CSV, as they gave it to you. You get the same sheet back with your prices in its price column. Products without a price here, and everything else, stay as they were.</p></div>
        <details><summary class="hint" style="cursor:pointer">Its columns have unusual names?</summary>
            <div class="field-row" style="margin-top:12px"><div class="field"><label class="label" for="p-sku">SKU column</label><input class="input" id="p-sku" name="sku_column" maxlength="100"></div><div class="field"><label class="label" for="p-price">Price column</label><input class="input" id="p-price" name="price_column" maxlength="100"></div></div>
        </details>
        <div class="form-actions"><button class="btn" data-no-pending>Fill in my prices</button><a class="btn btn--ghost" href="{{ route('inventory.prices.file', ['channel' => $channel->id, 'as' => 'xlsx']) }}">Or a simple price list</a></div>
    </form>
</section>
<section class="sheet cal-sheet" style="margin-top:20px">
    <h2>Your prices there</h2>
    <form method="GET" class="inv-filters" role="search" aria-label="Find a product" data-filters><div class="field"><label class="sr-only" for="pf-q">Search</label><input class="input" type="search" id="pf-q" name="q" value="{{ $q }}" maxlength="100" placeholder="Name or SKU"></div><button class="btn btn--secondary">Search</button></form>
    @if ($items->isEmpty())<p class="cal-empty">No product matches.</p>@else
    <table class="table table--stack inv-table">
        <caption class="sr-only">Your products and their prices at {{ $channel->name }}</caption>
        <thead><tr><th scope="col">Product</th><th scope="col" class="r">Costs you</th><th scope="col" class="r">Your price</th><th scope="col" class="r">At {{ $channel->name }}</th></tr></thead>
        <tbody>
        @foreach ($items as $item)
            @php
                $there = Prices::there($channel, $item);
                $cost = $item->costMinor();
            @endphp
            <tr><td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $item->id) }}">{{ $item->name }}</x-open><span>{{ $item->sku }}</span></div></div></td>
                <td class="r" data-label="Costs you">{{ $cost === null ? '—' : $money($cost, $item->currency) }}</td>
                <td class="r" data-label="Your price">{{ $item->price_minor === null ? 'None yet' : $money($item->price_minor, $item->currency) }}</td>
                <td class="r" data-label="At {{ $channel->name }}"><strong>{{ $there === null ? '—' : $money($there, $currency) }}</strong>@if ($there !== null && $cost !== null && $there < $rule->convert($cost, $item->currency, $currency))<div class="error">Below your cost</div>@endif</td></tr>
        @endforeach
        </tbody>
    </table>
    @include('inventory.partials.pages', ['rows' => $items])
    @endif
</section>
@endif
@elseif ($counts['all'] > 0)
<section class="sheet cal-sheet" style="margin-top:20px">
    <div class="cal-head"><h2>Listings</h2>
        @if ($ruled && $show === 'check' && $agreeable)<form method="POST" action="{{ route('inventory.prices.agree', $channel->id) }}" data-confirm="You say yes to {{ $agreeable === 1 ? 'one unusual price' : number_format($agreeable).' unusual prices' }}, exactly as listed. {{ $on ? 'They are sent within minutes.' : 'They are sent once you start.' }}" data-confirm-title="Are all of them right?" data-confirm-ok-label="Yes, all right">@csrf<input type="hidden" name="seen" value="{{ $agreeMark }}"><button class="btn btn--secondary btn--sm">Yes to all {{ number_format($agreeable) }}</button></form>@endif
    </div>
    @if ($ruled)
    <nav class="inv-pills" aria-label="Show">
        @foreach (['all' => 'All', 'change' => $on ? 'Being sent' : 'Will change', 'check' => 'To check', 'refused' => 'Not accepted', 'none' => 'No price here', 'alone' => 'Own price or left alone'] as $key => $label)
            @continue($key !== 'all' && $key !== $show && $counts[$key] === 0)
            <a href="{{ $url($key) }}" @if ($show === $key) aria-current="true" @endif>{{ $label }} <span>{{ number_format($counts[$key]) }}</span></a>
        @endforeach
    </nav>
    @endif
    <form method="GET" class="inv-filters" role="search" aria-label="Find a listing" data-filters><input type="hidden" name="show" value="{{ $show }}"><div class="field"><label class="sr-only" for="pl-q">Search</label><input class="input" type="search" id="pl-q" name="q" value="{{ $q }}" maxlength="100" placeholder="Name or SKU"></div><button class="btn btn--secondary">Search</button></form>
    @if ($listings->isEmpty())
        <p class="cal-empty">Nothing here.</p>
    @else
    <table class="table table--stack inv-table">
        <caption class="sr-only">Prices at {{ $channel->name }}</caption>
        <thead><tr><th scope="col">Listing</th><th scope="col" class="r">Your price</th><th scope="col" class="r">Shown there</th>@if ($ruled)<th scope="col" class="r">New price</th><th scope="col">What to do</th>@endif</tr></thead>
        <tbody>
        @foreach ($listings as $l)
            @php
                $in = PriceBook::currency($channel, $l);
                $target = $l->price_target_minor;
                $hold = $l->price_hold;
                $moves = $target !== null && $target !== $l->price_minor;
                $percent = $moves && $l->price_minor ? round(($target / $l->price_minor - 1) * 100) : null;
                $how = $l->price_kept ? Prices::KEEP : ($l->own_price_minor !== null ? Prices::OWN : Prices::FOLLOW);
                $cost = $l->item?->costMinor();
                $least = $cost === null ? null : $rule->convert($cost, $l->item->currency, $in);
                $whole = PriceRule::wholeOnly($channel->kind, $in);
                $named = $l->title ?: $l->sku;
            @endphp
            <tr>
                <td><div class="id-cell"><div><x-open href="{{ route('inventory.items.show', $l->item_id) }}">{{ $named }}</x-open><span>{{ $l->sku ?: 'No SKU' }}@if ($cost !== null) · costs you {{ $money($cost, $l->item->currency) }}@endif</span>@if ($l->price_error)<span class="error">{{ $l->price_error }}</span>@endif</div></div></td>
                <td class="r" data-label="Your price">{{ $l->item?->price_minor === null ? '—' : $money($l->item->price_minor, $l->item->currency) }}</td>
                <td class="r" data-label="Shown there">{{ $l->price_minor === null ? '—' : $money($l->price_minor, $in) }}@if (($l->meta['sale'] ?? 0) > 0)<div class="hint">on sale for {{ $money((int) $l->meta['sale'], $in) }}</div>@endif @if (($l->meta['mrp'] ?? 0) > 0)<div class="hint">MRP {{ $money((int) $l->meta['mrp'], $in) }}</div>@endif</td>
                @if ($ruled)
                <td class="r" data-label="New price">@if ($target === null)—@elseif (! $moves)<span class="hint">stays</span>@else<strong>{{ $money($target, $in) }}</strong>@if ($percent !== null && $percent != 0)<div class="hint">{{ $percent > 0 ? '+' : '−' }}{{ number_format(abs($percent)) }}%</div>@endif @endif</td>
                <td data-label="What to do">
                    <div class="inv-do">
                    @if ($hold !== null)<span class="inv-do__why"><span @class(['badge', 'badge--warn' => in_array($hold, PriceBook::TO_CHECK, true)])>{{ PriceBook::HOLDS[$hold][0] }}</span> <span class="hint">{{ PriceBook::HOLDS[$hold][1] }}</span></span>
                    @elseif ($how === Prices::OWN)<span class="badge">Own price</span>@endif
                    @if ($hold !== null && PriceBook::HOLDS[$hold][2])<form method="POST" action="{{ route('inventory.prices.listing', [$channel->id, $l->id]) }}">@csrf<input type="hidden" name="do" value="agree"><input type="hidden" name="seen" value="{{ $target }}"><button class="btn btn--secondary btn--sm">Yes, {{ $money($target, $in) }} is right<span class="sr-only"> for {{ $named }}</span></button></form>@endif
                    @if ($hold !== 'several')<a class="btn btn--ghost btn--sm" href="#own-{{ $l->id }}">{{ $how === Prices::FOLLOW ? 'Make an exception' : 'Change' }}<span class="sr-only"> for {{ $named }}</span></a>@endif
                    </div>
                </td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>
    @include('inventory.partials.pages', ['rows' => $listings])
    @if ($ruled)
    @foreach ($listings as $l)
        @continue($l->price_hold === 'several')
        @php
            $in = PriceBook::currency($channel, $l);
            $how = old('for') == $l->id ? old('do') : ($l->price_kept ? Prices::KEEP : ($l->own_price_minor !== null ? Prices::OWN : Prices::FOLLOW));
            $cost = $l->item?->costMinor();
            $least = $cost === null ? null : $rule->convert($cost, $l->item->currency, $in);
            $whole = PriceRule::wholeOnly($channel->kind, $in);
            $mrp = (int) ($l->meta['mrp'] ?? 0);
            $named = $l->title ?: $l->sku;
        @endphp
        <section id="own-{{ $l->id }}" data-job="An exception" data-job-note="{{ $named }} at {{ $channel->name }}" data-job-edit @if (old('for') == $l->id && $errors->hasAny(['do', 'price'])) data-job-open @endif>
            <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.prices.listing', [$channel->id, $l->id]) }}">@csrf<input type="hidden" name="for" value="{{ $l->id }}">
                <fieldset class="inv-choice"><legend class="label" style="margin-bottom:10px">Its price at {{ $channel->name }}</legend>
                    <label class="check"><input type="radio" name="do" value="follow" @checked($how === Prices::FOLLOW)><span>Follows the rule<span class="hint">{{ $rule->words($currency) }}.</span></span></label>
                    <label class="check"><input type="radio" name="do" value="own" @checked($how === Prices::OWN)><span>Has a price of its own<span class="hint">It stays until you change it here, whatever your price is.</span></span></label>
                    <label class="check"><input type="radio" name="do" value="keep" @checked($how === Prices::KEEP)><span>Is left alone<span class="hint">You set it at {{ $channel->kindLabel() === 'Your store' ? 'the store' : $channel->kindLabel() }} yourself. We never change it.</span></span></label>
                </fieldset>
                <div class="field" data-when="do=own" data-when-only><label class="label" for="own-{{ $l->id }}-price">Price, in {{ $in }}</label><input class="input" id="own-{{ $l->id }}-price" name="price" type="number" min="{{ $whole ? 1 : '0.01' }}" max="{{ $mrp > 0 ? $mrp / 100 : 100000000 }}" step="{{ $whole ? 1 : '0.01' }}" inputmode="decimal" value="{{ old('for') == $l->id ? old('price') : (($l->own_price_minor ?? $l->price_minor) === null ? '' : ($l->own_price_minor ?? $l->price_minor) / 100) }}" required data-miss="Write the price it should have" @if ($least) data-warn-under="{{ round($least / 100, 2) }}" data-warn="Less than it costs you. It waits for your yes." @endif>@if ($mrp > 0)<p class="hint">At most its MRP there, {{ $money($mrp, $in) }}.</p>@endif</div>
                <div class="form-actions"><button class="btn">Save</button></div>
            </form>
        </section>
    @endforeach
    @endif
    @endif
</section>
@elseif (! $reading)
    <p class="cal-empty">No listing of {{ $channel->name }} belongs to a product of yours yet. <a href="{{ route('inventory.channels.show', $channel->id) }}">Link them first</a>.</p>
@endif

<section id="rule" data-job="The rule for {{ $channel->name }}" data-job-note="How its prices come from yours" data-job-edit data-then="{{ $byFile ? 'The price list follows the new rule' : ($on ? 'Sending prices stops|You compare the new prices and start again' : 'You compare the new prices|Nothing is sent before you start') }}" @if ($errors->hasAny(['percent', 'fixed', 'round', 'currency', 'rates.*'])) data-job-open @endif>
    <form class="inv-form inv-cost" method="POST" action="{{ route('inventory.prices.rule', $channel->id) }}">@csrf @method('PUT')
        @if ($byFile)
        <div class="field"><label class="label" for="ru-currency">It sells in</label><select class="select" id="ru-currency" name="currency" data-decides="{{ implode(' ', array_map(fn ($x) => 'rates['.$x[0].'_'.$x[1].']', $rates)) }}">@foreach (Prices::CURRENCIES as $c)<option value="{{ $c }}" @selected(old('currency', $currency) === $c)>{{ $c }}</option>@endforeach</select></div>
        @endif
        <div class="field-row">
            <div class="field"><label class="label" for="ru-percent">Percent on top <span class="opt">(optional)</span></label><input class="input" id="ru-percent" name="percent" type="number" min="-90" max="1000" step="0.01" value="{{ old('percent', $ruled && $rule->percent != 0 ? $rule->percent : '') }}" placeholder="0"><p class="hint">12 makes it 12% more, −5 makes it 5% less.</p></div>
            <div class="field"><label class="label" for="ru-fixed">Fixed amount on top <span class="opt">(optional)</span></label><input class="input" id="ru-fixed" name="fixed" type="number" min="-1000000" max="1000000" step="0.01" value="{{ old('fixed', $ruled && $rule->fixedMinor !== 0 ? $rule->fixedMinor / 100 : '') }}" placeholder="0"><p class="hint">{{ $byFile ? 'In its own money' : 'In '.$currency }}. For a fee on each sale, or postage.</p></div>
        </div>
        <div class="field"><label class="label" for="ru-round">Then round it</label><select class="select" id="ru-round" name="round">@foreach (PriceRule::ROUND as $key => [$label, $example])<option value="{{ $key }}" @selected(old('round', $rule->round) === $key)>{{ $label }}: {{ $example }}</option>@endforeach</select><p class="hint">The examples are for a price of 412.40.{{ $channel->kind === 'flipkart' ? ' Flipkart always gets whole rupees.' : '' }}</p></div>
        @foreach ($rates as [$from, $to, $when])
        <div class="field" @if ($when) data-when="{{ $when }}" data-when-only @endif><label class="label" for="ru-{{ $from }}-{{ $to }}">How many {{ $from }} is 1 {{ $to }} worth?</label><input class="input" id="ru-{{ $from }}-{{ $to }}" name="rates[{{ $from }}_{{ $to }}]" type="number" min="0.000001" max="1000000" step="any" inputmode="decimal" value="{{ old('rates.'.$from.'_'.$to, $rule->rates[PriceRule::pair($from, $to)] ?? '') }}" required data-miss="Write how much one {{ $to }} is worth"><p class="hint">Your products are priced in {{ $from }}. We use the rate you write here and never change it by ourselves.</p></div>
        @endforeach
        @if (! $byFile)<label class="check"><input type="checkbox" name="below_cost" value="1" @checked((bool) old('below_cost', $rule->belowCost))><span>Allow prices below my cost<span class="hint">Otherwise such a price waits until you say yes to it.</span></span></label>@endif
        <div class="form-actions"><button class="btn">Save the rule</button></div>
    </form>
</section>
@endsection
