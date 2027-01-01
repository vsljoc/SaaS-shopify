<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePaymentSettingsRequest;
use App\Models\Tenant;
use App\Payments\GatewayException;
use App\Payments\Gateways;
use App\Services\PaymentSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The keys of one store at the payment providers. The store comes from the route (the admin runs on the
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
            'cod' => $this->settings->cod($request->user(), $tenant),
        ]);
    }

    /** Cash on delivery: on/off, a fee and a maximum order value (rupees; ₹ and commas accepted). */
    public function updateCod(Request $request, string $tenantId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $request->merge(array_map([\App\Support\Rupees::class, 'normalize'], $request->only(['fee', 'max_order'])));
        $data = $request->validateWithBag('cod', [
            'enabled' => ['nullable', 'boolean'],
            'fee' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'max_order' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
        ], ['fee.regex' => 'Enter the fee in rupees, like 49.', 'max_order.regex' => 'Enter an amount in rupees, like 10,000, or leave it empty for no limit.']);
        $minor = static fn (mixed $v): ?int => $v === null || $v === '' ? null : \App\Support\Rupees::toMinor((string) $v);
        $this->settings->saveCod($request->user(), $tenant, [
            'enabled' => $request->boolean('enabled'),
            'fee_minor' => $minor($data['fee'] ?? null) ?? 0,
            'max_order_minor' => $minor($data['max_order'] ?? null),
        ]);

        return redirect()->route('admin.payment-settings', $tenant->id)->with('status', $request->boolean('enabled') ? 'Cash on delivery settings saved.' : 'Cash on delivery is switched off.');
    }

    /** Tries the saved keys at the provider. No money moves. */
    public function check(Request $request, string $tenantId, string $provider): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $back = redirect()->to(route('admin.payment-settings', $tenant->id).'#'.$provider.'-h');
        try {
            $this->settings->check($request->user(), $tenant, $provider);
        } catch (GatewayException $refused) {
            return $back->withErrors(['api_key' => $refused->getMessage()], $provider);
        }

        return $back->with('status', Gateways::label($provider).' accepts your keys.');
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
            '%s settings saved. %s mode, %d of %d keys saved.',
            $summary['label'], $summary['is_test_mode'] ? 'Test' : 'Live', $summary['saved_count'], count($summary['fields']),
        ));
    }
}
