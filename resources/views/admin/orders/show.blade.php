@extends('layouts.app')
@section('title', 'Order ' . $order->order_number)
@section('content')
<div class="studio-shell">
    <nav class="studio-nav">
        <a class="studio-logo" href="{{ route('dashboard') }}">Studio</a>
        <div class="studio-links">
            <a href="{{ route('admin.orders.index', $tenant->id) }}">← All orders</a>
        </div>
    </nav>

    <div class="mt-8">
        @if(session('success'))<div class="bg-green-100 text-green-800 px-4 py-3 rounded-lg mb-6 font-semibold text-sm">{{ session('success') }}</div>@endif

        <div class="flex items-start justify-between flex-wrap gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $order->order_number }}</h1>
                <p class="studio-muted text-sm">{{ $order->created_at->format('d M Y, h:i A') }}</p>
            </div>
            <span class="px-3 py-1 rounded text-sm font-bold uppercase
                {{ match($order->status) { 'pending' => 'bg-orange-100 text-orange-800', 'confirmed' => 'bg-green-100 text-green-800', 'shipped','out_for_delivery' => 'bg-blue-100 text-blue-800', 'delivered' => 'bg-green-200 text-green-900', 'cancelled' => 'bg-red-100 text-red-800', default => 'bg-gray-100 text-gray-700' } }}">
                {{ str_replace('_',' ',$order->status) }}
            </span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-6">
                <div class="studio-card p-6">
                    <h2 class="font-bold mb-4">Items</h2>
                    @foreach($order->items as $item)
                        <div class="flex items-center gap-4 py-3 border-b border-gray-100 last:border-0">
                            <div class="w-12 h-12 rounded bg-gray-100 flex items-center justify-center overflow-hidden shrink-0">
                                @if($item->product_image_path)<img src="{{ global_asset('storage/'.$item->product_image_path) }}" class="w-full h-full object-cover">@else<span class="text-lg font-bold text-green-700">{{ mb_strtoupper(mb_substr($item->product_name, 0, 1)) }}</span>@endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="font-semibold text-sm truncate">{{ $item->product_name }}</div>
                                <div class="text-xs studio-muted">{{ $item->quantity }} × ₹{{ number_format($item->unit_price_minor / 100, 2) }}</div>
                            </div>
                            <div class="font-bold text-sm">₹{{ number_format($item->line_total_minor / 100, 2) }}</div>
                        </div>
                    @endforeach
                    <div class="flex justify-between pt-4 font-bold text-lg border-t-2 border-gray-900 mt-2">
                        <span>Total</span><span>₹{{ number_format($order->total_minor / 100, 2) }}</span>
                    </div>
                </div>

                <div class="studio-card p-6">
                    <h2 class="font-bold mb-4">Customer</h2>
                    <p class="text-sm"><strong>{{ $order->customer->name ?? 'N/A' }}</strong><br>{{ $order->customer->email ?? '' }}@if($order->customer->phone)<br>{{ $order->customer->phone }}@endif</p>
                </div>

                <div class="studio-card p-6">
                    <h2 class="font-bold mb-4">Shipping address</h2>
                    <p class="text-sm">{{ $order->shipping_name }}<br>{{ $order->shipping_address }}<br>{{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}<br>Phone: {{ $order->shipping_phone }}</p>
                </div>
            </div>

            <div class="space-y-6">
                <div class="studio-card p-6">
                    <h2 class="font-bold mb-4">Update status</h2>
                    <form method="POST" action="{{ route('admin.orders.update-status', [$tenant->id, $order->id]) }}">
                        @csrf @method('PATCH')
                        <select name="status" class="studio-input mb-3">
                            @foreach($statuses as $s)
                                <option value="{{ $s }}" {{ $order->status === $s ? 'selected' : '' }}>{{ ucfirst(str_replace('_',' ',$s)) }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="note" placeholder="Add a note (optional)" class="studio-input mb-3">
                        <button type="submit" class="studio-button w-full">Update status</button>
                    </form>
                </div>

                <div class="studio-card p-6">
                    <h2 class="font-bold mb-4">Payment</h2>
                    <p class="text-sm">{{ $order->payment_method === 'cod' ? 'Cash on delivery' : 'Online payment' }}<br><strong>{{ ucfirst(str_replace('_', ' ', $order->payment_status)) }}</strong></p>
                    @if($order->payment_reference)<p class="text-xs studio-muted mt-1">Ref: {{ $order->payment_reference }}</p>@endif
                </div>

                <div class="studio-card p-6">
                    <h2 class="font-bold mb-4">Timeline</h2>
                    <div class="space-y-4">
                        @foreach($order->statusHistory as $entry)
                            <div class="border-l-2 border-green-700 pl-3">
                                <div class="text-sm font-bold capitalize">{{ str_replace('_',' ',$entry->status) }}</div>
                                @if($entry->note)<div class="text-xs studio-muted">{{ $entry->note }}</div>@endif
                                <div class="text-xs studio-muted">{{ $entry->created_at->format('d M Y, h:i A') }}@if($entry->changed_by) · {{ $entry->changed_by }}@endif</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
