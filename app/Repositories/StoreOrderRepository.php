<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Order;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Order reads and writes for the merchant's side of one store. Every call runs inside that
 * store's tenant schema and ends tenancy before it returns, so views render on the central
 * connection with everything they need already loaded.
 */
class StoreOrderRepository
{
    public function __construct(private readonly SitePresentationRepository $presentations) {}

    /**
     * One page of orders (optionally one status), the count per status and the time the oldest
     * order still waiting to be packed was placed.
     *
     * @return array{orders: \Illuminate\Contracts\Pagination\LengthAwarePaginator, counts: array<string, int>, oldestToPack: ?string}
     */
    public function overview(Tenant $site, ?string $status, int $perPage = 20): array
    {
        return $this->within($site, function () use ($status, $perPage): array {
            $query = Order::query()
                ->with(['customer:id,name,email', 'firstItem'])
                ->withSum('items as units', 'quantity')
                ->orderByDesc('created_at')
                ->orderByDesc('id');
            if ($status !== null) {
                $query->where('status', $status);
            }

            return [
                'orders' => $query->paginate($perPage)->withQueryString(),
                'counts' => Order::query()->selectRaw('status, count(*) as total')->groupBy('status')
                    ->pluck('total', 'status')->map(static fn ($total): int => (int) $total)->all(),
                'oldestToPack' => Order::query()->where('status', Order::STATUS_CONFIRMED)->min('created_at'),
            ];
        });
    }

    /** What a store without orders still needs: published products and a published site. */
    public function setup(Tenant $site): array
    {
        return $this->within($site, fn (): array => [
            'publishedProducts' => SiteProduct::query()->where('status', 'published')->count(),
            'published' => is_array($this->presentations->readCurrentTenant()['published'] ?? null),
        ]);
    }

    /** The order with its lines, customer and history, plus the store's open-order count. */
    public function find(Tenant $site, int $orderId): array
    {
        return $this->within($site, fn (): array => [
            'order' => Order::query()
                ->with(['items' => fn ($query) => $query->orderBy('id'), 'customer', 'statusHistory'])
                ->findOrFail($orderId),
            'openOrders' => Order::query()->whereIn('status', Order::openStatuses())->count(),
        ]);
    }

    /**
     * Runs $change on the order, locked, inside one transaction in the store's schema.
     *
     * @template T
     * @param  Closure(Order): T  $change
     * @return T
     */
    public function withLockedOrder(Tenant $site, int $orderId, Closure $change): mixed
    {
        return $this->within($site, fn () => DB::transaction(
            fn () => $change(Order::query()->lockForUpdate()->findOrFail($orderId))
        ));
    }

    public function setStatus(Order $order, string $status, ?string $note, string $changedBy): void
    {
        $order->update(['status' => $status]);
        $order->addStatusEntry($status, $note, $changedBy);
    }

    public function markPaid(Order $order, string $note, string $changedBy): void
    {
        $order->update(['payment_status' => Order::PAYMENT_PAID]);
        $order->addStatusEntry((string) $order->status, $note, $changedBy);
    }

    /**
     * Puts the order's quantities back on the products that still exist. Products are locked in
     * id order, the same way checkout locks them, so the two cannot deadlock.
     */
    public function restock(Order $order): void
    {
        $quantities = $order->items()->whereNotNull('product_id')
            ->selectRaw('product_id, sum(quantity) as quantity')->groupBy('product_id')
            ->pluck('quantity', 'product_id');
        if ($quantities->isEmpty()) {
            return;
        }
        $products = SiteProduct::query()->whereKey($quantities->keys()->all())->orderBy('id')->lockForUpdate()->get();
        foreach ($products as $product) {
            $product->increment('stock_quantity', (int) $quantities[$product->id]);
        }
    }

    private function within(Tenant $site, Closure $callback): mixed
    {
        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
