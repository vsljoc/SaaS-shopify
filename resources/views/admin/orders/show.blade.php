@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'orders', 'navCounts' => ['orders' => $openOrders]])
@use('App\Models\Tenant\Order')
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@use('Illuminate\Support\Carbon')
@section('title', $order->order_number.' · Orders · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    $currency = $order->currency ?: 'INR';
    $money = fn ($minor): string => Money::format($minor, $currency);
    $name = $order->customer?->name ?: ($order->shipping_name ?: 'The customer');
    $firstName = explode(' ', trim($name))[0] ?: $name;
    $initials = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $units = (int) $order->items->sum('quantity');
    $unitsText = $units.' '.($units === 1 ? 'item' : 'items');

    $next = Order::nextStatuses((string) $order->status);
    $forward = array_values(array_diff($next, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED]));
    $canCancel = in_array(Order::STATUS_CANCELLED, $next, true);
    $canReturn = in_array(Order::STATUS_RETURNED, $next, true);
    // While a parcel is under way the order follows it, and is not moved around it by hand.
    if (($parcel ?? null) && ! $parcel->isClosed()) {
        [$next, $forward, $canCancel, $canReturn] = [[], [], false, false];
    }
    $primary = $forward[0] ?? null;
    $isPaid = $order->payment_status === Order::PAYMENT_PAID;

    // Payments and shipping (design/notes/PAYMENTS.md §4, §5).
    $methodNames = ['razorpay' => 'Razorpay', 'stripe' => 'Stripe', 'phonepe' => 'PhonePe', 'paytm' => 'Paytm'];
    $payLabel = $order->payment_method ? ($methodNames[$order->payment_method] ?? OrderLabels::method($order->payment_method)) : '—';
    $awaitsPayment = method_exists($order, 'awaitsPayment') ? $order->awaitsPayment() : false;
    $couriers = $couriers ?? [];
    $payments = collect($payments ?? []);
    // Shipping goes through "Mark as shipped" so the courier and tracking number are recorded.
    $canShip = app('router')->has('admin.orders.ship') && in_array(Order::STATUS_SHIPPED, $next, true) && ! $awaitsPayment;
    $statusOptions = $canShip ? array_values(array_diff($forward, [Order::STATUS_SHIPPED])) : $forward;
    $statusDefault = $statusOptions[0] ?? null;
    $codFee = (int) ($order->cod_fee_minor ?? 0);
    $attemptTone = ['paid' => 'badge--ok', 'failed' => 'badge--bad', 'created' => 'badge--info'];
    $attemptWord = ['paid' => 'Paid', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'created' => 'Started'];

    // When the order entered its current status: the oldest entry of the newest run with that status.
    $since = null;
    foreach ($order->statusHistory as $entry) {
        if ($entry->status !== $order->status) {
            break;
        }
        $since = $entry->created_at;
    }
    $since ??= $order->updated_at;

    $reference = (string) $order->payment_reference;
    if (strlen($reference) > 8) {
        $cut = strrpos(substr($reference, 0, -4), '_');
        $reference = ($cut !== false ? substr($reference, 0, $cut + 1) : '').'••••••••'.substr($reference, -4);
    }
    $countries = ['IN' => 'India'];

    $cancelText = 'Cancelling puts the '.$unitsText.' back in stock and changes the status '.$firstName.' sees.'
        .($isPaid ? ' It does not refund the '.$money($order->total_minor).' already paid.' : '');
@endphp

@section('content')
    <div class="page-head order-detail-head">
        <nav class="crumbs" aria-label="Breadcrumb"><a href="{{ route('admin.orders.index', $tenant->id) }}">Orders</a><span aria-hidden="true">/</span><span aria-current="page">{{ $order->order_number }}</span></nav>
        <div>
            <h1>{{ $order->order_number }}</h1>
            <div class="order-meta">
                @include('admin.orders.partials.status', ['status' => $order->status])
                <span class="badge {{ $isPaid ? 'badge--ok' : ($order->payment_status === Order::PAYMENT_FAILED ? 'badge--bad' : '') }}">{{ OrderLabels::payment($order->payment_status) }}</span>
                <span>Placed {{ $order->created_at->local()->format('j M Y, H:i') }} by {{ $name }}</span>
                @if ($canInvoice ?? false)<a class="link" href="{{ route('admin.orders.invoice', [$tenant->id, $order->id]) }}">Invoice</a>@endif
            </div>
        </div>
        @if ($primary === Order::STATUS_SHIPPED && $canShip)
            <div class="page-head__actions">
                <a class="btn" href="#ship">Mark as shipped</a>
            </div>
        @elseif ($primary)
            <div class="page-head__actions">
                <form method="POST" action="{{ route('admin.orders.update-status', [$tenant->id, $order->id]) }}" data-confirm="{{ $firstName }} sees this on their order page. An order can't go back a step." data-confirm-title="Mark {{ $order->order_number }} as {{ mb_strtolower(OrderLabels::status($primary)) }}?" data-confirm-ok-label="Mark as {{ mb_strtolower(OrderLabels::status($primary)) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="{{ $primary }}">
                    <button class="btn" type="submit">Mark as {{ mb_strtolower(OrderLabels::status($primary)) }}</button>
                </form>
            </div>
        @elseif ($order->canBeMarkedPaid())
            <div class="page-head__actions">
                <form method="POST" action="{{ route('admin.orders.mark-paid', [$tenant->id, $order->id]) }}" data-confirm="{{ $order->order_number }} counts as paid from now on. This can't be taken back." data-confirm-title="Did you receive {{ $money($order->total_minor) }} in cash?" data-confirm-ok-label="Yes, mark as paid">
                    @csrf @method('PATCH')
                    <button class="btn" type="submit">Mark as paid</button>
                </form>
            </div>
        @endif
    </div>

    <x-pages label="Parts of this order" :of="['summary' => 'Summary', 'payment' => 'Payment', 'delivery' => 'Delivery', 'history' => 'History']" />

    <div data-page="summary" id="summary">
        <div class="grid-rail">
            <section class="panel" aria-labelledby="items-h">
                <div class="panel__head"><h2 id="items-h">{{ $unitsText }}</h2></div>
                <div class="panel__body">
                    <table class="line-items">
                        <caption class="sr-only">Items in this order with quantity, unit price and line total</caption>
                        <tbody>
                            @foreach ($order->items as $item)
                                @php
                                    $variantDetail = collect([$item->variantLabel(), $item->skuLabel() !== null ? 'SKU '.$item->skuLabel() : null])->filter()->implode(' · ');
                                @endphp
                                <tr>
                                    <td style="width:64px">@if ($item->product_image_path)<img class="thumb" src="{{ global_asset('storage/'.$item->product_image_path) }}" alt="" width="52" height="52" loading="lazy">@else<span class="thumb-ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($item->product_name, 0, 1)) }}</span>@endif</td>
                                    <td><span class="name">{{ $item->product_name }}</span>@if ($variantDetail !== '')<span class="variant">{{ $variantDetail }}</span>@endif<span class="qty">{{ $item->quantity }} × {{ $money($item->unit_price_minor) }}</span></td>
                                    <td class="r">{{ $money($item->line_total_minor) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <dl class="totals">
                        <div><dt>Subtotal</dt><dd>{{ $money($order->subtotal_minor) }}</dd></div>
                        <div><dt>Shipping</dt><dd>{{ $money($order->shipping_minor) }}</dd></div>
                        @if ($codFee > 0)<div class="cod-row"><dt>Cash on delivery fee</dt><dd>{{ $money($codFee) }}</dd></div>@endif
                        @if ($order->discount_minor > 0)<div><dt>Discount ({{ $order->coupon_code }})</dt><dd>−{{ $money($order->discount_minor) }}</dd></div>@endif
                        @if ($order->tax_minor > 0)<div><dt>GST included</dt><dd>{{ $money($order->tax_minor) }}</dd></div>@endif
                        <div class="grand"><dt>Total</dt><dd>{{ $money($order->total_minor) }}</dd></div>
                    </dl>
                </div>
            </section>
            <aside class="stack rail" aria-label="Status and customer">
            <section class="panel" aria-labelledby="status-h">
                <div class="panel__head"><h2 id="status-h">Status</h2></div>
                <div class="panel__body">
                    <p class="status-now">@include('admin.orders.partials.status', ['status' => $order->status])since {{ $since->local()->format('j M, H:i') }}</p>

                    @if ($next === [] && ($parcel ?? null) && ! $parcel->isClosed())
                        <p class="status-final">The order changes by itself as its parcel moves. To change or cancel it by hand, cancel the parcel first.</p>
                        @error('status')<p class="error" role="alert" style="margin-top:8px">{{ $message }}</p>@enderror
                    @elseif ($next === [])
                        <p class="status-final">{{ OrderLabels::status($order->status) }} orders stay as they are. {{ $firstName }} can see this status on their order page.</p>
                        @error('status')<p class="error" role="alert" style="margin-top:8px">{{ $message }}</p>@enderror
                    @else
                        @if ($statusOptions !== [])
                            <a class="btn btn--secondary btn--block" href="#set-status">Change the status</a>
                            <form class="status-form" id="set-status" data-job="Change the status" data-job-note="{{ $order->order_number }} is {{ mb_strtolower(OrderLabels::status($order->status)) }} now" data-then="{{ $firstName }} sees the new status and your note on their order page|An order can't go back to an earlier status" @if ($errors->hasAny(['status', 'note'])) data-job-open @endif method="POST" action="{{ route('admin.orders.update-status', [$tenant->id, $order->id]) }}">
                                @csrf @method('PATCH')
                                <div class="field">
                                    <label class="label" for="status">New status</label>
                                    <select class="select" id="status" name="status" aria-describedby="{{ $errors->has('status') ? 'status-err ' : '' }}status-hint" @error('status') aria-invalid="true" @enderror>
                                        @foreach ($statusOptions as $s)
                                            <option value="{{ $s }}" @selected(old('status', $statusDefault) === $s)>{{ OrderLabels::status($s) }}{{ $s === $primary ? ' (next step)' : '' }}</option>
                                        @endforeach
                                    </select>
                                    @error('status')<p class="error" id="status-err">{{ $message }}</p>@enderror
                                    <p class="hint" id="status-hint">@if ($canShip)To mark it shipped, use Mark as shipped so {{ $firstName }} gets the tracking details.@else Only the steps after {{ OrderLabels::status($order->status) }} are listed.@endif</p>
                                </div>
                                <div class="field">
                                    <label class="label" for="note">Note for {{ $firstName }} <span class="opt">(optional)</span></label>
                                    <textarea class="textarea" id="note" name="note" maxlength="500" rows="3" aria-describedby="{{ $errors->has('note') ? 'note-err ' : '' }}note-hint" placeholder="For example: packed today, ships on Monday" @error('note') aria-invalid="true" @enderror>{{ old('note') }}</textarea>
                                    @error('note')<p class="error" id="note-err">{{ $message }}</p>@enderror
                                    <p class="hint" id="note-hint">{{ $firstName }} sees this on their order page next to the new status. Up to 500 characters.</p>
                                </div>
                                <div class="form-actions"><button class="btn btn--secondary btn--block" type="submit">Update status</button></div>
                            </form>
                        @endif

                        @if ($canCancel)
                            <form class="status-stop" method="POST" action="{{ route('admin.orders.update-status', [$tenant->id, $order->id]) }}" data-confirm="{{ $cancelText }}" data-confirm-danger data-confirm-title="Cancel {{ $order->order_number }}?" data-confirm-ok-label="Cancel order" data-confirm-cancel-label="Keep order">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ Order::STATUS_CANCELLED }}">
                                <p>Cancelling puts the items back in stock. It does not refund a payment.</p>
                                <button class="btn btn--danger btn--sm" type="submit">Cancel order</button>
                            </form>
                        @elseif ($canReturn)
                            <form class="status-stop" method="POST" action="{{ route('admin.orders.update-status', [$tenant->id, $order->id]) }}" data-confirm="This does not refund the payment or put the items back in stock. Update stock in Products if they can be sold again." data-confirm-danger data-confirm-title="Mark {{ $order->order_number }} as returned?" data-confirm-ok-label="Mark as returned" data-confirm-cancel-label="Keep as is">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ Order::STATUS_RETURNED }}">
                                <p>For an order that came back. It does not refund the payment or restock the items.</p>
                                <button class="btn btn--danger btn--sm" type="submit">Mark as returned</button>
                            </form>
                        @endif
                    @endif
                </div>
            </section>
            <section class="panel" aria-labelledby="cust-h">
                    <div class="panel__head"><h2 id="cust-h">Customer</h2></div>
                    <div class="panel__body">
                        <div class="who-cell" style="margin-bottom:12px"><span class="avatar tint-{{ crc32($name) % 6 }}" aria-hidden="true">{{ $initials }}</span><div><strong>{{ $name }}</strong><span>{{ $order->customer ? 'Signed in at checkout' : 'Account removed' }}</span></div></div>
                        <div class="contact-lines">
                            @if ($order->customer?->email)<a href="mailto:{{ $order->customer->email }}">{{ $order->customer->email }}</a>@endif
                            @if ($order->customer?->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $order->customer->phone) }}">{{ $order->customer->phone }}</a>@endif
                        </div>
                        @if (filled($order->notes))
                            <div class="cust-note">
                                <strong>Note from {{ $firstName }} at checkout</strong>
                                <p>{{ $order->notes }}</p>
                            </div>
                        @endif
                    </div>
                </section>
            </aside>
        </div>
    </div>
    <div data-page="payment" id="payment">
        <div class="record">
            <section class="panel" aria-labelledby="pay-h">
                <div class="panel__head"><h2 id="pay-h">Payment</h2></div>
                <div class="panel__body">
                    <dl class="dl">
                        <dt>Status</dt><dd>@include('admin.orders.partials.payment', ['order' => $order, 'withMethod' => false])</dd>
                        <dt>Method</dt><dd>{{ $payLabel }}</dd>
                        <dt>Amount</dt><dd class="num">{{ $money($order->total_minor) }}</dd>
                        @if ($codFee > 0)<dt>Includes</dt><dd><span class="num">{{ $money($codFee) }}</span> cash on delivery fee</dd>@endif
                        @if ($order->paid_at)<dt>Paid</dt><dd>{{ Carbon::parse($order->paid_at)->local()->format('j M Y, H:i') }}</dd>@endif
                        <dt>Reference</dt><dd class="masked">@if ($reference !== '')<span aria-label="Reference ending in {{ substr($reference, -4) }}">{{ $reference }}</span>@else<span class="muted">—</span>@endif</dd>
                    </dl>
                    @if ($awaitsPayment)
                        <p class="test-note">Waiting for {{ $firstName }} to pay with {{ $payLabel }}. Unpaid online orders are cancelled after 60 minutes and their items go back in stock.</p>                    @endif
                    @if ($payments->isNotEmpty())
                        <div class="attempts">
                            <h3>Payment attempts</h3>
                            <ol>
                                @foreach ($payments as $attempt)
                                    @php
                                        $aStatus = (string) data_get($attempt, 'status', '');
                                        $aAt = data_get($attempt, 'created_at');
                                        $aAt = $aAt ? \Illuminate\Support\Carbon::parse($aAt) : null;
                                        $aRef = (string) data_get($attempt, 'gateway_payment_id', '');
                                        $aMode = data_get($attempt, 'mode');
                                        $aError = (string) data_get($attempt, 'error', '');
                                    @endphp
                                    <li>
                                        <div class="attempts__who"><strong>{{ data_get($attempt, 'provider_label') ?: ucfirst((string) data_get($attempt, 'provider', '')) }}</strong><span class="badge {{ $attemptTone[$aStatus] ?? '' }}">{{ $attemptWord[$aStatus] ?? ucfirst($aStatus) }}</span>@if ($aMode === 'test')<span class="badge badge--plain">Test</span>@endif</div>
                                        <span class="attempts__amt">{{ $money(data_get($attempt, 'amount_minor', 0)) }}</span>
                                        <span class="attempts__sub">{{ collect([$aAt?->local()?->format('j M Y, H:i'), $aRef !== '' ? $aRef : null])->filter()->implode(' · ') ?: '—' }}</span>
                                        @if ($aError !== '')<span class="attempts__err">{{ $aError }}</span>@endif
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endif
                    @if ($order->payment_method === 'mock_gateway')
                        <p class="test-note">Paid through Studio's test gateway. No money moved{!! app(\App\Services\ToolSwitches::class)->on('payments') ? '; see <a href="'.e(route('admin.payment-settings', $tenant->id)).'">Payments</a>' : '' !!}.</p>
                    @elseif ($order->canBeMarkedPaid())
                        <p class="test-note">Collect {{ $money($order->total_minor) }} in cash on delivery, then record it here.</p>
                        @if ($primary)
                            <form method="POST" action="{{ route('admin.orders.mark-paid', [$tenant->id, $order->id]) }}" data-confirm="{{ $order->order_number }} counts as paid from now on. This can't be taken back." data-confirm-title="Did you receive {{ $money($order->total_minor) }} in cash?" data-confirm-ok-label="Yes, mark as paid" style="margin-top:12px">
                                @csrf @method('PATCH')
                                <button class="btn btn--secondary btn--sm" type="submit">Mark as paid</button>
                            </form>
                        @endif
                    @endif
                    @if ($order->canBeRefunded())
                        <form method="POST" action="{{ route('admin.orders.refund', [$tenant->id, $order->id]) }}" data-confirm="{{ $money($order->total_minor) }} goes back to {{ $firstName }} through {{ $payLabel }}. This can't be taken back. The order and its stock stay as they are." data-confirm-danger data-confirm-title="Refund {{ $order->order_number }}?" data-confirm-ok="Refund {{ $money($order->total_minor) }}" style="margin-top:12px">
                            @csrf
                            <button class="btn btn--danger btn--sm" type="submit">Refund {{ $money($order->total_minor) }}</button>
                        </form>
                    @endif
                    @error('payment')<p class="error" role="alert" style="margin-top:8px">{{ $message }}</p>@enderror
                </div>
            </section>
        </div>
    </div>
    <div data-page="delivery" id="delivery">
        <div class="grid-rail">
            <div class="stack">@include('admin.orders.partials.shipping')</div>
            <aside class="stack rail" aria-label="Address">
            <section class="panel" aria-labelledby="ship-h">
                    <div class="panel__head"><h2 id="ship-h">Ship to</h2></div>
                    <div class="panel__body">
                        <address class="address">
                            {{ $order->shipping_name ?: '—' }}<br>
                            @if (filled($order->shipping_address))<span class="lines">{{ $order->shipping_address }}</span><br>@endif
                            {{ collect([$order->shipping_city, trim(($order->shipping_state ?? '').' '.($order->shipping_postal_code ?? ''))])->filter()->implode(', ') ?: '—' }}<br>
                            {{ $countries[$order->shipping_country] ?? $order->shipping_country }}
                            @if (filled($order->shipping_phone))<br><a href="tel:{{ preg_replace('/[^0-9+]/', '', $order->shipping_phone) }}">{{ $order->shipping_phone }}</a>@endif
                        </address>
                    </div>
                </section>
            </aside>
        </div>
    </div>
    <div data-page="history" id="history">
        <div class="record">
            <section class="panel" aria-labelledby="hist-h">
                <div class="panel__head"><h2 id="hist-h">History</h2></div>
                <div class="panel__body">
                    @if ($order->statusHistory->isEmpty())
                        <p class="muted" style="font-size:14px">No status changes recorded.</p>
                    @else
                        <ol class="timeline">
                            @foreach ($order->statusHistory as $entry)
                                <li class="{{ $loop->first ? ($entry->status === Order::STATUS_CANCELLED ? 'is-failed' : 'is-now') : 'is-done' }}"><div><strong>{{ OrderLabels::status($entry->status) }}</strong>@if (filled($entry->note))<div>{{ $entry->note }}</div>@endif<span class="by">{{ $entry->created_at?->local()?->format('j M Y, H:i') }} · {{ $entry->changed_by ?: 'Automatic' }}</span></div></li>
                            @endforeach
                        </ol>
                        <p class="hint">{{ $firstName }} sees these notes on their order page too.</p>
                    @endif
                </div>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    @vite('resources/js/admin-ops.js')
@endpush
