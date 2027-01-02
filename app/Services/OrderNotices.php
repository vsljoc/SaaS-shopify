<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\NewOrder;
use App\Models\Tenant;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Support\Money;
use App\Services\Push\Alerts;
use App\Site\Sections\SectionView;
use Throwable;

/**
 * Tells the store's owner about an order they can act on: at once for cash on delivery, and when the money arrived for
 * an online payment. Runs inside the store; the email leaves after the response. It never stops a sale.
 */
final class OrderNotices
{
    public function __construct(private readonly SiteMailService $mail, private readonly ToolSwitches $switches) {}

    public function placed(Order $order): void
    {
        try {
            $store = tenancy()->tenant;
            if ($store instanceof Tenant) {
                $this->push($store, $order);
            }
            $to = $store instanceof Tenant ? $this->ownerEmail($store) : null;
            if ($to === null) {
                return;
            }
            $notice = $this->notice($store, $order->loadMissing(['items', 'customer']));
            defer(fn () => rescue(fn () => $this->mail->send($store, $to, $notice)))->always();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function push(Tenant $store, Order $order): void
    {
        $total = Money::format($order->total_minor, (string) ($order->currency ?: 'INR'));
        $name = (string) $store->store_name;
        [$title, $body] = match (true) {
            $order->status === Order::STATUS_CANCELLED => ['Paid after it was cancelled: '.$order->order_number, $total.' at '.$name.'. Please refund it.'],
            $order->payment_status === Order::PAYMENT_PAID => ['New order at '.$name.': '.$total, $order->order_number.', paid'],
            $order->payment_method === 'cod' => ['New order at '.$name.': '.$total, $order->order_number.', cash on delivery'],
            default => ['New order at '.$name.': '.$total, $order->order_number.', not paid yet'],
        };
        Alerts::site($store, 'orders', $title, $body, Alerts::path('admin.orders.show', ['tenantId' => $store->getKey(), 'orderId' => $order->id]), 'order-'.$store->getKey().'-'.$order->id);
    }

    private function notice(Tenant $store, Order $order): NewOrder
    {
        $currency = (string) ($order->currency ?: 'INR');
        $method = Order::PROVIDER_LABELS[$order->payment_provider ?: $order->payment_method] ?? 'Online payment';
        $money = ['Products' => $order->subtotal_minor, 'Discount ('.$order->coupon_code.')' => $order->discount_minor, 'Shipping' => $order->shipping_minor, 'Cash on delivery fee' => $order->cod_fee_minor];
        $money = array_map(static fn ($minor): string => Money::format($minor, $currency), array_filter($money, static fn ($minor): bool => (int) $minor > 0))
            + ['Total' => Money::format($order->total_minor, $currency)];

        return new NewOrder(
            storeName: (string) ($store->store_name ?: 'your store'),
            number: (string) $order->order_number,
            total: $money['Total'],
            payment: $order->payment_status === Order::PAYMENT_PAID ? 'Paid with '.$method : ($order->payment_method === 'cod' ? 'Cash on delivery: collect '.$money['Total'] : 'Not paid yet'),
            cancelled: $order->status === Order::STATUS_CANCELLED,
            items: $order->items->map(static fn ($i): array => [
                'name' => $i->product_name.($i->variant_title !== '' && $i->variant_title !== null ? ' ('.$i->variant_title.')' : ''),
                'quantity' => (int) $i->quantity, 'total' => Money::format($i->line_total_minor, $currency),
            ])->values()->all(),
            money: $money,
            shipTo: array_values(array_filter([(string) $order->shipping_name, (string) $order->shipping_address, trim($order->shipping_city.', '.$order->shipping_state.' '.$order->shipping_postal_code, ', '), (string) $order->shipping_phone])),
            notes: trim((string) $order->notes),
            buyer: (string) ($order->customer?->name ?? $order->shipping_name),
            buyerEmail: SectionView::email(is_string($order->customer?->email) ? $order->customer->email : null) ?? '',
            orderUrl: $this->switches->on('orders') ? rtrim((string) config('app.url'), '/').route('admin.orders.show', ['tenantId' => $store->getKey(), 'orderId' => $order->id], false) : null,
        );
    }

    private function ownerEmail(Tenant $store): ?string
    {
        $owner = $store->owner_id ? User::on(config('tenancy.database.central_connection'))->find($store->owner_id) : null;

        return SectionView::email(is_string($owner?->email) ? $owner->email : null);
    }
}
