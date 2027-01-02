{{-- The order's parcel with the seller's own courier, in the Shipping panel. Needs $tenant, $order, $parcel (or null), $parcelLog and $awaitsPayment. --}}
@if ($parcel)
@php([$colour, $words] = $parcel->badge())
<div class="ship-parcel" style="margin:16px 0"><p><span class="badge {{ $colour ? 'badge--'.$colour : '' }}">{{ $words }}</span> {{ $parcel->courier_status ?: $parcel->last_error }}</p>
<div class="cal-row__do">
@if (! $parcel->isClosed())@tool('parcels.refresh')<form method="POST" action="{{ route('admin.parcels.refresh', [$tenant->id, $parcel->uid]) }}">@csrf<button class="btn btn--secondary btn--sm">Refresh</button></form>@endtool @endif
@if ($parcel->awb && ! $parcel->isClosed() && $parcel->state !== 'returning')@tool('parcels.labels')<a class="btn btn--secondary btn--sm" href="{{ route('admin.parcels.label', [$tenant->id, $parcel->uid]) }}" target="_blank" rel="noopener">Print label</a>@endtool @endif
<a class="btn btn--secondary btn--sm" href="{{ route('admin.parcels.show', [$tenant->id, $parcel->uid]) }}">{{ $parcel->canBeCancelled() ? 'Open or cancel the parcel' : 'Open the parcel' }}</a></div>
@error('parcel')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
@elseif (\App\Services\Shipping\ParcelOrders::problem($order) === null)
<p style="margin:16px 0"><a class="btn" href="{{ route('admin.parcels.create', [$tenant->id, $order->id]) }}">Send with your courier</a></p>
@endif
@if (($parcelLog ?? collect())->isNotEmpty())<details style="margin:16px 0" @if ($parcelLog->count() <= 6) open @endif><summary>Parcel log ({{ $parcelLog->count() }})</summary><div style="margin-top:12px">@include('admin.parcels.log', ['log' => $parcelLog])</div></details>@endif
