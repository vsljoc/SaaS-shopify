{{--
    "Mark as shipped" form (POST admin.orders.ship): courier, courier_other, tracking_number, tracking_url.
    Needs $tenant, $order, $couriers (key => {label, url_pattern with {number}}), $firstName;
    optional $heading, $button. The tracking link follows the courier's pattern (resources/js/admin-ops.js)
    until the owner types a link of their own.
--}}
@php
    $couriers = collect($couriers ?? [])->map(fn ($c) => ['label' => (string) data_get($c, 'label', ''), 'url_pattern' => data_get($c, 'url_pattern')])->all();
    if (! array_key_exists('other', $couriers)) {
        $couriers['other'] = ['label' => 'Other courier', 'url_pattern' => null];
    }
    // The saved courier is a key, a courier's label, or a name typed under "Other".
    $savedCourier = (string) ($order->courier ?? '');
    $savedKey = array_key_exists($savedCourier, $couriers) ? $savedCourier
        : (collect($couriers)->search(fn ($c) => mb_strtolower($c['label']) === mb_strtolower($savedCourier)) ?: ($savedCourier !== '' ? 'other' : array_key_first($couriers)));
    $posted = old('tracking_number') !== null || old('courier') !== null;
    $courier = $posted ? (string) old('courier', '') : $savedKey;
    $courierOther = $posted ? (string) old('courier_other', '') : ($savedKey === 'other' ? $savedCourier : '');
    $number = $posted ? (string) old('tracking_number', '') : (string) ($order->tracking_number ?? '');
    $url = $posted ? (string) old('tracking_url', '') : (string) ($order->tracking_url ?? '');
    $describe = fn (string $id, string $key, ?string $hint = null): string => trim(($errors->has($key) ? $id.'-err ' : '').($hint ?? ''));
@endphp
<form class="ship-form-order" id="ship" data-job="{{ $button ?? 'Mark as shipped' }}" data-job-note="{{ $order->order_number }}, for {{ $firstName }}" data-then="{{ ($heading ?? 'x') !== '' ? 'The order changes to Shipped, and it can’t go back a step|' : '' }}{{ $firstName }} sees the courier and the tracking link on their order page" @if ($errors->hasAny(['courier', 'courier_other', 'tracking_number', 'tracking_url'])) data-job-open @endif method="POST" action="{{ route('admin.orders.ship', [$tenant->id, $order->id]) }}" data-ship-form data-couriers="{{ json_encode($couriers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}" novalidate>
    @csrf
    @if (filled($heading ?? 'Mark as shipped'))<h3 data-job-hide>{{ $heading ?? 'Mark as shipped' }}</h3>@endif
    <div class="field-row">
        <div class="field">
            <label class="label" for="courier">Courier</label>
            <select class="select" id="courier" name="courier" @error('courier') aria-invalid="true" aria-describedby="courier-err" @enderror>
                @foreach ($couriers as $key => $c)
                    <option value="{{ $key }}" @selected($courier === (string) $key)>{{ $c['label'] }}</option>
                @endforeach
            </select>
            @error('courier')<p class="error" id="courier-err">{{ $message }}</p>@enderror
        </div>
        <div class="field courier-other">
            <label class="label" for="courier-other">Courier name</label>
            <input class="input" id="courier-other" name="courier_other" type="text" maxlength="60" data-need-if="courier=other" data-miss="Which courier takes it?" value="{{ $courierOther }}" @error('courier_other') aria-invalid="true" aria-describedby="courier-other-err" @enderror>
            @error('courier_other')<p class="error" id="courier-other-err">{{ $message }}</p>@enderror
        </div>
    </div>
    <div class="field">
        <label class="label" for="tracking-number">Tracking number</label>
        <input class="input" id="tracking-number" name="tracking_number" type="text" maxlength="60" pattern="[A-Za-z0-9 \-\/]+" data-wrong="Only letters, numbers, spaces and hyphens, as on the receipt" autocomplete="off" spellcheck="false" value="{{ $number }}" aria-describedby="{{ $describe('tracking-number', 'tracking_number', 'tracking-number-hint') }}" @error('tracking_number') aria-invalid="true" @enderror>
        @error('tracking_number')<p class="error" id="tracking-number-err">{{ $message }}</p>@enderror
        <p class="hint" id="tracking-number-hint">The AWB or consignment number on the courier's receipt. Without it {{ $firstName }} can't follow the parcel.</p>
    </div>
    <div class="field">
        <label class="label" for="tracking-url">Tracking link <span class="opt">(optional)</span></label>
        <input class="input" id="tracking-url" name="tracking_url" type="url" maxlength="500" pattern="[Hh][Tt][Tt][Pp][Ss]:\/\/.+" data-wrong="Paste the full link, starting with https://" autocomplete="off" spellcheck="false" value="{{ $url }}" aria-describedby="{{ $describe('tracking-url', 'tracking_url', 'tracking-url-hint') }}" @error('tracking_url') aria-invalid="true" @enderror>
        @error('tracking_url')<p class="error" id="tracking-url-err">{{ $message }}</p>@enderror
        <p class="hint" id="tracking-url-hint">Filled in from the courier and number. Paste your own link to replace it.</p>
    </div>
    <div class="form-actions"><button class="btn" type="submit">{{ $button ?? 'Mark as shipped' }}</button><span class="hint">{{ $firstName }} sees the courier and the tracking link on their order page.</span></div>
</form>
