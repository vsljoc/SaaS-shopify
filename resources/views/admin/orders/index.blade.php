@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'orders', 'navCounts' => ['orders' => $openOrders]])
@use('App\Models\Tenant\Order')
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@use('Illuminate\Support\Carbon')
@section('title', 'Orders · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    $total = array_sum($counts);
    $ordersWord = fn (int $n): string => $n === 1 ? 'order' : 'orders';
    $inStage = fn (string $s): int => array_sum(array_intersect_key($counts, array_flip($stages[$s][1])));
    $stageUrl = fn (?string $s): string => route('admin.orders.index', array_filter([$tenant->id, 'status' => $s]));
    $filtered = array_filter($filters) !== [];
    $oldest = $oldestToPack ? Carbon::parse($oldestToPack) : null;
    $emptyText = [
        'to-confirm' => 'Cash on delivery orders wait here until you confirm them. Orders paid online skip this step.',
        'to-pack' => 'Nothing is waiting to be packed.',
        'to-ship' => 'No packed order is waiting for a courier.',
        'on-the-way' => 'No orders are with the courier.',
        'delivered' => 'No orders have been delivered yet.',
        'stopped' => 'No orders have been cancelled or returned.',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Orders</h1>
            @if ($total > 0)
                <p>{{ $oldest ? 'The oldest order to pack was placed '.$oldest->local()->format('j M, H:i').'.' : 'Newest first. Open an order to confirm, pack or ship it.' }}</p>
            @else
                <p>Orders placed on <span class="nowrap">{{ $tenant->platform_host }}</span> will show up here, newest first.</p>
            @endif
        </div>
        @if ($total > 0)@tool('parcels.bulk')<div class="page-head__actions"><a class="btn btn--secondary" href="{{ route('admin.parcels.bulk', $tenant->id) }}">Send orders</a></div>@endtool @endif
    </div>

    @if ($total === 0)
        <div class="empty">
            <h2>No orders yet</h2>
            <p>When a shopper checks out, the order lands here with what they bought, how they paid and where it is going. You confirm cash on delivery orders, then pack and ship each one.</p>
        </div>

        @if ($setup)
            <section class="panel" style="margin-top:24px" aria-labelledby="ready-h">
                <div class="panel__head"><h2 id="ready-h">Before your first order</h2></div>
                <div class="panel__body">
                    <ul class="list-rows ready-list" role="list">
                        <li>
                            <div class="grow"><strong>Products</strong><span class="sub">Shoppers need something to add to their cart.</span></div>
                            @if ($setup['publishedProducts'] > 0)
                                <span class="badge badge--ok">{{ $setup['publishedProducts'] }} published</span>
                                @tool('products') <a class="btn btn--secondary btn--sm" href="{{ route('sites.products', $tenant->id) }}">Products</a> @endtool
                            @else
                                <span class="badge">None published</span>
                                @tool('products') <a class="btn btn--sm" href="{{ route('sites.products', $tenant->id) }}">Add products</a> @endtool
                            @endif
                        </li>
                        <li>
                            <div class="grow"><strong>Publish the store</strong><span class="sub">Until you publish, {{ $tenant->platform_host }} shows a page not found.</span></div>
                            @if ($setup['published'])
                                <span class="badge badge--ok">Published</span>
                            @else
                                <span class="badge badge--warn">Not published</span>
                            @endif
                            @tool('design') <a class="btn btn--secondary btn--sm" href="{{ route('sites.design', $tenant->id) }}">Open design</a> @endtool
                        </li>
                        <li>
                            <div class="grow"><strong>Payments</strong><span class="sub">Cash on delivery and the test gateway work without any setup.</span></div>
                            <span class="badge badge--ok">Ready</span>
                            @tool('payments') <a class="btn btn--secondary btn--sm" href="{{ route('admin.payment-settings', $tenant->id) }}">Review</a> @endtool
                        </li>
                    </ul>
                </div>
            </section>
        @endif
    @else
        <nav class="tabs" aria-label="Orders by stage">
            <a href="{{ $stageUrl(null) }}" @if ($stage === null) aria-current="page" @endif>All <span class="count">{{ $total }}</span></a>
            @foreach ($stages as $key => [$words])
                <a href="{{ $stageUrl($key) }}" @if ($stage === $key) aria-current="page" @endif>{{ $words }} <span class="count {{ in_array($key, ['to-confirm', 'to-pack'], true) && $inStage($key) > 0 ? 'count--due' : '' }}">{{ $inStage($key) }}</span></a>
            @endforeach
        </nav>
        <x-filters :action="route('admin.orders.index', $tenant->id)" search="q" :value="$filters['q']" placeholder="Order, name, phone or city" :keep="['status' => $stage]" label="Filter orders" :selects="[
            ['name' => 'payment', 'label' => 'Payment', 'any' => 'Paid or not', 'value' => $filters['payment'], 'options' => ['paid' => 'Paid', 'unpaid' => 'Unpaid', 'failed' => 'Payment failed', 'refunded' => 'Refunded']],
            ['name' => 'method', 'label' => 'Paid with', 'any' => 'Any way to pay', 'value' => $filters['method'], 'options' => collect(['cod', ...Order::ONLINE_METHODS])->mapWithKeys(fn ($m) => [$m => OrderLabels::method($m)])->all()],
            ['name' => 'days', 'label' => 'Placed', 'any' => 'Any day', 'value' => $filters['days'] ?: '', 'options' => [1 => 'Last 24 hours', 7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days']],
        ]" />

        @if ($orders->isEmpty())
            <div class="empty">
                <h2>{{ $filtered ? 'No orders match' : 'No orders here' }}</h2>
                <p>{{ $filtered ? 'Try fewer words or clear the filters.' : ($emptyText[$stage] ?? 'No orders on this page.') }}</p>
                <a class="btn btn--secondary" href="{{ $stageUrl(null) }}">See all {{ $total }} {{ $ordersWord($total) }}</a>
            </div>
        @else
            <div class="table-wrap">
                <table class="table table--stack orders-table">
                    <caption class="sr-only">{{ $stage ? $stages[$stage][0] : 'All orders' }}, page {{ $orders->currentPage() }} of {{ $orders->lastPage() }}, newest first</caption>
                    <thead>
                        <tr><th scope="col">Order</th><th scope="col">Placed</th><th scope="col">Customer</th><th scope="col">Items</th><th scope="col">Payment</th><th scope="col">Status</th><th scope="col" class="r">Total</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            @php
                                $name = $order->customer?->name ?: ($order->shipping_name ?: 'Guest');
                                $initials = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
                                $units = (int) $order->units;
                                $first = $order->firstItem;
                            @endphp
                            <tr @class(['is-due' => in_array($order->status, ['pending', 'confirmed'], true)])>
                                <td class="o-num" data-label="Order"><x-open :href="route('admin.orders.show', [$tenant->id, $order->id])">{{ $order->order_number }}</x-open></td>
                                <td class="o-date" data-label="Placed">{{ $order->created_at->local()->format('j M, H:i') }}<span>{{ $order->created_at->diffForHumans() }}</span></td>
                                <td class="o-cust" data-label="Customer"><div class="who-cell"><span class="avatar tint-{{ crc32($name) % 6 }}" aria-hidden="true">{{ $initials }}</span><div><strong>{{ $name }}</strong><span>{{ $order->shipping_city ?: '—' }}</span></div></div></td>
                                <td class="o-items" data-label="Items"><div class="items-cell">@if ($first?->product_image_path)<img src="{{ global_asset('storage/'.$first->product_image_path) }}" alt="" width="32" height="32" loading="lazy">@else<span class="items-ph" aria-hidden="true">{{ mb_strtoupper(mb_substr($first?->product_name ?? '?', 0, 1)) }}</span>@endif<span class="items-cell__text"><span class="num">{{ $units }} {{ $units === 1 ? 'item' : 'items' }}</span>@if ($first)<small>{{ $first->product_name }}{{ $first->variantLabel() !== null ? ', '.$first->variantLabel() : '' }}</small>@endif</span></div></td>
                                <td class="o-pay" data-label="Payment">@include('admin.orders.partials.payment', ['order' => $order])</td>
                                <td class="o-status" data-label="Status">@include('admin.orders.partials.status', ['status' => $order->status])</td>
                                <td class="o-total r" data-label="Total">{{ Money::format($order->total_minor, $order->currency ?: 'INR') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $orders->links() }}
        @endif
    @endif
@endsection
