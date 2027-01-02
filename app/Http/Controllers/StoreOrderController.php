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
    /** The tabs of the list: what the merchant does next, over the statuses an order has. */
    private const STAGES = [
        'to-confirm' => ['To confirm', [Order::STATUS_PENDING]],
        'to-pack' => ['To pack', [Order::STATUS_CONFIRMED]],
        'to-ship' => ['To ship', [Order::STATUS_PROCESSING]],
        'on-the-way' => ['On the way', [Order::STATUS_SHIPPED, Order::STATUS_OUT_FOR_DELIVERY]],
        'delivered' => ['Delivered', [Order::STATUS_DELIVERED]],
        'stopped' => ['Cancelled or returned', [Order::STATUS_CANCELLED, Order::STATUS_RETURNED]],
    ];

    private const ROWS = 10;

    public function __construct(private readonly StoreOrderService $orders) {}

    public function index(Request $request, string $tenantId): View
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        // A tab, or one plain status as older links have it.
        $status = $request->string('status')->toString();
        $stage = isset(self::STAGES[$status]) ? $status : collect(self::STAGES)->search(fn (array $s): bool => in_array($status, $s[1], true));
        $filters = [
            'q' => mb_substr($request->string('q')->trim()->toString(), 0, 100),
            'payment' => in_array($request->query('payment'), [Order::PAYMENT_PAID, Order::PAYMENT_UNPAID, Order::PAYMENT_FAILED, Order::PAYMENT_REFUNDED], true) ? $request->query('payment') : '',
            'method' => in_array($request->query('method'), ['cod', ...Order::ONLINE_METHODS], true) ? $request->query('method') : '',
            'days' => in_array($request->query('days'), ['1', '7', '30', '90'], true) ? (int) $request->query('days') : 0,
        ];

        return view('admin.orders.index', ['tenant' => $tenant, 'stage' => $stage ?: null, 'stages' => self::STAGES, 'filters' => $filters]
            + $this->orders->overview($request->user(), $tenant, $stage ? self::STAGES[$stage][1] : null, filters: $filters, perPage: self::ROWS));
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
