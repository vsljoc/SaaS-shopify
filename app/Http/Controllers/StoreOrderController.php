<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateOrderStatusRequest;
use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Services\StoreOrderService;
use App\Support\OrderLabels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The merchant's orders. Data is read inside the store's schema by StoreOrderService and the
 * views render afterwards on the central connection.
 */
class StoreOrderController extends Controller
{
    public function __construct(private readonly StoreOrderService $orders) {}

    public function index(Request $request, string $tenantId): View
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        $status = $request->query('status');
        $status = is_string($status) && in_array($status, Order::statuses(), true) ? $status : null;

        return view('admin.orders.index', ['tenant' => $tenant, 'status' => $status]
            + $this->orders->overview($request->user(), $tenant, $status));
    }

    public function show(Request $request, string $tenantId, int $orderId): View
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        return view('admin.orders.show', ['tenant' => $tenant]
            + $this->orders->find($request->user(), $tenant, $orderId));
    }

    public function ship(\App\Http\Requests\ShipOrderRequest $request, string $tenantId, int $orderId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);
        $order = $this->orders->ship($request->user(), $tenant, $orderId, $request->validated());

        return redirect()->route('admin.orders.show', [$tenant->id, $orderId])->with('status', 'Order '.$order->order_number.' is marked as shipped. The customer can follow it from their order page.');
    }

    public function updateStatus(UpdateOrderStatusRequest $request, string $tenantId, int $orderId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        $order = $this->orders->changeStatus(
            $request->user(), $tenant, $orderId, $request->validated('status'), $request->validated('note'),
        );

        return redirect()->route('admin.orders.show', [$tenant->id, $order->id])
            ->with('status', $order->order_number.' is now '.OrderLabels::status($order->status).'.');
    }

    public function refund(Request $request, string $tenantId, int $orderId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        $this->orders->refund($request->user(), $tenant, $orderId);

        return redirect()->route('admin.orders.show', [$tenant->id, $orderId])->with('status', 'The refund is on its way. Banks usually need 5 to 7 working days.');
    }

    public function invoice(Request $request, string $tenantId, int $orderId, \App\Services\InvoiceService $invoices): View
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        return view('storefront.orders.invoice', \App\Support\TenantScope::run($tenant, fn (): array => $invoices->of(\App\Models\Tenant\Order::query()->findOrFail($orderId)))
            + ['back' => route('admin.orders.show', [$tenant->id, $orderId])]);
    }

    public function markPaid(Request $request, string $tenantId, int $orderId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        $order = $this->orders->markPaid($request->user(), $tenant, $orderId);

        return redirect()->route('admin.orders.show', [$tenant->id, $order->id])
            ->with('status', $order->order_number.' is marked as paid.');
    }
}
