{{--
    Shipping panel on the order page (design/notes/PAYMENTS.md §4): who delivers, what was charged,
    courier and tracking, then Mark as shipped / Mark as delivered. Design: design/pages/admin-order--shipping.html.
    Needs $tenant, $order, $couriers, $firstName, $money, $next (statuses the order may move to),
    $canShip (the ship form applies), $awaitsPayment, $payLabel (method name).
--}}
@use('App\Models\Tenant\Order')
@use('Illuminate\Support\Carbon')
@php
    $mode = $order->shipping_mode;
    $isStudio = $mode === 'platform';
    $courierLabel = filled($order->courier) ? (string) (data_get(($couriers ?? [])[$order->courier] ?? null, 'label') ?: $order->courier) : null;
    $trackUrl = (string) ($order->tracking_url ?? '');
    $trackUrl = preg_match('#^https?://#i', $trackUrl) ? $trackUrl : null;
    $onTheWay = in_array($order->status, [Order::STATUS_SHIPPED, Order::STATUS_OUT_FOR_DELIVERY], true);
    $stopped = in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED], true);
    $canDeliver = $onTheWay && in_array(Order::STATUS_DELIVERED, $next, true);
    $shipRoute = app('router')->has('admin.orders.ship');
    $when = fn ($v): ?string => $v ? Carbon::parse($v)->local()->format('j M Y, H:i') : null;
@endphp
<section class="panel ship-panel" aria-labelledby="shipping-h">
    <div class="panel__head">
        <h2 id="shipping-h">Shipping</h2>
        @if ($isStudio)
            <span class="badge badge--info">Studio shipping</span>
        @elseif ($mode === 'own')
            <span class="badge badge--plain">Your own courier</span>
        @endif
    </div>
    <div class="panel__body">
        <dl class="dl ship-facts">
            @if ($courierLabel)
                <dt>Courier</dt><dd>{{ $courierLabel }}</dd>
            @endif
            @if (filled($order->tracking_number))
                <dt>Tracking number</dt><dd class="num">{{ $order->tracking_number }}</dd>
            @endif
            @if ($trackUrl)
                <dt>Tracking link</dt><dd><a class="track-out" href="{{ $trackUrl }}" target="_blank" rel="noopener noreferrer">Track parcel<x-icon name="external" /><span class="sr-only"> (opens in a new tab)</span></a></dd>
            @endif
            <dt>Shipped</dt><dd>@if ($order->shipped_at){{ $when($order->shipped_at) }}@else<span class="muted">{{ $stopped || $onTheWay || $order->status === Order::STATUS_DELIVERED ? '—' : 'Not yet' }}</span>@endif</dd>
            @if ($order->delivered_at)
                <dt>Delivered</dt><dd>{{ $when($order->delivered_at) }}</dd>
            @endif
            <dt>Charged</dt><dd class="num">{{ (int) $order->shipping_minor === 0 ? 'Free' : $money($order->shipping_minor) }}</dd>
        </dl>

        @if ($isStudio && ! $stopped && $order->status !== Order::STATUS_DELIVERED)
            <div class="alert ship-studio-note" role="note"><x-icon name="info" /><span>Studio arranges the courier for this order. Add the tracking details here when the parcel is collected.</span></div>
        @endif

        @tool('parcels')@include('admin.orders.partials.parcel')@endtool

        @php($underWay = ($parcel ?? null) && ! $parcel->isClosed())
        @if ($underWay)
            <p class="ship-wait">The order changes by itself as the parcel moves.</p>
        @elseif ($awaitsPayment)
            <p class="ship-wait">Ship once {{ $firstName }} has paid {{ $money($order->total_minor) }} with {{ $payLabel }}.</p>
        @elseif ($canShip)
            <a class="btn btn--secondary" href="#ship">Mark as shipped</a>
            @include('admin.orders.partials.ship-form', ['heading' => 'Mark as shipped', 'button' => 'Mark as shipped'])
        @elseif ($onTheWay)
            @if ($canDeliver)
                <form class="ship-done" method="POST" action="{{ route('admin.orders.update-status', [$tenant->id, $order->id]) }}" data-confirm="{{ $firstName }} sees it on their order page and can review the pieces. An order can't go back a step." data-confirm-title="Has {{ $order->order_number }} arrived?" data-confirm-ok-label="Mark as delivered">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="{{ Order::STATUS_DELIVERED }}">
                    <button class="btn" type="submit">Mark as delivered</button>
                    <p>When {{ $courierLabel ?: 'the courier' }} shows the parcel as delivered. {{ $firstName }} can then review the pieces.</p>
                </form>
            @endif
            @if ($shipRoute)
                <p style="margin-top:16px"><a class="btn btn--secondary" href="#ship">Change tracking details</a></p>
                @include('admin.orders.partials.ship-form', ['heading' => '', 'button' => 'Save tracking details'])
            @endif
        @endif
    </div>
</section>
