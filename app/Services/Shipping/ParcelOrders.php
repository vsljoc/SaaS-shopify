<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Shipping\Parcel;
use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Repositories\StoreOrderRepository;
use App\Services\Shipping\Carriers\Consignment;
use App\Shipping\ParcelStates as S;
use App\Support\TenantScope;
use Illuminate\Support\Collection;

/** The store's side of a parcel: which orders can be sent, what is in them, and the order's steps as its parcel moves. */
final class ParcelOrders
{
    /** What an unknown product counts as, like the shipping rates of the checkout do. */
    public const GRAMS = 500;

    public function __construct(private readonly StoreOrderRepository $orders) {}

    /** Why this order can't be sent, or null when it can. */
    public static function problem(Order $order): ?string
    {
        $again = in_array($order->status, [Order::STATUS_SHIPPED, Order::STATUS_OUT_FOR_DELIVERY], true) && blank($order->tracking_number);

        return match (true) {
            ! $again && ! in_array($order->status, Order::openStatuses(), true) => 'This order is already sent, finished or cancelled.',
            $order->awaitsPayment() => 'This order is not paid yet. Send it once the payment arrives.',
            filled($order->shipping_country) && ! in_array(mb_strtoupper((string) $order->shipping_country), ['IN', 'IND', 'INDIA'], true) => 'These couriers deliver in India only.',
            preg_match('/^[1-9][0-9]{5}$/', self::pincode($order)) !== 1 => 'The delivery address has no valid 6-digit pincode.',
            self::phone($order) === '' => 'The delivery address has no valid Indian mobile number.',
            blank($order->shipping_name) || mb_strlen(trim((string) $order->shipping_address)) < 3 || blank($order->shipping_city) || blank($order->shipping_state) => 'The delivery address is not complete.',
            (int) $order->total_minor < 100 => 'Couriers need a value of at least ₹1.',
            default => null,
        };
    }

    public static function pincode(Order $order): string
    {
        return (string) preg_replace('/\s+/', '', (string) $order->shipping_postal_code);
    }

    /** The ten digits couriers want; empty when it is no Indian mobile number. */
    public static function phone(Order $order): string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $order->shipping_phone);
        $ten = substr($digits, -10);

        return preg_match('/^[6-9][0-9]{9}$/', $ten) === 1 && in_array(substr($digits, 0, -10), ['', '0', '91', '091', '0091'], true) ? $ten : '';
    }

    /** Cash the courier has to collect. */
    public static function cash(Order $order): int
    {
        return $order->payment_method === 'cod' && $order->payment_status === Order::PAYMENT_UNPAID ? (int) $order->total_minor : 0;
    }

    /** @return array{order: Order, grams: int} */
    public function read(Tenant $site, int $orderId): array
    {
        return TenantScope::run($site, function () use ($orderId): array {
            $order = Order::query()->with(['items', 'customer'])->findOrFail($orderId);

            return ['order' => $order, 'grams' => $this->grams(collect([$order]))[$order->id]];
        });
    }

    /** Call inside the store. @param Collection<int, Order> $orders with items @return array<int, int> weight by order */
    public function grams(Collection $orders): array
    {
        $weights = SiteProduct::query()->whereIn('id', $orders->flatMap->items->pluck('product_id')->filter()->unique())->pluck('weight_grams', 'id');

        return $orders->mapWithKeys(static fn (Order $o): array => [$o->id => max(1, min(50000, (int) $o->items->sum(static fn ($i): int => $i->quantity * ((int) ($weights[$i->product_id] ?? 0) ?: self::GRAMS))))])->all();
    }

    /** The orders that can go out now, oldest first. @return array{orders: Collection<int, Order>, grams: array<int, int>, more: bool} */
    public function waiting(Tenant $site, int $most = 100): array
    {
        $busy = Parcel::query()->live()->where('tenant_id', $site->getKey())->pluck('order_id')->all();

        return TenantScope::run($site, function () use ($busy, $most): array {
            $orders = Order::query()->with(['items', 'customer:id,name'])->whereIn('status', Order::openStatuses())
                ->where(static fn ($q) => $q->where('payment_status', Order::PAYMENT_PAID)->orWhereNotIn('payment_method', Order::ONLINE_METHODS))
                ->when($busy !== [], fn ($q) => $q->whereIntegerNotInRaw('id', $busy))->orderBy('created_at')->orderBy('id')->limit($most + 1)->get();

            return ['orders' => $orders->take($most)->values(), 'grams' => $this->grams($orders), 'more' => $orders->count() > $most];
        });
    }

    public function consignment(Order $order, Parcel $parcel): Consignment
    {
        return new Consignment(
            reference: $parcel->reference, orderedAt: $order->created_at->toImmutable(),
            name: trim((string) $order->shipping_name), phone: self::phone($order), email: (string) ($order->customer?->email ?: 'noreply@example.com'),
            address: trim((string) preg_replace('/\s+/u', ' ', (string) $order->shipping_address)), city: trim((string) $order->shipping_city), state: trim((string) $order->shipping_state), pincode: self::pincode($order),
            items: $order->items->map(static fn ($i): array => ['name' => trim($i->product_name.' '.($i->variantLabel() ?? '')), 'sku' => (string) ($i->sku ?? ''), 'quantity' => (int) $i->quantity, 'minor' => (int) $i->unit_price_minor, 'hsn' => (string) ($i->hsn_code ?? '')])->values()->all(),
            valueMinor: $parcel->value_minor, codMinor: $parcel->cod_minor, grams: $parcel->grams, length: $parcel->length_cm, width: $parcel->width_cm, height: $parcel->height_cm, option: $parcel->option,
        );
    }

    /**
     * Brings the order in step with its parcel. It only ever moves forward, so it can be called again at any time. The
     * notes are read by the shopper.
     */
    public function follow(Parcel $parcel): void
    {
        $site = Tenant::query()->find($parcel->tenant_id);
        if ($site === null) {
            return;
        }
        TenantScope::run($site, fn () => \Illuminate\Support\Facades\DB::transaction(function () use ($parcel): void {
            $order = Order::query()->lockForUpdate()->find($parcel->order_id);
            if ($order === null) {
                return;
            }
            // The shopper needs the name on the van, not through whom it was booked.
            $who = $parcel->carrier ?: $parcel->courierLabel();
            if (in_array($parcel->state, [S::CANCELLED, S::LOST], true)) {
                // Its number leads nowhere now, and the order can be sent again.
                if ($order->tracking_number === $parcel->awb && ! in_array($order->status, [Order::STATUS_DELIVERED, Order::STATUS_RETURNED], true)) {
                    $order->update(['courier' => null, 'tracking_number' => null, 'tracking_url' => null]);
                }

                return;
            }
            if ($order->tracking_number !== $parcel->awb || $order->tracking_url !== $parcel->tracking_url) {
                $order->update(['courier' => $who, 'tracking_number' => $parcel->awb, 'tracking_url' => $parcel->tracking_url]);
            }
            $number = ', tracking number '.$parcel->awb.'.';
            $steps = match ($parcel->state) {
                S::BOOKED => [[Order::STATUS_PROCESSING, 'Booked with '.$who.$number]],
                S::PICKED_UP, S::IN_TRANSIT, S::UNDELIVERED, S::RETURNING => [[Order::STATUS_SHIPPED, 'Shipped with '.$who.$number]],
                S::OUT => [[Order::STATUS_SHIPPED, 'Shipped with '.$who.$number], [Order::STATUS_OUT_FOR_DELIVERY, 'Out for delivery today.']],
                S::DELIVERED => [[Order::STATUS_SHIPPED, 'Shipped with '.$who.$number], [Order::STATUS_DELIVERED, 'Delivered by '.$who.'.']],
                S::RETURNED => [[Order::STATUS_SHIPPED, 'Shipped with '.$who.$number], [Order::STATUS_RETURNED, 'The parcel came back to the store.']],
                default => [],
            };
            foreach ($steps as [$status, $note]) {
                if ($order->canMoveTo($status)) {
                    $this->orders->setStatus($order, $status, $note, $who);
                }
            }
        }));
    }
}
