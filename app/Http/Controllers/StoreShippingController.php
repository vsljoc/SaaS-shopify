<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateShippingSettingsRequest;
use App\Models\Tenant;
use App\Services\StoreShippingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Store → Shipping: Studio shipping or the store's own rates, delivery area and estimate. */
class StoreShippingController extends Controller
{
    public function __construct(private readonly StoreShippingService $shipping) {}

    public function edit(Request $request, string $tenantId): View
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        return view('admin.shipping-settings', ['tenant' => $tenant] + $this->shipping->page($request->user(), $tenant));
    }

    public function update(UpdateShippingSettingsRequest $request, string $tenantId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $this->shipping->save($request->user(), $tenant, $request->document());

        return redirect()->route('admin.shipping-settings', $tenant->id)->with('status', 'Shipping settings saved. Checkout uses them from the next order.');
    }
}
