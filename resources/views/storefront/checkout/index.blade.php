{{--
    Checkout (design/notes/STORE.md §4, PAYMENTS.md §2, §5). Designs: design/pages/store-checkout.html,
    store-checkout--quote.html, store-checkout--undeliverable.html.
    Needs $lines, $customer, $address, and for delivery and payment:
    $quote   null | {subtotal, shipping, shipping_label, cod_fee, total, eta, deliverable, problem,
             cod: {available, reason}} with money in paise and *_text formatted copies, worked out
             for the saved address and the preselected method;
    $methods list of {key, label, note} on offer (cash on delivery first when available);
    $quoteUrl GET ?state=&pincode=&method= returning the same shape as $quote (storefront-checkout.js);
    $states  Indian states and union territories;
    $addresses the shopper's saved addresses, default first (ACCOUNT.md §3; optional). Design:
             store-checkout--saved-addresses.html. A "Deliver to" choice fills the fields (script);
             its saved_address value ("new" or the id) is posted but not needed by the server.
    Without script the summary shows $quote and the server works the charges out again on submit,
    and the default address stays filled in.
--}}
@extends('layouts.storefront')
@use('App\Support\Money')
@use('Illuminate\Support\Str')

@php
    $units = (int) $lines->sum(fn ($line) => $line->item->quantity);
    $total = (int) $lines->sum(fn ($line) => $line->totalMinor());
    // The hidden 0 means an unticked box comes back as '0' after a validation error.
    $saveAddress = old('save_address') !== null ? old('save_address') === '1' : true;
    $fieldAnchors = ['payment_method' => 'payment-options'];
    $err = fn (string $field) => $errors->first($field);
    $describe = fn (string $field, ?string $hint = null) => trim(($err($field) ? $field.'-error ' : '').($hint ?? ''));

    // The quote as an array, whatever shape it arrives in.
    $quote = $quote ?? null;
    $q = $quote === null ? null : (is_array($quote) ? $quote : (is_object($quote) && method_exists($quote, 'toArray') ? $quote->toArray() : (array) $quote));
    $deliverable = $q === null ? true : (bool) data_get($q, 'deliverable', true);
    $codAvailable = $q === null ? true : (bool) data_get($q, 'cod.available', true);
    $codReason = $q === null ? null : data_get($q, 'cod.reason');
    $problem = $q === null ? null : data_get($q, 'problem');

    // A method that is not available (cash on delivery over its limit or outside the area) stays
    // listed, switched off, with the reason as its note; the quote script switches it back on.
    $methods = collect($methods ?? [])->map(fn ($m) => [
        'key' => (string) data_get($m, 'key'),
        'label' => (string) data_get($m, 'label'),
        'note' => (string) data_get($m, 'note', ''),
        'available' => (bool) data_get($m, 'available', true),
    ])->filter(fn ($m) => $m['key'] !== '')->map(function ($m) use ($codAvailable, $codReason) {
        if ($m['key'] === 'cod' && ! $codAvailable) {
            $m['available'] = false;
            $m['note'] = (string) ($codReason ?: $m['note']);
        }

        return $m;
    })->values();
    $enabled = $methods->where('available', true)->pluck('key');
    // The method the server's quote was worked out for; the script asks again when it differs.
    $quoteMethod = (string) old('payment_method', '');
    $payment = (string) old('payment_method', $enabled->first() ?? '');
    if (! $enabled->contains($payment)) {
        $payment = (string) ($enabled->first() ?? '');
    }
    $isCod = $payment === 'cod';

    $subtotalText = (string) (data_get($q, 'subtotal_text') ?: Money::format($total));
    $totalText = (string) (data_get($q, 'total_text') ?: Money::format($total));
    $shippingLabel = (string) (data_get($q, 'shipping_label') ?: 'Shipping');
    $codFee = (int) data_get($q, 'cod_fee', 0);
    $eta = $q !== null && $deliverable ? data_get($q, 'eta') : null;
    $placeLabel = ($isCod ? 'Place order' : 'Continue to payment').' · '.$totalText;
    $notes = [
        'cod' => 'You can follow the order from your account once it’s placed.',
        'online' => 'Next, you pay on a secure page. The order is saved first, so nothing is lost if you step away.',
    ];

    // $states may be a list of names or name => label; keep a saved state that is not in it.
    $stateList = [];
    foreach ((array) ($states ?? []) as $key => $label) {
        $stateList[is_string($key) ? $key : (string) $label] = (string) $label;
    }
    // Saved addresses: each "Deliver to" choice carries the values it fills in. The address box
    // holds line 1 and line 2 on two lines; a missing name or phone falls back to the shopper's own.
    $addresses = collect($addresses ?? []);
    $address = $address ?? $addresses->firstWhere('is_default', true) ?? $addresses->first();
    $own = ['name' => (string) $customer->name, 'phone' => (string) ($customer->phone ?? '')];
    $fillFrom = fn ($saved) => [
        'name' => filled($saved->name ?? null) ? (string) $saved->name : $own['name'],
        'phone' => filled($saved->phone ?? null) ? (string) $saved->phone : $own['phone'],
        'address' => trim((string) $saved->line_1.(filled($saved->line_2 ?? null) ? "\n".$saved->line_2 : '')),
        'city' => (string) $saved->city,
        'state' => (string) $saved->state,
        'postal_code' => (string) $saved->postal_code,
    ];
    $prefill = $address ? $fillFrom($address) : $own + ['address' => '', 'city' => '', 'state' => '', 'postal_code' => ''];
    $deliverTo = (string) old('saved_address', $address && $addresses->contains('id', $address->id) ? $address->id : 'new');
    // Up to five choices show at once; more (a shopper may keep 20) wait behind "Show more".
    [$savedFirst, $savedMore] = $addresses->count() > 5 ? [$addresses->take(4), $addresses->slice(4)] : [$addresses, collect()];
    $moreOpen = $savedMore->contains(fn ($saved) => (string) $saved->id === $deliverTo);

    $currentState = (string) old('shipping_state', $prefill['state']);
@endphp

@section('title', 'Checkout')

@section('content')
<div class="sf-page">
    <div class="wrap">
        <div class="sfc-title-row">
            <h1 class="sf-page__title display">Checkout</h1>
            <ol class="sf-steps sfc-steps" aria-label="Checkout progress">
                <li><a href="{{ route('storefront.cart') }}">Cart</a></li>
                <li aria-current="step">Delivery and payment</li>
                <li>Confirmation</li>
            </ol>
        </div>

        <div class="sf-two">
            <div class="sfc-stack">
                @if ($errors->any())
                    <div class="sf-alert sf-alert--bad sfc-errors" id="error-summary" role="alert" tabindex="-1" aria-labelledby="error-title">
                        <h2 id="error-title">Check {{ count($errors->keys()) }} {{ Str::plural('field', count($errors->keys())) }} to place your order</h2>
                        <ul>
                            @foreach ($errors->keys() as $field)
                                <li><a href="#{{ $fieldAnchors[$field] ?? $field }}">{{ $errors->first($field) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section class="sf-panel" aria-labelledby="who-title">
                    <h2 id="who-title">Contact</h2>
                    <div class="sfc-who">
                        <p>{{ $customer->name }} · {{ $customer->email }}</p>
                        <form method="POST" action="{{ route('storefront.logout') }}">
                            @csrf
                            <button type="submit">Not you? Sign out</button>
                        </form>
                    </div>
                </section>

                <form class="sfc-stack sfc-form" id="checkout" method="POST" action="{{ route('storefront.checkout.place') }}" @if (filled($quoteUrl ?? null)) data-quote-url="{{ $quoteUrl }}" @endif novalidate>
                    @csrf
                    <fieldset class="sf-panel sfc-fieldset">
                        <legend>Delivery address</legend>
                        @if ($addresses->isNotEmpty())
                            <fieldset class="sfc-deliver-to" data-saved-addresses data-own="{{ json_encode($own, JSON_UNESCAPED_UNICODE) }}">
                                <legend class="sf-label">Deliver to</legend>
                                @foreach (['first' => $savedFirst, 'more' => $savedMore] as $group => $list)
                                    @continue($list->isEmpty())
                                    @if ($group === 'more')
                                        <details class="sfc-saved-more" @if ($moreOpen) open @endif>
                                            <summary>Show {{ $list->count() }} more saved {{ Str::plural('address', $list->count()) }}</summary>
                                    @endif
                                    <div class="sfc-saved">
                                        @foreach ($list as $saved)
                                            @php($fill = $fillFrom($saved))
                                            <label class="sfc-saved-opt">
                                                <input type="radio" name="saved_address" value="{{ $saved->id }}" data-label="{{ $saved->labelText() }}" data-fill="{{ json_encode($fill, JSON_UNESCAPED_UNICODE) }}" @checked($deliverTo === (string) $saved->id)>
                                                <span class="sfc-saved-text">
                                                    <strong>{{ $saved->labelText() }}@if ($saved->is_default) <span class="sf-status">Default</span>@endif</strong>
                                                    <span class="sfc-fine">{{ $fill['name'] }} · {{ Str::limit($saved->line_1, 48) }}, {{ $saved->city }} {{ $saved->postal_code }}</span>
                                                </span>
                                            </label>
                                        @endforeach
                                        @if ($group === 'first')
                                            <label class="sfc-saved-opt">
                                                <input type="radio" name="saved_address" value="new" @checked($deliverTo === 'new')>
                                                <span class="sfc-saved-text"><strong>A new address</strong><span class="sfc-fine">Type it in below</span></span>
                                            </label>
                                        @endif
                                    </div>
                                    @if ($group === 'more')
                                        </details>
                                    @endif
                                @endforeach
                                <p class="sr-only" aria-live="polite" data-saved-live></p>
                            </fieldset>
                        @endif
                        <div class="sf-field">
                            <label class="sf-label" for="shipping_name">Full name</label>
                            <input class="sf-input" id="shipping_name" name="shipping_name" type="text" autocomplete="name" maxlength="255" required value="{{ old('shipping_name', $prefill['name']) }}" @if ($err('shipping_name')) aria-invalid="true" aria-describedby="shipping_name-error" @endif>
                            @if ($err('shipping_name'))<p class="sf-error" id="shipping_name-error">{{ $err('shipping_name') }}</p>@endif
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="shipping_phone">Phone</label>
                            <input class="sf-input" id="shipping_phone" name="shipping_phone" type="tel" autocomplete="tel" maxlength="20" required value="{{ old('shipping_phone', $prefill['phone']) }}" @if ($err('shipping_phone')) aria-invalid="true" @endif aria-describedby="{{ $describe('shipping_phone', 'phone-hint') }}">
                            @if ($err('shipping_phone'))<p class="sf-error" id="shipping_phone-error">{{ $err('shipping_phone') }}</p>@endif
                            <p class="sf-hint" id="phone-hint">Used only for questions about this delivery.</p>
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="shipping_address">Address</label>
                            <textarea class="sf-textarea" id="shipping_address" name="shipping_address" rows="3" autocomplete="street-address" maxlength="255" required @if ($err('shipping_address')) aria-invalid="true" @endif aria-describedby="{{ $describe('shipping_address', 'address-hint') }}" style="min-height:96px">{{ old('shipping_address', $prefill['address']) }}</textarea>
                            @if ($err('shipping_address'))<p class="sf-error" id="shipping_address-error">{{ $err('shipping_address') }}</p>@endif
                            <p class="sf-hint" id="address-hint">House or flat number, building, street and area.</p>
                        </div>
                        <div class="sf-fields">
                            <div>
                                <label class="sf-label" for="shipping_city">City</label>
                                <input class="sf-input" id="shipping_city" name="shipping_city" type="text" autocomplete="address-level2" maxlength="100" required value="{{ old('shipping_city', $prefill['city']) }}" @if ($err('shipping_city')) aria-invalid="true" aria-describedby="shipping_city-error" @endif>
                                @if ($err('shipping_city'))<p class="sf-error" id="shipping_city-error">{{ $err('shipping_city') }}</p>@endif
                            </div>
                            <div>
                                <label class="sf-label" for="shipping_state">State</label>
                                @if ($stateList !== [])
                                    <select class="sf-select sfc-select" id="shipping_state" name="shipping_state" autocomplete="address-level1" required @if ($err('shipping_state')) aria-invalid="true" aria-describedby="shipping_state-error" @endif>
                                        <option value="">Choose a state</option>
                                        @if ($currentState !== '' && ! array_key_exists($currentState, $stateList))
                                            <option value="{{ $currentState }}" selected>{{ $currentState }}</option>
                                        @endif
                                        @foreach ($stateList as $value => $label)
                                            <option value="{{ $value }}" @selected($currentState === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input class="sf-input" id="shipping_state" name="shipping_state" type="text" autocomplete="address-level1" maxlength="100" required value="{{ $currentState }}" @if ($err('shipping_state')) aria-invalid="true" aria-describedby="shipping_state-error" @endif>
                                @endif
                                @if ($err('shipping_state'))<p class="sf-error" id="shipping_state-error">{{ $err('shipping_state') }}</p>@endif
                            </div>
                        </div>
                        <div class="sf-field">
                            <label class="sf-label" for="shipping_postal_code">PIN code</label>
                            <input class="sf-input sfc-postal" id="shipping_postal_code" name="shipping_postal_code" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="20" required value="{{ old('shipping_postal_code', $prefill['postal_code']) }}" @if ($err('shipping_postal_code')) aria-invalid="true" @endif aria-describedby="{{ $describe('shipping_postal_code', 'quote-problem') }}">
                            @if ($err('shipping_postal_code'))<p class="sf-error" id="shipping_postal_code-error">{{ $err('shipping_postal_code') }}</p>@endif
                        </div>
                        <div class="sf-alert sf-alert--bad sfc-quote-problem" id="quote-problem" data-quote-problem @if (blank($problem)) hidden @endif><p data-quote-problem-text>{{ $problem }}</p></div>
                        {{-- Hidden by the script while a saved address is chosen unchanged; the server adds only new ones. --}}
                        <div class="sf-field" data-save-address>
                            <input type="hidden" name="save_address" value="0">
                            <label class="sf-check"><input type="checkbox" name="save_address" value="1" @checked($saveAddress)> <span>Save this address to my account for next time</span></label>
                        </div>
                    </fieldset>

                    @if (($hasCoupons ?? false) || filled(old('coupon')))
                    <div class="sf-panel" data-coupon>
                        <label class="sf-label" for="coupon">Discount code <span class="sfc-optional">(optional)</span></label>
                        <div class="sfc-coupon"><input class="sf-input" id="coupon" name="coupon" type="text" maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" value="{{ old('coupon') }}" aria-describedby="coupon-note" @if ($err('coupon')) aria-invalid="true" @endif><button class="sf-btn sf-btn--ghost" type="button" data-coupon-apply hidden>Apply</button></div>
                        <p class="{{ $err('coupon') || data_get($q, 'coupon_problem') ? 'sf-error' : 'sf-hint' }}" id="coupon-note" data-coupon-note aria-live="polite">{{ $err('coupon') ?: (data_get($q, 'coupon_problem') ?? data_get($q, 'coupon_text') ?? '') }}</p>
                    </div>
                    @endif

                    <fieldset class="sf-panel sfc-fieldset" id="payment-options" @if ($err('payment_method')) aria-describedby="payment_method-error" @endif>
                        <legend>Payment</legend>
                        @if ($methods->isEmpty())
                            <p class="sf-alert sf-alert--bad sfc-no-methods">This shop isn't taking payments right now, so orders can't be placed. Please try again later.</p>
                        @else
                            <div class="sf-pay">
                                @foreach ($methods as $m)
                                    <label class="sfc-pay-opt"><input type="radio" name="payment_method" value="{{ $m['key'] }}" @checked($payment === $m['key']) @disabled(! $m['available']) @if ($loop->first) required @endif><span class="sfc-pay-text"><strong class="sfc-pay-name">{{ $m['label'] }}@if ($m['key'] === 'mock_gateway') <span class="sf-status sf-status--warn">Test mode</span>@endif</strong><span class="sfc-fine {{ $m['available'] ? '' : 'sfc-pay-why' }}" data-method-note @if ($m['note'] === '') hidden @endif>{{ $m['note'] }}</span></span></label>
                                @endforeach
                            </div>
                        @endif
                        @if ($err('payment_method'))<p class="sf-error" id="payment_method-error">{{ $err('payment_method') }}</p>@endif
                    </fieldset>

                    <div class="sf-panel">
                        <label class="sf-label" for="notes">Order notes <span class="sfc-optional">(optional)</span></label>
                        <textarea class="sf-textarea" id="notes" name="notes" rows="3" maxlength="1000" @if ($err('notes')) aria-invalid="true" @endif aria-describedby="{{ $describe('notes', 'notes-hint') }}" style="min-height:96px">{{ old('notes') }}</textarea>
                        @if ($err('notes'))<p class="sf-error" id="notes-error">{{ $err('notes') }}</p>@endif
                        <p class="sf-hint" id="notes-hint">Anything the shop should know, such as a gift message. Up to 1,000 characters.</p>
                    </div>

                    <div class="sfc-stack" style="gap:10px">
                        <button class="sf-btn sf-btn--block sfc-place" type="submit" data-place data-label-cod="Place order" data-label-online="Continue to payment" data-label-blocked="We can’t deliver to this PIN code" @disabled($methods->isEmpty())>{{ $placeLabel }}</button>
                        <p class="sfc-fine" style="text-align:center" data-place-note data-note-cod="{{ $notes['cod'] }}" data-note-online="{{ $notes['online'] }}">{{ $isCod ? $notes['cod'] : $notes['online'] }}</p>
                    </div>
                </form>
            </div>

            <aside class="sf-panel sf-summary sfc-quote" aria-labelledby="sum-title" data-quote-summary data-quote-method="{{ $quoteMethod }}" @if ($q !== null) data-quote-initial="{{ json_encode($q, JSON_UNESCAPED_UNICODE) }}" @endif>
                <div class="sfc-panel-head"><h2 id="sum-title">Order summary</h2><a class="sf-link" href="{{ route('storefront.cart') }}">Edit cart</a></div>
                <ul class="sf-lines sfc-mini" role="list">
                    @foreach ($lines as $line)
                        @php($image = $line->imageUrl())
                        <li class="sf-line">
                            <div class="sf-line__img">@if ($image)<img src="{{ $image }}" alt="" width="112" height="112" loading="lazy">@else<div class="sf-card__ph" aria-hidden="true" style="font-size:22px">{{ mb_strtoupper(mb_substr($line->name(), 0, 1)) }}</div>@endif</div>
                            <div><div class="sf-line__top"><h3>{{ $line->name() }}</h3><span class="num">{{ Money::format($line->totalMinor()) }}</span></div>@if ($line->variantTitle() !== null)<p class="sf-line__meta sfc-variant">{{ $line->variantTitle() }}</p>@endif<p class="sf-line__meta">Qty {{ $line->item->quantity }}</p></div>
                        </li>
                    @endforeach
                </ul>
                <dl class="sf-totals">
                    <div><dt>Subtotal, {{ $units }} {{ Str::plural('item', $units) }}</dt><dd data-quote="subtotal">{{ $subtotalText }}</dd></div>
                    <div data-quote-row="discount" @if ((int) data_get($q, 'discount', 0) === 0) hidden @endif><dt>Discount</dt><dd data-quote="discount">{{ data_get($q, 'discount_text') }}</dd></div>
                    <div>
                        <dt data-quote="shipping_label">{{ $shippingLabel }}</dt>
                        @if ($q === null)
                            <dd data-quote="shipping" class="sfc-na">From your address</dd>
                        @elseif (! $deliverable)
                            <dd data-quote="shipping" class="sfc-na">—</dd>
                        @elseif ((int) data_get($q, 'shipping', 0) === 0)
                            <dd data-quote="shipping" class="sfc-free">Free</dd>
                        @else
                            <dd data-quote="shipping">{{ data_get($q, 'shipping_text') }}</dd>
                        @endif
                    </div>
                    <div data-quote-row="cod" @if (! ($isCod && $codFee > 0)) hidden @endif><dt>Cash on delivery fee</dt><dd data-quote="cod_fee">{{ data_get($q, 'cod_fee_text') }}</dd></div>
                    <div class="total"><dt>Total</dt><dd data-quote="total">{{ $totalText }}</dd></div>
                    <div data-quote-row="tax" @if (! data_get($q, 'tax')) hidden @endif><dt>GST included</dt><dd data-quote="tax">{{ data_get($q, 'tax_text') }}</dd></div>
                </dl>
                <p class="sfc-eta" data-quote-eta @if (blank($eta)) hidden @endif><span>Delivery</span><strong data-quote="eta">{{ $eta }}</strong></p>
                <p class="sr-only" aria-live="polite" data-quote-live></p>
            </aside>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/storefront-checkout.js')
    @if ($errors->any())
        <script>document.getElementById('error-summary')?.focus();</script>
    @endif
@endpush
