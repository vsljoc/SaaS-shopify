@extends('layouts.app')
@section('title', 'Payment settings · ' . $tenant->store_name)
@section('content')
<div class="studio-shell">
    <nav class="studio-nav">
        <a class="studio-logo" href="{{ route('dashboard') }}">Studio</a>
        <div class="studio-links">
            <a href="{{ route('sites.design', $tenant->id) }}">Design</a>
            <a href="{{ route('sites.products', $tenant->id) }}">Products</a>
            <a href="{{ route('admin.orders.index', $tenant->id) }}">Orders</a>
            <a href="{{ route('admin.payment-settings', $tenant->id) }}" style="color:#145b42;text-decoration:underline">Payments</a>
        </div>
    </nav>

    <div class="mt-8 max-w-2xl">
        <h1 class="text-2xl font-bold mb-2">Payment settings</h1>
        <p class="studio-muted text-sm mb-8">Configure payment gateways for {{ $tenant->store_name }}. Currently running against a mock gateway — enter your real API keys when ready.</p>

        @if(session('success'))<div class="bg-green-100 text-green-800 px-4 py-3 rounded-lg mb-6 font-semibold text-sm">{{ session('success') }}</div>@endif

        @foreach([['Razorpay', 'razorpay', $razorpay], ['Stripe', 'stripe', $stripe]] as [$label, $provider, $setting])
            <div class="studio-card p-6 mb-6">
                <h2 class="font-bold text-lg mb-4">{{ $label }}</h2>
                <form method="POST" action="{{ route('admin.payment-settings.update', $tenant->id) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="provider" value="{{ $provider }}">

                    <div class="flex items-center gap-4 mb-4">
                        <label class="flex items-center gap-2 text-sm font-semibold">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ $setting->is_active ? 'checked' : '' }} class="accent-green-800 w-4 h-4"> Active
                        </label>
                        <label class="flex items-center gap-2 text-sm font-semibold">
                            <input type="hidden" name="is_test_mode" value="0">
                            <input type="checkbox" name="is_test_mode" value="1" {{ $setting->is_test_mode ? 'checked' : '' }} class="accent-green-800 w-4 h-4"> Test mode
                        </label>
                    </div>

                    <label class="studio-label">API Key</label>
                    <input type="text" name="api_key" class="studio-input mb-3" placeholder="{{ $setting->api_key ? '••••••••' : 'Enter API key' }}" autocomplete="off">

                    <label class="studio-label">API Secret</label>
                    <input type="password" name="api_secret" class="studio-input mb-3" placeholder="{{ $setting->api_secret ? '••••••••' : 'Enter API secret' }}" autocomplete="off">

                    <label class="studio-label">Webhook Secret</label>
                    <input type="password" name="webhook_secret" class="studio-input mb-4" placeholder="{{ $setting->webhook_secret ? '••••••••' : 'Enter webhook secret' }}" autocomplete="off">

                    <button type="submit" class="studio-button">Save {{ $label }} settings</button>
                </form>
            </div>
        @endforeach

        <div class="studio-card p-6 bg-amber-50 border-amber-200">
            <p class="text-sm"><strong>Mock gateway active.</strong> All payments are simulated. No real charges occur until you enter real API keys and disable test mode.</p>
        </div>
    </div>
</div>
@endsection
