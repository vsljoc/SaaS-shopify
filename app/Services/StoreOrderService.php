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

    /** $page null: the one in the address of this request. */
    public function overview(User $actor, Tenant $site, string|array|null $status, ?int $page = null, array $filters = [], int $perPage = 20): array
    {
        $this->authorize($actor, $site);
        $overview = $this->orders->overview($site, $status, $perPage, $page, $filters);
        $overview['openOrders'] = array_sum(array_intersect_key($overview['counts'], array_flip(Order::openStatuses())));
        $overview['setup'] = $overview['counts'] === [] ? $this->orders->setup($site) : null;

        return $overview;
    }

    public function find(User $actor, Tenant $site, int $orderId): array
    {
        $this->authorize($actor, $site);
        $found = $this->orders->find($site, $orderId);

        return $found + [
            'parcel' => \App\Services\Shipping\Parcels::of($site, $orderId),
            'parcelLog' => app(\App\Services\Shipping\ParcelLog::class)->ofOrder((string) $site->getKey(), $orderId, most: 200),
            'payments' => $found['order']->payments->map(static fn (\App\Models\Tenant\OrderPayment $p): array => [
                'provider_label' => Order::PROVIDER_LABELS[$p->provider] ?? ucfirst($p->provider),
                'status' => $p->status, 'amount_minor' => (int) $p->amount_minor, 'mode' => $p->mode,
                'gateway_payment_id' => $p->gateway_payment_id, 'error' => $p->error, 'created_at' => $p->created_at,
            ])->all(),
            'couriers' => \App\Shipping\Couriers::forViews(),
            'canInvoice' => \App\Support\TenantScope::run($site, fn (): bool => app(InvoiceService::class)->possible($found['order'])),
        ];
    }

    /**
     * Mark as shipped (or correct the tracking of a shipped order): courier, tracking number and
     * address; the shopper sees them on their order page.
     *
     * @param  array{courier: string, courier_other: ?string, tracking_number: ?string, tracking_url: ?string}  $data
     */
    public function ship(User $actor, Tenant $site, int $orderId, array $data): Order
    {
        $this->authorize($actor, $site);
        if ($parcel = \App\Services\Shipping\Parcels::underWay($site, $orderId)) {
            throw ValidationException::withMessages(['courier' => 'This order has a parcel with '.$parcel->courierLabel().'. Cancel that parcel first.']);
        }

        return $this->orders->withLockedOrder($site, $orderId, function (Order $order) use ($actor, $data): Order {
            $alreadyShipped = in_array($order->status, [Order::STATUS_SHIPPED, Order::STATUS_OUT_FOR_DELIVERY], true);
            if (! $alreadyShipped && ! $order->canMoveTo(Order::STATUS_SHIPPED)) {
                throw ValidationException::withMessages(['courier' => $this->refusal($order, Order::STATUS_SHIPPED)]);
            }
            if ($order->awaitsPayment()) {
                throw ValidationException::withMessages(['courier' => 'This order is not paid yet. Ship it once the payment arrives.']);
            }
            $key = $data['courier'];
            $courier = $key === 'other' ? trim((string) $data['courier_other']) : \App\Shipping\Couriers::LIST[$key][0];
            $number = trim((string) ($data['tracking_number'] ?? ''));
            $url = trim((string) ($data['tracking_url'] ?? '')) ?: \App\Shipping\Couriers::trackingUrl($key, $number);
            $order->update(['courier' => $courier, 'tracking_number' => $number !== '' ? $number : null, 'tracking_url' => $url]);
            $note = trim('Shipped with '.$courier.($number !== '' ? ', tracking number '.$number : '').'.');
            if ($alreadyShipped) {
                $order->addStatusEntry((string) $order->status, 'Tracking updated: '.$note, $actor->name);
            } else {
                $this->orders->setStatus($order, Order::STATUS_SHIPPED, $note, $actor->name);
            }

            return $order;
        });
    }

    /** @throws ValidationException on status when the move is not allowed from the current status */
    public function changeStatus(User $actor, Tenant $site, int $orderId, string $status, ?string $note): Order
    {
        $this->authorize($actor, $site);
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        if ($status === Order::STATUS_CANCELLED && ($parcel = \App\Services\Shipping\Parcels::underWay($site, $orderId))) {
            throw ValidationException::withMessages(['status' => 'This order has a parcel with '.$parcel->courierLabel().'. Cancel the parcel first, then the order.']);
        }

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

    /** Sends the whole amount back through the gateway it was paid with. @throws ValidationException when the gateway refuses */
    public function refund(User $actor, Tenant $site, int $orderId): void
    {
        $this->authorize($actor, $site);
        tenancy()->initialize($site);
        try {
            app(\App\Payments\PaymentService::class)->refund(Order::query()->with('customer')->findOrFail($orderId), $actor->name);
        } catch (\App\Payments\GatewayException $refused) {
            throw ValidationException::withMessages(['payment' => $refused->getMessage()]);
        } finally {
            tenancy()->end();
        }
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
