<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Tenant\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Stancl\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;

class StoreOrderController extends Controller
{
    public function __construct(private readonly Tenancy $tenancy) {}

    public function index(Request $request, string $tenantId): Response
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        return $this->withinTenant($tenant, function () use ($tenant, $request) {
            $status = $request->query('status');
            $query = Order::with('customer')->orderByDesc('created_at');
            if ($status && in_array($status, Order::statuses())) {
                $query->where('status', $status);
            }
            $orders = $query->paginate(20);
            $counts = Order::selectRaw('status, count(*) as cnt')->groupBy('status')->pluck('cnt', 'status');

            return response()->view('admin.orders.index', compact('tenant', 'orders', 'counts', 'status'));
        });
    }

    public function show(Request $request, string $tenantId, int $orderId): Response
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        return $this->withinTenant($tenant, function () use ($tenant, $orderId) {
            $order = Order::with(['items', 'customer', 'statusHistory'])->findOrFail($orderId);
            $statuses = Order::statuses();

            return response()->view('admin.orders.show', compact('tenant', 'order', 'statuses'));
        });
    }

    public function updateStatus(Request $request, string $tenantId, int $orderId): RedirectResponse
    {
        $tenant = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $tenant);

        $request->validate([
            'status' => ['required', 'in:' . implode(',', Order::statuses())],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->withinTenant($tenant, function () use ($request, $tenant, $orderId) {
            $order = Order::findOrFail($orderId);
            $newStatus = $request->input('status');
            $order->update(['status' => $newStatus]);
            $order->addStatusEntry($newStatus, $request->input('note'), Auth::user()->name ?? 'Admin');

            return redirect()->route('admin.orders.show', [$tenant->id, $order->id])
                ->with('success', 'Order status updated');
        });
    }

    private function withinTenant(Tenant $tenant, \Closure $callback): mixed
    {
        try {
            $this->tenancy->initialize($tenant);
            return $callback();
        } finally {
            if ($this->tenancy->initialized) {
                $this->tenancy->end();
            }
        }
    }
}
