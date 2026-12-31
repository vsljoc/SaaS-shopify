<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Records;

use App\Models\Tenant\Order;
use App\Support\Money;
use App\Support\OrderLabels;

/** An order as this key may see it: who ordered and where it goes only with the right to read customer details. */
trait ShowsOrders
{
    private function order(Order $order): array
    {
        return [
            'id' => (int) $order->id, 'number' => $order->order_number, 'placed_at' => $order->created_at?->toIso8601String(),
            'status' => OrderLabels::status($order->status), 'payment' => OrderLabels::payment($order->payment_status), 'paid_with' => OrderLabels::method($order->payment_method),
            'total' => Money::format($order->total_minor, (string) $order->currency),
        ];
    }
}
