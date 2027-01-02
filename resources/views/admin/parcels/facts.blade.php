{{-- What is known about a parcel. Needs $parcel. --}}
@use('App\Support\Money')
<dl class="dl">
<dt>Courier</dt><dd>{{ $parcel->courierLabel() }}</dd>
<dt>Tracking number</dt><dd class="num">{{ $parcel->awb ?: 'Not yet' }}</dd>
@if ($parcel->tracking_url)<dt>Tracking page</dt><dd><a class="link" href="{{ $parcel->tracking_url }}" target="_blank" rel="noopener noreferrer">Open at the courier<span class="sr-only"> (opens in a new tab)</span></a></dd>@endif
@if ($parcel->courier_status)<dt>Courier says</dt><dd>{{ $parcel->courier_status }}</dd>@endif
@if ($parcel->expected_on && ! $parcel->isClosed())<dt>Expected</dt><dd>{{ $parcel->expected_on->format('j M Y') }}</dd>@endif
<dt>Going to</dt><dd>{{ $parcel->city }}, {{ $parcel->pincode }}</dd>
<dt>Payment</dt><dd>{{ $parcel->cod_minor > 0 ? 'Cash on delivery: the courier collects '.Money::format($parcel->cod_minor) : 'Prepaid' }}</dd>
<dt>Parcel</dt><dd>{{ number_format($parcel->grams) }} g, {{ $parcel->length_cm }} × {{ $parcel->width_cm }} × {{ $parcel->height_cm }} cm</dd>
<dt>Number given to the courier</dt><dd class="num">{{ $parcel->reference }}</dd>
@if ($parcel->isOurs())<dt>Price</dt><dd>{{ $parcel->fee_state === 'none' ? 'Taken when it is booked' : Money::format($parcel->fee_minor).($parcel->fee_state === 'back' ? ', returned to the wallet' : '') }}</dd>
@if ($parcel->hold_state !== 'none')<dt>Held for a return</dt><dd>{{ Money::format($parcel->hold_minor) }}{{ ['held' => ', until it is delivered', 'back' => ', back in the wallet', 'kept' => ', used for the return'][$parcel->hold_state] ?? '' }}</dd>@endif
@if ($parcel->fixed_minor !== 0)<dt>Corrected by</dt><dd>{{ $parcel->fixed_minor > 0 ? Money::format($parcel->fixed_minor).' more' : Money::format(-$parcel->fixed_minor).' less' }}</dd>@endif
@if ($parcel->cash_state !== 'none')<dt>Cash collected</dt><dd>{{ $parcel->cash_state === 'paid' ? 'In the wallet since '.$parcel->cash_paid_at?->local()->format('j M Y') : 'Comes into the wallet once the courier paid it out' }}</dd>@endif
@else<dt>Our fee</dt><dd>{{ $parcel->fee_minor === 0 || $parcel->fee_state === 'none' ? 'None' : Money::format($parcel->fee_minor).($parcel->fee_state === 'back' ? ', returned to the wallet' : '') }}</dd>@endif
@if ($parcel->asked_at)<dt>Last asked</dt><dd>{{ $parcel->asked_at->diffForHumans() }}</dd>@endif
</dl>
