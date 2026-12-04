<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Repositories\StoreOrderRepository;
use App\Support\OrderLabels;
use Illuminate\Validation\ValidationException;

/**
 * The merchant's order desk: the list, one order, and the changes a merchant may make. The
 * allowed status moves live on the Order model; cancelling puts the stock back in the same
 * transaction and never moves money.
 */
class StoreOrderService
{
    public function __construct(private readonly StoreOrderRepository $orders) {}

    public function overview(User $actor, Tenant $site, ?string $status): array
    {
        $this->authorize($actor, $site);
        $overview = $this->orders->overview($site, $status);
        $overview['openOrders'] = array_sum(array_intersect_key($overview['counts'], array_flip(Order::openStatuses())));
        $overview['setup'] = $overview['counts'] === [] ? $this->orders->setup($site) : null;

        return $overview;
    }

    public function find(User $actor, Tenant $site, int $orderId): array
    {
        $this->authorize($actor, $site);

        return $this->orders->find($site, $orderId);
    }

    /** @throws ValidationException on status when the move is not allowed from the current status */
    public function changeStatus(User $actor, Tenant $site, int $orderId, string $status, ?string $note): Order
    {
        $this->authorize($actor, $site);
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        return $this->orders->withLockedOrder($site, $orderId, function (Order $order) use ($actor, $status, $note): Order {
            if (! $order->canMoveTo($status)) {
                throw ValidationException::withMessages(['status' => $this->refusal($order, $status)]);
            }
            $this->orders->setStatus($order, $status, $note, $actor->name);
            if ($status === Order::STATUS_CANCELLED) {
                $this->orders->restock($order);
            }

            return $order;
        });
    }

    /** @throws ValidationException on payment when the order is not unpaid cash on delivery */
    public function markPaid(User $actor, Tenant $site, int $orderId): Order
    {
        $this->authorize($actor, $site);

        return $this->orders->withLockedOrder($site, $orderId, function (Order $order) use ($actor): Order {
            if (! $order->canBeMarkedPaid()) {
                throw ValidationException::withMessages([
                    'payment' => 'Only an unpaid cash on delivery order that is still going ahead can be marked as paid.',
                ]);
            }
            $this->orders->markPaid($order, 'Cash payment received', $actor->name);

            return $order;
        });
    }

    private function refusal(Order $order, string $status): string
    {
        $from = OrderLabels::status($order->status);
        if (Order::nextStatuses((string) $order->status) === []) {
            return $from.' orders stay as they are.';
        }

        return 'This order is '.mb_strtolower($from).', so it can’t move to '.mb_strtolower(OrderLabels::status($status)).'.';
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($site->site_type === 'ecommerce', 404);
        abort_unless($actor->can('manage', $site), 403);
    }
}
