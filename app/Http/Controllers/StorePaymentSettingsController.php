<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePaymentSettingsRequest;
use App\Models\Tenant;
use App\Services\PaymentSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Razorpay and Stripe keys for one store. The store comes from the route (the admin runs on the
 * central host), and the page only ever receives "saved" flags for the secrets.
 */
class StorePaymentSettingsController extends Controller
{
    public function __construct(private readonly PaymentSettingsService $settings) {}

    public function edit(Request $request, string $tenantId): View
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        return view('admin.payment-settings', [
            'tenant' => $tenant,
            'providers' => $this->settings->overview($request->user(), $tenant),
        ]);
    }

    public function update(UpdatePaymentSettingsRequest $request, string $tenantId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $provider = (string) $request->validated('provider');

        try {
            $summary = $this->settings->save($request->user(), $tenant, $request->validated());
        } catch (ValidationException $invalid) {
            // Same as a failed form request: errors in the provider's bag, secrets never flashed.
            return redirect()->route('admin.payment-settings', $tenant->id)
                ->withErrors($invalid->errors(), $provider)
                ->withInput($request->except(PaymentSettingsService::SECRETS));
        }

        return redirect()->route('admin.payment-settings', $tenant->id)->with('status', sprintf(
            '%s settings saved. %s mode, %d of 3 keys saved.',
            $summary['label'], $summary['is_test_mode'] ? 'Test' : 'Live', $summary['saved_count'],
        ));
    }
}
