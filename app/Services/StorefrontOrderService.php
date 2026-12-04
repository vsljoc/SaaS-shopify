<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Repositories\StorefrontOrderRepository;
use App\Support\OrderLabels;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/** The signed-in customer's orders: lists, detail and the tracking timeline. */
class StorefrontOrderService
{
    public function __construct(private readonly StorefrontOrderRepository $orders) {}

    public function paginate(Customer $customer, int $perPage = 10): LengthAwarePaginator
    {
        return $this->orders->paginateForCustomer($customer->id, $perPage);
    }

    public function recent(Customer $customer, int $limit = 3): Collection
    {
        return $this->orders->recentForCustomer($customer->id, $limit);
    }

    public function find(Customer $customer, string $orderNumber): Order
    {
        return $this->orders->findForCustomer($orderNumber, $customer->id);
    }

    /**
     * Recorded steps oldest first, then the steps still to come on the usual path
     * (none once an order is delivered, cancelled or returned).
     *
     * @return list<array{label: string, note: ?string, at: ?\DateTimeInterface, state: string}>
     *         state: done | current | upcoming | stopped
     */
    public function timeline(Order $order): array
    {
        $history = $order->statusHistory;
        $steps = [];
        $previous = null;
        foreach ($history as $entry) {
            // Entries that keep the same status (e.g. "Cash payment received") are notes on that
            // step, not a new step: fold their note into it.
            if ($previous === $entry->status && $steps !== []) {
                $step = array_pop($steps);
                $step['note'] = trim(implode(' ', array_filter([$step['note'], $entry->note])));
                $steps[] = $step;
                continue;
            }
            $stopped = in_array($entry->status, [Order::STATUS_CANCELLED, Order::STATUS_RETURNED], true);
            $steps[] = [
                'label' => OrderLabels::step($entry->status),
                'note' => $entry->note,
                'at' => $entry->created_at,
                'state' => $stopped ? 'stopped' : 'done',
            ];
            $previous = $entry->status;
        }
        if ($steps !== [] && $steps[array_key_last($steps)]['state'] === 'done') {
            $steps[array_key_last($steps)]['state'] = 'current';
        }

        // Steps still to come on the order's usual path (Order::FLOW); none once it has left it.
        $position = array_search($order->status, Order::FLOW, true);
        if ($position !== false) {
            foreach (array_slice(Order::FLOW, $position + 1) as $status) {
                $steps[] = ['label' => OrderLabels::step($status), 'note' => null, 'at' => null, 'state' => 'upcoming'];
            }
        }

        return $steps;
    }
}
