<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\InitializeActiveTenant;
use App\Models\Tenant;
use App\Models\Tenant\PaymentGatewaySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class StorePaymentSettingsController extends Controller
{
    public function edit(Request $request, InitializeActiveTenant $initialize, string $tenantId): Response
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        return $initialize->handle($request, function () use ($tenant) {
            $razorpay = PaymentGatewaySetting::firstOrCreate(['provider' => 'razorpay'], ['is_test_mode' => true]);
            $stripe = PaymentGatewaySetting::firstOrCreate(['provider' => 'stripe'], ['is_test_mode' => true]);

            return response()->view('admin.payment-settings', compact('tenant', 'razorpay', 'stripe'));
        });
    }

    public function update(Request $request, InitializeActiveTenant $initialize, string $tenantId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        $request->validate([
            'provider' => ['required', 'in:razorpay,stripe'],
            'is_active' => ['nullable', 'boolean'],
            'is_test_mode' => ['nullable', 'boolean'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'api_secret' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
        ]);

        return $initialize->handle($request, function () use ($request, $tenant) {
            PaymentGatewaySetting::updateOrCreate(
                ['provider' => $request->input('provider')],
                [
                    'is_active' => $request->boolean('is_active'),
                    'is_test_mode' => $request->boolean('is_test_mode', true),
                    'api_key' => $request->input('api_key'),
                    'api_secret' => $request->input('api_secret'),
                    'webhook_secret' => $request->input('webhook_secret'),
                ]
            );

            return redirect()->route('admin.payment-settings', $tenant->id)
                ->with('success', 'Payment settings saved');
        });
    }
}
