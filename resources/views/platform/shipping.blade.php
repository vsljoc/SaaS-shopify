{{--
    Platform console: Studio's shipping rate card for stores on Studio shipping (design/notes/PAYMENTS.md §1, §5).
    Design: design/pages/platform-shipping.html.
    Needs: $card, the platform `shipping` setting: within_state_minor, rest_of_india_minor,
    extra_per_500g_minor, free_over_minor (nullable), cod_fee_minor, eta. Rupee keys without _minor
    are used when present. Posts PUT to the page's own address with rupee fields within_state,
    rest_of_india, extra_per_500g, free_over, cod_fee and eta (₹ and commas accepted).
--}}
@extends('layouts.admin', ['console' => true, 'nav' => 'shipping'])
@section('title', 'Shipping')

@php
    $card = is_array($card ?? null) ? $card : (is_object($card ?? null) ? (array) $card : []);
    $hasOld = session()->hasOldInput();
    $rupees = function ($minor): string {
        if ($minor === null || $minor === '') {
            return '';
        }
        $minor = (int) $minor;

        return $minor % 100 === 0 ? (string) intdiv($minor, 100) : number_format($minor / 100, 2, '.', '');
    };
    // The value an input shows: what was just posted, else the saved rupees.
    $value = function (string $field) use ($card, $hasOld, $rupees): string {
        if ($hasOld) {
            return (string) old($field, '');
        }
        if (array_key_exists($field, $card) && $field !== 'eta') {
            return (string) $card[$field];
        }

        return $field === 'eta' ? (string) ($card['eta'] ?? '') : $rupees($card[$field.'_minor'] ?? null);
    };
    $describe = fn (string $id, ?string $hint = null): string => trim(($errors->has($id) ? $id.'-err ' : '').($hint ?? ''));
    $labels = [
        'within_state' => "Within the store's state", 'rest_of_india' => 'Rest of India', 'extra_per_500g' => 'Each extra 500 g',
        'free_over' => 'Free shipping over', 'cod_fee' => 'Cash on delivery fee', 'eta' => 'Delivery estimate',
    ];
    $money = [
        'within_state' => ['hint' => 'For parcels up to 500 g.', 'optional' => false],
        'rest_of_india' => ['hint' => 'For parcels up to 500 g.', 'optional' => false],
        'extra_per_500g' => ['hint' => 'Per started 500 g over the first 500 g.', 'optional' => false],
        'free_over' => ['hint' => 'Order value before shipping. Leave empty to always charge.', 'optional' => true],
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Shipping</h1>
            <p>Studio's rate card for stores that choose Studio shipping. New checkouts use it straight away; placed orders keep what they were charged.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="errors-summary" role="alert" tabindex="-1" id="errors" style="margin-bottom:24px">
            <p><strong>The rate card was not saved.</strong></p>
            <ul>
                @foreach ($errors->keys() as $key)
                    <li>@isset($labels[$key])<a href="#{{ $key }}">{{ $labels[$key] }}</a>: @endisset{{ $errors->first($key) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-pages :of="['rates' => 'Rates per order', 'cod' => 'Cash on delivery', 'time' => 'Delivery estimate']" />
    <form method="POST" action="{{ route('platform.shipping') }}" data-dirty-guard novalidate>
        @csrf @method('PUT')
        <div class="settings">
            <section data-page="rates" class="settings__row" aria-labelledby="rates-h">
                <div class="settings__label">
                    <h2 id="rates-h">Rates per order</h2>
                    <p>In rupees. The store's own state comes from its shipping settings.</p>
                </div>
                <div class="settings__panel">
                    @foreach (array_chunk(array_keys($money), 2) as $pair)
                        <div class="field-row">
                            @foreach ($pair as $field)
                                <div class="field">
                                    <label class="label" for="{{ $field }}">{{ $labels[$field] }}@if ($money[$field]['optional']) <span class="opt">(optional)</span>@endif</label>
                                    <div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="{{ $field }}" name="{{ $field }}" type="text" inputmode="decimal" autocomplete="off" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write an amount in rupees, like 60 or 1,499.50" @if (in_array($field, ['within_state', 'rest_of_india'], true)) required data-miss="Write the rate, or 0 to send it free" @endif @if ($field === 'free_over') data-warn-under="1" data-warn="With 0 every order ships free" @endif value="{{ $value($field) }}" aria-describedby="{{ $describe($field, $field.'-hint') }}" @error($field) aria-invalid="true" @enderror></div>
                                    @error($field)<p class="error" id="{{ $field }}-err">{{ $message }}</p>@enderror
                                    <p class="hint" id="{{ $field }}-hint">{{ $money[$field]['hint'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </section>

            <section data-page="cod" class="settings__row" aria-labelledby="cod-h">
                <div class="settings__label">
                    <h2 id="cod-h">Cash on delivery</h2>
                    <p>What the courier charges to collect cash, passed on to the shopper on Studio shipping.</p>
                </div>
                <div class="settings__panel">
                    <div class="field">
                        <label class="label" for="cod_fee">Cash on delivery fee</label>
                        <div class="input-affix money"><span class="affix" aria-hidden="true">₹</span><input class="input" id="cod_fee" name="cod_fee" type="text" inputmode="decimal" autocomplete="off" pattern="(?:(?:₹|[Rr][Ss]\.?|[Ii][Nn][Rr])\s*)?(?:[0-9]{1,7}|[1-9][0-9]{0,2}(?:,[0-9]{2,3})+)(?:\.[0-9]{1,2})?" data-wrong="Write an amount in rupees, like 60 or 1,499.50" value="{{ $value('cod_fee') }}" aria-describedby="{{ $describe('cod_fee', 'cod_fee-hint') }}" @error('cod_fee') aria-invalid="true" @enderror></div>
                        @error('cod_fee')<p class="error" id="cod_fee-err">{{ $message }}</p>@enderror
                        <p class="hint" id="cod_fee-hint">0 for no fee.</p>
                    </div>
                </div>
            </section>

            <section data-page="time" class="settings__row" aria-labelledby="eta-h">
                <div class="settings__label">
                    <h2 id="eta-h">Delivery estimate</h2>
                    <p>Shown to shoppers at checkout and on their order page.</p>
                </div>
                <div class="settings__panel">
                    <div class="field">
                        <label class="label" for="eta">Estimate</label>
                        <input class="input" id="eta" name="eta" type="text" maxlength="60" value="{{ $value('eta') }}" placeholder="4–7 working days" aria-describedby="{{ $describe('eta', 'eta-hint') }}" @error('eta') aria-invalid="true" @enderror style="max-width:320px">
                        @error('eta')<p class="error" id="eta-err">{{ $message }}</p>@enderror
                        <p class="hint" id="eta-hint">For example: 4–7 working days. Up to 60 characters.</p>
                    </div>
                </div>
            </section>
        </div>

        <div class="savebar">
            <span class="state" data-save-state>{{ $errors->any() ? 'Not saved. Fix the fields above.' : 'New checkouts use the rate card once saved.' }}</span>
            <div class="form-actions" style="margin:0"><button class="btn" type="submit">Save rate card</button></div>
        </div>
    </form>
@endsection

@if ($errors->any())
    @push('scripts')
        <script>document.getElementById('errors')?.focus();</script>
    @endpush
@endif
