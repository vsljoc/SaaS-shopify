@extends('layouts.app')
@section('title', 'Orders · ' . $tenant->store_name)
@section('content')
<div class="studio-shell">
    <nav class="studio-nav">
        <a class="studio-logo" href="{{ route('dashboard') }}">Studio</a>
        <div class="studio-links">
            <a href="{{ route('sites.design', $tenant->id) }}">Design</a>
            <a href="{{ route('sites.products', $tenant->id) }}">Products</a>
            <a href="{{ route('admin.orders.index', $tenant->id) }}" style="color:#145b42;text-decoration:underline">Orders</a>
            <a href="{{ route('admin.payment-settings', $tenant->id) }}">Payments</a>
        </div>
    </nav>

    <div class="mt-8">
        <h1 class="text-2xl font-bold mb-6">Orders</h1>

        <div class="flex flex-wrap gap-2 mb-6">
            <a href="{{ route('admin.orders.index', $tenant->id) }}" class="px-3 py-1 rounded-full text-sm font-semibold {{ !$status ? 'bg-green-800 text-white' : 'bg-white border border-gray-300 text-gray-700' }}">
                All ({{ $counts->sum() }})
            </a>
            @foreach(['pending','confirmed','processing','shipped','out_for_delivery','delivered','cancelled'] as $s)
                <a href="{{ route('admin.orders.index', [$tenant->id, 'status' => $s]) }}" class="px-3 py-1 rounded-full text-sm font-semibold {{ $status === $s ? 'bg-green-800 text-white' : 'bg-white border border-gray-300 text-gray-700' }}">
                    {{ ucfirst(str_replace('_',' ',$s)) }} ({{ $counts[$s] ?? 0 }})
                </a>
            @endforeach
        </div>

        @forelse($orders as $order)
            <a href="{{ route('admin.orders.show', [$tenant->id, $order->id]) }}" class="studio-card block p-5 mb-3 no-underline hover:border-green-700 transition-colors" style="text-decoration:none;color:inherit">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div>
                        <span class="font-bold">{{ $order->order_number }}</span>
                        <span class="studio-muted text-sm ml-3">{{ $order->created_at->format('d M Y, h:i A') }}</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-bold">₹{{ number_format($order->total_minor / 100, 2) }}</span>
                        <span class="px-2 py-0.5 rounded text-xs font-bold uppercase
                            {{ match($order->status) { 'pending' => 'bg-orange-100 text-orange-800', 'confirmed' => 'bg-green-100 text-green-800', 'shipped','out_for_delivery' => 'bg-blue-100 text-blue-800', 'delivered' => 'bg-green-200 text-green-900', 'cancelled' => 'bg-red-100 text-red-800', default => 'bg-gray-100 text-gray-700' } }}">
                            {{ str_replace('_',' ',$order->status) }}
                        </span>
                    </div>
                </div>
                <div class="text-sm studio-muted mt-1">{{ $order->customer->name ?? 'Guest' }} · {{ $order->customer->email ?? '' }} · {{ $order->items()->count() }} item(s)</div>
            </a>
        @empty
            <div class="text-center py-16 studio-muted">No orders yet</div>
        @endforelse

        <div class="mt-6">{{ $orders->withQueryString()->links() }}</div>
    </div>
</div>
@endsection
