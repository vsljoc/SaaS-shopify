{{--
    Store admin: shipping charges, delivery area and estimate (design/notes/PAYMENTS.md §1, §5).
    Designs: design/pages/admin-shipping.html, admin-shipping--studio.html.
    Needs: $tenant, $shipping (the `shipping` settings document with defaults filled, money in paise),
    $platform (Studio's rate card, money in paise), $states (Indian states and union territories).
    Posts PUT to the page's own address. Rupee fields accept ₹ and commas; weight slabs and state
    extras post as rates[slabs][i][…] and rates[state_extra][i][…]; a row left empty is ignored.
--}}
@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'shipping'])
@use('App\Support\Money')
@section('title', 'Shipping · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    $shipping = is_array($shipping ?? null) ? $shipping : [];
    $platform = is_array($platform ?? null) ? $platform : [];
    $rates = is_array($shipping['rates'] ?? null) ? $shipping['rates'] : [];
    $hasOld = session()->hasOldInput();

    // Paise to the rupee text an input shows: 9900 → "99", 9950 → "99.50", null → "".
    $rupees = function ($minor): string {
        if ($minor === null || $minor === '') {
            return '';
        }
        $minor = (int) $minor;

        return $minor % 100 === 0 ? (string) intdiv($minor, 100) : number_format($minor / 100, 2, '.', '');
    };
    $value = fn (string $key, $saved) => $hasOld ? (string) old($key, '') : (string) $saved;
    $describe = fn (string $id, string $key, ?string $hint = null): string => trim(($errors->has($key) ? $id.'-err ' : '').($hint ?? ''));

    $mode = $value('mode', $shipping['mode'] ?? 'own') ?: 'own';
    $rateType = $value('rates.type', $rates['type'] ?? 'flat') ?: 'flat';
    $originState = $value('origin_state', $shipping['origin_state'] ?? '');
    $pinMode = $value('pincodes.mode', $shipping['pincodes']['mode'] ?? 'all') ?: 'all';
    $pinList = $hasOld ? (string) old('pincodes.list', '') : implode("\n", (array) ($shipping['pincodes']['list'] ?? []));

    // Repeatable rows: what was posted (or saved), without rows left empty, plus one empty row.
    $rows = function (string $key, array $saved, array $fields) use ($hasOld): array {
        $list = $hasOld ? (array) old($key, []) : $saved;
        $kept = [];
        foreach ($list as $i => $row) {
            $row = is_array($row) ? $row : [];
            $filled = array_filter($fields, fn ($f) => trim((string) ($row[$f] ?? '')) !== '');
            if ($filled !== []) {
                $kept[(int) $i] = $row;
            }
        }
        $next = $kept === [] ? 0 : max(array_keys($kept)) + 1;
        $kept[$next] = array_fill_keys($fields, '');

        return $kept;
    };
    $slabs = $rows('rates.slabs', array_map(fn ($s) => [
        'up_to_grams' => (string) ($s['up_to_grams'] ?? ''),
        'price' => $rupees($s['minor'] ?? null),
    ], (array) ($rates['slabs'] ?? [])), ['up_to_grams', 'price']);
    $stateExtras = $rows('rates.state_extra', array_map(fn ($s) => [
        'state' => (string) ($s['state'] ?? ''),
        'price' => $rupees($s['minor'] ?? null),
    ], (array) ($rates['state_extra'] ?? [])), ['state', 'price']);

    // $states may be a list of names or name => label; keep a saved value that is not in it.
    $stateList = [];
    foreach ((array) ($states ?? []) as $key => $label) {
        $stateList[is_string($key) ? $key : (string) $label] = (string) $label;
    }
    $stateOptions = function (?string $selected, string $placeholder) use ($stateList): string {
        $html = '<option value="">'.e($placeholder).'</option>';
        if (filled($selected) && ! array_key_exists($selected, $stateList)) {
            $html .= '<option value="'.e($selected).'" selected>'.e($selected).'</option>';
        }
        foreach ($stateList as $v => $label) {
            $html .= '<option value="'.e($v).'"'.($v === $selected ? ' selected' : '').'>'.e($label).'</option>';
        }

        return $html;
    };

    // Studio's card, read-only here.
    $card = fn (string $key) => $platform[$key] ?? null;
    $within = filled($originState) ? 'Within '.$originState : 'Within your state';
    $cardMoney = fn ($minor) => $minor === null ? null : Money::format((int) $minor);

    // Error summary: each message links to its field.
    $fieldFor = function (string $key): array {
        if (preg_match('/^rates\.slabs\.(\d+)\.(up_to_grams|price)$/', $key, $m)) {
            return ['slab-'.$m[1].'-'.($m[2] === 'price' ? 'price' : 'up'), 'Weight slab '.($m[1] + 1).($m[2] === 'price' ? ', price' : ', up to')];
        }
        if (preg_match('/^rates\.state_extra\.(\d+)\.(state|price)$/', $key, $m)) {
            return ['sx-'.$m[1].'-'.$m[2], 'State extra '.($m[1] + 1).($m[2] === 'price' ? ', extra charge' : ', state')];
        }

        return match ($key) {
            'mode' => ['mode-own', 'Who delivers'],
            'origin_state' => ['origin_state', 'Ships from, state'],
            'origin_pincode' => ['origin_pincode', 'Ships from, PIN code'],
            'rates.type' => ['rates-type-flat', 'Charge'],
            'rates.flat' => ['rates-flat', 'Flat rate per order'],
            'rates.slabs' => ['slab-0-up', 'Weight slabs'],
            'rates.extra_per_500g' => ['rates-extra', 'Each extra 500 g'],
            'rates.free_over' => ['rates-free', 'Free shipping over'],
            'rates.state_extra' => ['sx-0-state', 'Extra by state'],
            'eta' => ['eta', 'Delivery estimate'],
            'pincodes.mode' => ['pincodes-mode-all', 'Deliver to'],
            'pincodes.list' => ['pincodes-list', 'PIN codes'],
            default => [null, null],
        };
    };
    $trash = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 7h16M10 7V4h4v3M6 7l1 13h10l1-13"/></svg>';

    // Overview: what is saved now, one line for each small page.
    $own = ($shipping['mode'] ?? 'own') !== 'platform';
    $from = trim(($shipping['origin_state'] ?? '').' '.($shipping['origin_pincode'] ?? ''));
    $slabCount = count((array) ($rates['slabs'] ?? []));
    $extraCount = count((array) ($rates['state_extra'] ?? []));
    $pinCount = count((array) ($shipping['pincodes']['list'] ?? []));
    $charge = match (true) {
        ! $own => 'Studio’s rates',
        ($rates['type'] ?? 'flat') === 'weight' => 'By weight, '.$slabCount.' '.($slabCount === 1 ? 'slab' : 'slabs'),
        (int) ($rates['flat_minor'] ?? 0) === 0 => 'Free for every order',
        default => Money::format((int) $rates['flat_minor']).' an order',
    };
    $overview = [
        ['who', 'Who delivers', $own ? 'My own shipping' : 'Studio shipping', 'ok', 'Set'],
        ['from', 'Ships from', $from !== '' ? $from : 'Not entered', $from !== '' ? 'ok' : 'open', $from !== '' ? 'Set' : 'To do'],
        ['charges', 'Charges', $charge.($own && filled($rates['free_over_minor'] ?? null) ? ', free over '.Money::format((int) $rates['free_over_minor']) : ''), 'ok', 'Set'],
        ['extra', 'Extra by state', $own && $extraCount > 0 ? $extraCount.' '.($extraCount === 1 ? 'state' : 'states') : 'None', 'free', 'Optional'],
        ['area', 'Delivery area and time', match ($shipping['pincodes']['mode'] ?? 'all') { 'only' => 'Only '.$pinCount.' PIN codes', 'except' => 'All of India except '.$pinCount.' PIN codes', default => 'All of India' }.(filled($shipping['eta'] ?? null) ? ', '.$shipping['eta'] : ''), 'ok', 'Set'],
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Shipping</h1>
            <p>What shoppers pay for delivery on <span class="nowrap">{{ $tenant->platform_host }}</span>, where you deliver and how long it takes.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="errors-summary" role="alert" tabindex="-1" id="errors" style="margin-bottom:24px">
            <p><strong>Shipping was not saved. Fix {{ count($errors->keys()) === 1 ? 'this field' : count($errors->keys()).' fields' }}.</strong></p>
            <ul>
                @foreach ($errors->keys() as $key)
                    @php
                        [$target, $label] = $fieldFor($key);
                    @endphp
                    <li>@if ($target)<a href="#{{ $target }}">{{ $label }}</a>: @endif{{ $errors->first($key) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-pages label="Shipping settings" :of="['overview' => 'Overview', 'who' => 'Who delivers', 'from' => 'Ships from', 'charges' => 'Charges', 'extra' => 'Extra by state', 'area' => 'Delivery area and time']" />
    <section data-page="overview" id="overview" aria-label="Overview"><x-overview :rows="$overview" /></section>

    <form class="ship-form" method="POST" action="{{ route('admin.shipping-settings', $tenant->id) }}" data-dirty-guard novalidate>
        @csrf @method('PUT')
        <div class="settings">
            <section class="settings__row" aria-labelledby="mode-h" data-page="who" id="who">
                <div class="settings__label">
                    <h2 id="mode-h">Who delivers</h2>
                    <p>Studio shipping uses Studio's rates and Studio arranges the courier. With your own shipping you send parcels with your courier and set the charges.</p>
                </div>
                <div class="settings__panel">
                    <fieldset class="field ship-mode" @error('mode') aria-describedby="mode-err" @enderror>
                        <legend class="sr-only">Who delivers</legend>
                        <div class="choice-grid choice-grid--2">
                            <label class="choice choice--radio"><input type="radio" id="mode-platform" name="mode" value="platform" @checked($mode === 'platform')><span class="choice__title">Studio shipping</span><span class="choice__text">Studio's rate card. Studio books a courier for every order and adds the tracking number.</span>@if ($card('within_state_minor') !== null && $card('rest_of_india_minor') !== null)<span class="ship-mode__rates">{{ $cardMoney($card('within_state_minor')) }} {{ filled($originState) ? 'within '.$originState : 'within your state' }}, {{ $cardMoney($card('rest_of_india_minor')) }} to the rest of India</span>@endif</label>
                            <label class="choice choice--radio"><input type="radio" id="mode-own" name="mode" value="own" @checked($mode !== 'platform')><span class="choice__title">My own shipping</span><span class="choice__text">Your courier and your rates, set below. You add the tracking number when you ship.</span></label>
                        </div>
                        @error('mode')<p class="error" id="mode-err">{{ $message }}</p>@enderror
                    </fieldset>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="origin-h" data-page="from" id="from">
                <div class="settings__label">
                    <h2 id="origin-h">Ships from</h2>
                    <p>Where parcels start. Studio shipping charges the within-state rate for orders to this state.</p>
                </div>
                <div class="settings__panel">
                    <div class="field-row">
                        <div class="field">
                            <label class="label" for="origin_state">State</label>
                            <select class="select" id="origin_state" name="origin_state" data-need-if="mode=platform" data-miss="Studio shipping needs the state you ship from" autocomplete="address-level1" @error('origin_state') aria-invalid="true" aria-describedby="origin_state-err" @enderror>{!! $stateOptions($originState, 'Choose a state') !!}</select>
                            @error('origin_state')<p class="error" id="origin_state-err">{{ $message }}</p>@enderror
                        </div>
                        <div class="field">
                            <label class="label" for="origin_pincode">PIN code</label>
                            <input class="input" id="origin_pincode" name="origin_pincode" type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" data-wrong="A PIN code has six digits" autocomplete="postal-code" value="{{ $value('origin_pincode', $shipping['origin_pincode'] ?? '') }}" aria-describedby="{{ $describe('origin_pincode', 'origin_pincode', 'origin_pincode-hint') }}" @error('origin_pincode') aria-invalid="true" @enderror>
                            @error('origin_pincode')<p class="error" id="origin_pincode-err">{{ $message }}</p>@enderror
                            <p class="hint" id="origin_pincode-hint">Six digits.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="settings__row ship-studio" aria-labelledby="studio-h" data-page="charges">
                <div class="settings__label">
                    <h2 id="studio-h">Studio rates</h2>
                    <p>Set by Studio for every store on Studio shipping. Shoppers see the charge at checkout before they pay.</p>
                </div>
                <div class="settings__panel">
                    <dl class="rate-card">
                        @foreach ([
                            [$within, $card('within_state_minor'), ' an order'],
                            ['Rest of India', $card('rest_of_india_minor'), ' an order'],
                            ['Each extra 500 g over the first 500 g', $card('extra_per_500g_minor'), ''],
                            ['Free shipping over', $card('free_over_minor'), ''],
                            ['Cash on delivery fee', $card('cod_fee_minor'), ''],
                        ] as [$label, $minor, $suffix])
                            <div><dt>{{ $label }}</dt><dd>@if ($minor === null)<span class="dash">—</span>@else{{ $cardMoney($minor) }}{{ $suffix }}@endif</dd></div>
                        @endforeach
                        <div><dt>Delivery estimate</dt><dd>@if (filled($card('eta'))){{ $card('eta') }}@else<span class="dash">—</span>@endif</dd></div>
                    </dl>
                    <p class="hint">Orders to an address in your own state pay the within-state rate.</p>
                </div>
            </section>

            <section class="settings__row ship-own" aria-labelledby="rate-h" data-page="charges" id="charges">
                <div class="settings__label">
                    <h2 id="rate-h">Shipping charge</h2>
                    <p>One price for every order, or a price by parcel weight. Order weight is the total of the products' shipping weights; a product without a weight counts as 500 g.</p>
                </div>
                <div class="settings__panel">
                    <fieldset class="field" @error('rates.type') aria-describedby="rates-type-err" @enderror>
                        <legend class="label">Charge</legend>
                        <div class="seg-radio">
                            <label><input type="radio" id="rates-type-flat" name="rates[type]" value="flat" @checked($rateType !== 'weight')><span>Flat rate</span></label>
                            <label><input type="radio" id="rates-type-weight" name="rates[type]" value="weight" @checked($rateType === 'weight')><span>By weight</span></label>
                        </div>
                        @error('rates.type')<p class="error" id="rates-type-err">{{ $message }}</p>@enderror
                    </fieldset>

                    <div class="field ship-flat" data-when="rates[type]=flat" style="margin-top:18px">
                        <label class="label" for="rates-flat">Flat rate per order</label>
                        <div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="rates-flat" name="rates[flat]" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write rupees, like 99" type="text" inputmode="decimal" autocomplete="off" value="{{ $value('rates.flat', $rupees($rates['flat_minor'] ?? null)) }}" aria-describedby="{{ $describe('rates-flat', 'rates.flat', 'rates-flat-hint') }}" @error('rates.flat') aria-invalid="true" @enderror></div>
                        @error('rates.flat')<p class="error" id="rates-flat-err">{{ $message }}</p>@enderror
                        <p class="hint" id="rates-flat-hint">Charged once per order, whatever it weighs.</p>
                    </div>

                    <div class="ship-sub ship-weight" data-when="rates[type]=weight">
                        <span class="label" id="slabs-label">Weight slabs</span>
                        <p class="hint" id="slabs-hint">Each slab covers parcels up to its weight. Clear a row to remove it.</p>
                        @error('rates.slabs')<p class="error" role="alert" style="margin-bottom:10px">{{ $message }}</p>@enderror
                        <div class="rep" data-rep="rates[slabs]" data-rep-prefix="slab" data-rep-noun="weight slab" role="group" aria-labelledby="slabs-label" aria-describedby="slabs-hint">
                            <div class="rep__head" aria-hidden="true"><span>Up to</span><span>Price</span><span></span></div>
                            @foreach ($slabs as $i => $slab)
                                @php
                                    $gKey = 'rates.slabs.'.$i.'.up_to_grams';
                                    $pKey = 'rates.slabs.'.$i.'.price';
                                @endphp
                                <div class="rep__row" data-rep-row>
                                    <div class="rep__cell">
                                        <label class="sr-only" for="slab-{{ $i }}-up">Weight slab <span data-rep-n>{{ $loop->iteration }}</span>: up to, in grams</label>
                                        <div class="input-affix"><input class="input" id="slab-{{ $i }}-up" name="rates[slabs][{{ $i }}][up_to_grams]" data-row-full data-no-twice pattern="[1-9][0-9]{0,4}|100000" data-miss="Up to which weight?" data-wrong="Grams, from 1 to 100000" type="text" inputmode="numeric" autocomplete="off" value="{{ $slab['up_to_grams'] ?? '' }}" @if ($errors->has($gKey)) aria-invalid="true" aria-describedby="slab-{{ $i }}-up-err" @endif><span class="affix">g</span></div>
                                        @if ($errors->has($gKey))<p class="error" id="slab-{{ $i }}-up-err">{{ $errors->first($gKey) }}</p>@endif
                                    </div>
                                    <div class="rep__cell">
                                        <label class="sr-only" for="slab-{{ $i }}-price">Weight slab <span data-rep-n>{{ $loop->iteration }}</span>: price in rupees</label>
                                        <div class="input-affix"><span class="affix" aria-hidden="true">₹</span><input class="input" id="slab-{{ $i }}-price" name="rates[slabs][{{ $i }}][price]" data-row-full pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-miss="Which price?" data-wrong="Write rupees, like 99" type="text" inputmode="decimal" autocomplete="off" value="{{ $slab['price'] ?? '' }}" @if ($errors->has($pKey)) aria-invalid="true" aria-describedby="slab-{{ $i }}-price-err" @endif></div>
                                        @if ($errors->has($pKey))<p class="error" id="slab-{{ $i }}-price-err">{{ $errors->first($pKey) }}</p>@endif
                                    </div>
                                    <button class="rep__del" type="button" data-rep-del hidden aria-label="Remove weight slab {{ $loop->iteration }}">{!! $trash !!}</button>
                                </div>
                            @endforeach
                            <button class="btn btn--secondary btn--sm rep__add" type="button" data-rep-add hidden><x-icon name="plus" />Add a weight slab</button>
                        </div>
                        <div class="field" style="margin-top:18px">
                            <label class="label" for="rates-extra">Each extra 500 g above the last slab</label>
                            <div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="rates-extra" name="rates[extra_per_500g]" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write rupees, like 40" type="text" inputmode="decimal" autocomplete="off" value="{{ $value('rates.extra_per_500g', $rupees($rates['extra_per_500g_minor'] ?? null)) }}" aria-describedby="{{ $describe('rates-extra', 'rates.extra_per_500g', 'rates-extra-hint') }}" @error('rates.extra_per_500g') aria-invalid="true" @enderror></div>
                            @error('rates.extra_per_500g')<p class="error" id="rates-extra-err">{{ $message }}</p>@enderror
                            <p class="hint" id="rates-extra-hint">Per started 500 g over the heaviest slab.</p>
                        </div>
                    </div>

                    <div class="field ship-sub">
                        <label class="label" for="rates-free">Free shipping on orders over <span class="opt">(optional)</span></label>
                        <div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="rates-free" name="rates[free_over]" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write rupees, like 1,499" type="text" inputmode="decimal" autocomplete="off" value="{{ $value('rates.free_over', $rupees($rates['free_over_minor'] ?? null)) }}" aria-describedby="{{ $describe('rates-free', 'rates.free_over', 'rates-free-hint') }}" @error('rates.free_over') aria-invalid="true" @enderror></div>
                        @error('rates.free_over')<p class="error" id="rates-free-err">{{ $message }}</p>@enderror
                        <p class="hint" id="rates-free-hint">Compared with the order before shipping. Leave empty to always charge shipping.</p>
                    </div>
                </div>
            </section>

            <div class="empty ship-studio" data-page="extra"><h2>Not used with Studio shipping</h2><p>Studio charges one rate within your state and one for the rest of India.</p><a class="btn btn--secondary" href="#charges">See Studio’s rates</a></div>
            <section class="settings__row ship-own" aria-labelledby="sx-h" data-page="extra" id="extra">
                <div class="settings__label">
                    <h2 id="sx-h">Extra by state</h2>
                    <p>Added on top of the charge for addresses in these states, for example where couriers charge more. Clear a row to remove it.</p>
                </div>
                <div class="settings__panel">
                    @error('rates.state_extra')<p class="error" role="alert" style="margin-bottom:10px">{{ $message }}</p>@enderror
                    <div class="rep rep--states" data-rep="rates[state_extra]" data-rep-prefix="sx" data-rep-noun="state extra" role="group" aria-labelledby="sx-h">
                        <div class="rep__head" aria-hidden="true"><span>State</span><span>Extra</span><span></span></div>
                        @foreach ($stateExtras as $i => $extra)
                            @php
                                $sKey = 'rates.state_extra.'.$i.'.state';
                                $pKey = 'rates.state_extra.'.$i.'.price';
                            @endphp
                            <div class="rep__row" data-rep-row>
                                <div class="rep__cell">
                                    <label class="sr-only" for="sx-{{ $i }}-state">State extra <span data-rep-n>{{ $loop->iteration }}</span>: state</label>
                                    <select class="select" id="sx-{{ $i }}-state" name="rates[state_extra][{{ $i }}][state]" data-row-full data-no-twice data-miss="Which state?" @if ($errors->has($sKey)) aria-invalid="true" aria-describedby="sx-{{ $i }}-state-err" @endif>{!! $stateOptions((string) ($extra['state'] ?? ''), 'Choose a state') !!}</select>
                                    @if ($errors->has($sKey))<p class="error" id="sx-{{ $i }}-state-err">{{ $errors->first($sKey) }}</p>@endif
                                </div>
                                <div class="rep__cell">
                                    <label class="sr-only" for="sx-{{ $i }}-price">State extra <span data-rep-n>{{ $loop->iteration }}</span>: extra charge in rupees</label>
                                    <div class="input-affix"><span class="affix" aria-hidden="true">₹</span><input class="input" id="sx-{{ $i }}-price" name="rates[state_extra][{{ $i }}][price]" data-row-full pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-miss="How much extra?" data-wrong="Write rupees, like 60" type="text" inputmode="decimal" autocomplete="off" value="{{ $extra['price'] ?? '' }}" @if ($errors->has($pKey)) aria-invalid="true" aria-describedby="sx-{{ $i }}-price-err" @endif></div>
                                    @if ($errors->has($pKey))<p class="error" id="sx-{{ $i }}-price-err">{{ $errors->first($pKey) }}</p>@endif
                                </div>
                                <button class="rep__del" type="button" data-rep-del hidden aria-label="Remove state extra {{ $loop->iteration }}">{!! $trash !!}</button>
                            </div>
                        @endforeach
                        <button class="btn btn--secondary btn--sm rep__add" type="button" data-rep-add hidden><x-icon name="plus" />Add a state</button>
                    </div>
                </div>
            </section>

            <section class="settings__row ship-own" aria-labelledby="eta-h" data-page="area">
                <div class="settings__label">
                    <h2 id="eta-h">Delivery estimate</h2>
                    <p>Shown at checkout and on the shopper's order page.</p>
                </div>
                <div class="settings__panel">
                    <div class="field">
                        <label class="label" for="eta">Estimate <span class="opt">(optional)</span></label>
                        <input class="input" id="eta" name="eta" type="text" maxlength="60" value="{{ $value('eta', $shipping['eta'] ?? '') }}" placeholder="3–6 working days" aria-describedby="{{ $describe('eta', 'eta', 'eta-hint') }}" @error('eta') aria-invalid="true" @enderror style="max-width:320px">
                        @error('eta')<p class="error" id="eta-err">{{ $message }}</p>@enderror
                        <p class="hint" id="eta-hint">For example: 3–6 working days. Up to 60 characters.</p>
                    </div>
                </div>
            </section>

            <section class="settings__row" aria-labelledby="pin-h" data-page="area" id="area">
                <div class="settings__label">
                    <h2 id="pin-h">Where you deliver</h2>
                    <p>Shoppers outside this area see "We don't deliver to this PIN code yet" at checkout and can't place the order.</p>
                </div>
                <div class="settings__panel">
                    <fieldset class="field" @error('pincodes.mode') aria-describedby="pincodes-mode-err" @enderror>
                        <legend class="label">Deliver to</legend>
                        <div class="choice-grid">
                            <label class="choice choice--radio"><input type="radio" id="pincodes-mode-all" name="pincodes[mode]" value="all" @checked(! in_array($pinMode, ['only', 'except'], true))><span class="choice__title">All of India</span></label>
                            <label class="choice choice--radio"><input type="radio" id="pincodes-mode-only" name="pincodes[mode]" value="only" data-warn-if='["only"]' data-warn="Shoppers with any other PIN code can't place an order." @checked($pinMode === 'only')><span class="choice__title">Only the PIN codes below</span></label>
                            <label class="choice choice--radio"><input type="radio" id="pincodes-mode-except" name="pincodes[mode]" value="except" @checked($pinMode === 'except')><span class="choice__title">All of India except the PIN codes below</span></label>
                        </div>
                        @error('pincodes.mode')<p class="error" id="pincodes-mode-err">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="field" data-when="pincodes[mode]=only,except">
                        <label class="label" for="pincodes-list">PIN codes</label>
                        <textarea class="textarea" id="pincodes-list" name="pincodes[list]" rows="4" maxlength="20000" data-need-if="pincodes[mode]=only,except" data-miss="Add at least one PIN code, like 302001 or 3020*" spellcheck="false" aria-describedby="{{ $describe('pincodes-list', 'pincodes.list', 'pincodes-list-hint') }}" @error('pincodes.list') aria-invalid="true" @enderror>{{ $pinList }}</textarea>
                        @error('pincodes.list')<p class="error" id="pincodes-list-err">{{ $message }}</p>@enderror
                        <p class="hint" id="pincodes-list-hint">One per line or separated by commas. End with * to cover a range: 744* is every PIN code starting with 744. Ignored for All of India.</p>
                    </div>
                </div>
            </section>
        </div>

        <div class="savebar">
            <span class="state" data-save-state>{{ $errors->any() ? 'Not saved. Fix the fields above.' : 'New checkouts use these settings once saved.' }}</span>
            <div class="form-actions" style="margin:0"><button class="btn" type="submit">Save shipping</button></div>
        </div>
    </form>
@endsection

@push('scripts')
    @vite('resources/js/admin-ops.js')
    @if ($errors->any())
        <script>document.getElementById('errors')?.focus();</script>
    @endif
@endpush
