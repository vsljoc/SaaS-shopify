@extends('layouts.admin', ['shellSite' => $tenant, 'nav' => 'orders', 'navCounts' => ['orders' => $openOrders]])
@use('App\Models\Tenant\Order')
@use('App\Support\Money')
@use('App\Support\OrderLabels')
@use('Illuminate\Support\Carbon')
@section('title', 'Orders · '.$tenant->store_name)
@section('top', $tenant->store_name)

@php
    $total = array_sum($counts);
    $count = fn (string $s): int => $counts[$s] ?? 0;
    $ordersWord = fn (int $n): string => $n === 1 ? 'order' : 'orders';
    $statusUrl = fn (?string $s): string => route('admin.orders.index', array_filter([$tenant->id, 'status' => $s]));
    $oldest = $oldestToPack ? Carbon::parse($oldestToPack) : null;
    $emptyText = [
        'pending' => 'Cash on delivery orders wait here until you confirm them. Orders paid online skip this step and arrive as Confirmed.',
        'confirmed' => 'Nothing is waiting to be packed.',
        'processing' => 'No orders are being packed right now.',
        'shipped' => 'No orders are with the courier.',
        'out_for_delivery' => 'No orders are out for delivery.',
        'delivered' => 'No orders have been delivered yet.',
        'cancelled' => 'No orders have been cancelled.',
        'returned' => 'No orders have been returned.',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Orders</h1>
            @if ($total > 0)
                <p>Every order placed on <span class="nowrap">{{ $tenant->platform_host }}</span>, newest first.</p>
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
        {{-- The question this screen answers first: which orders need me now? --}}
        <section aria-labelledby="needs-h">
            <h2 class="sr-only" id="needs-h">Waiting on you</h2>
            <div class="kpis needs">
                <div>
                    <a href="{{ $statusUrl('pending') }}" class="kpi__label">To confirm<x-icon name="arrow-right" /></a>
                    <div class="kpi__value {{ $count('pending') > 0 ? 'is-due' : '' }}">{{ $count('pending') }} <small>{{ $ordersWord($count('pending')) }}</small></div>
                    <div class="kpi__note">Cash on delivery orders start here.</div>
                </div>
                <div>
                    <a href="{{ $statusUrl('confirmed') }}" class="kpi__label">To pack<x-icon name="arrow-right" /></a>
                    <div class="kpi__value {{ $count('confirmed') > 0 ? 'is-due' : '' }}">{{ $count('confirmed') }} <small>{{ $ordersWord($count('confirmed')) }}</small></div>
                    <div class="kpi__note">{{ $oldest ? 'Confirmed. Oldest placed '.$oldest->local()->format('j M, H:i').'.' : 'Confirmed orders wait here to be packed.' }}</div>
                </div>
                <div>
                    <a href="{{ $statusUrl('processing') }}" class="kpi__label">To ship<x-icon name="arrow-right" /></a>
                    <div class="kpi__value">{{ $count('processing') }} <small>{{ $ordersWord($count('processing')) }}</small></div>
                    <div class="kpi__note">Processing. Mark them shipped when they leave.</div>
                </div>
            </div>
        </section>

        <nav class="tabs" aria-label="Filter orders by status" style="margin-bottom:8px">
            <a href="{{ $statusUrl(null) }}" @if ($status === null) aria-current="page" @endif>All <span class="count">{{ $total }}</span></a>
            @foreach (Order::statuses() as $s)
                <a href="{{ $statusUrl($s) }}" @if ($status === $s) aria-current="page" @endif>{{ OrderLabels::status($s) }} <span class="count {{ in_array($s, ['pending', 'confirmed'], true) && $count($s) > 0 ? 'count--due' : '' }}">{{ $count($s) }}</span></a>
            @endforeach
        </nav>

        @if ($orders->isEmpty())
            <div class="empty" style="margin-top:16px">
                <h2>No {{ $status ? mb_strtolower(OrderLabels::status($status)) : '' }} orders</h2>
                <p>{{ $emptyText[$status] ?? 'No orders on this page.' }}</p>
                <a class="btn btn--secondary" href="{{ $statusUrl(null) }}">See all {{ $total }} {{ $ordersWord($total) }}</a>
            </div>
        @else
            <div class="table-wrap">
                <table class="table table--stack orders-table">
                    <caption class="sr-only">{{ $status ? OrderLabels::status($status).' orders' : 'All orders' }}, page {{ $orders->currentPage() }} of {{ $orders->lastPage() }}, newest first</caption>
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
                                <td class="o-num" data-label="Order"><a class="row-link" href="{{ route('admin.orders.show', [$tenant->id, $order->id]) }}">{{ $order->order_number }}</a></td>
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

            <div class="pagination">
                <p>Showing <span class="num">{{ $orders->firstItem() }}</span> to <span class="num">{{ $orders->lastItem() }}</span> of <span class="num">{{ $orders->total() }}</span> {{ $ordersWord($orders->total()) }}</p>
                @if ($orders->hasPages())
                    <nav class="pager" aria-label="Pages">
                        @if ($orders->onFirstPage())
                            <span class="btn btn--secondary btn--sm" aria-disabled="true">Previous</span>
                        @else
                            <a class="btn btn--secondary btn--sm" href="{{ $orders->previousPageUrl() }}" rel="prev">Previous</a>
                        @endif
                        @if ($orders->hasMorePages())
                            <a class="btn btn--secondary btn--sm" href="{{ $orders->nextPageUrl() }}" rel="next">Next</a>
                        @else
                            <span class="btn btn--secondary btn--sm" aria-disabled="true">Next</span>
                        @endif
                    </nav>
                @endif
            </div>
        @endif
    @endif
@endsection
