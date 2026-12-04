<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant\Order;
use App\Models\Tenant\OrderItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Order reads and writes for the shopper's side of the current tenant's store.
 * Every read is scoped to the signed-in customer.
 */
class StorefrontOrderRepository
{
    public function paginateForCustomer(int $customerId, int $perPage = 10): LengthAwarePaginator
    {
        return $this->forCustomer($customerId)->paginate($perPage);
    }

    public function recentForCustomer(int $customerId, int $limit = 3): Collection
    {
        return $this->forCustomer($customerId)->limit($limit)->get();
    }

    /** With items and the status history oldest first, for tracking. */
    public function findForCustomer(string $orderNumber, int $customerId): Order
    {
        return Order::query()
            ->where('order_number', $orderNumber)
            ->where('customer_id', $customerId)
            ->with([
                'items' => fn ($query) => $query->orderBy('id'),
                'items.product:id,slug,status',
                'statusHistory' => fn ($query) => $query->reorder()->orderBy('created_at')->orderBy('id'),
            ])
            ->firstOrFail();
    }

    public function create(array $attributes): Order
    {
        return Order::create($attributes);
    }

    public function addItem(Order $order, array $attributes): OrderItem
    {
        return OrderItem::create(['order_id' => $order->id] + $attributes);
    }

    public function orderContainsProduct(Order $order, int $productId): bool
    {
        return $order->items()->where('product_id', $productId)->exists();
    }

    private function forCustomer(int $customerId): Builder
    {
        return Order::query()
            ->where('customer_id', $customerId)
            ->withSum('items as units', 'quantity')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
