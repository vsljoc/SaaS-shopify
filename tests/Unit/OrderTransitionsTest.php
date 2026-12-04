<?php

namespace Tests\Unit;

use App\Models\Tenant\Order;
use PHPUnit\Framework\TestCase;

class OrderTransitionsTest extends TestCase
{
    public function test_orders_move_forward_cancel_before_shipping_and_return_after(): void
    {
        $this->assertSame(['confirmed', 'processing', 'shipped', 'out_for_delivery', 'delivered', 'cancelled'], Order::nextStatuses('pending'));
        $this->assertSame(['shipped', 'out_for_delivery', 'delivered', 'cancelled'], Order::nextStatuses('processing'));
        $this->assertSame(['out_for_delivery', 'delivered', 'returned'], Order::nextStatuses('shipped'));
        $this->assertSame(['returned'], Order::nextStatuses('delivered'));
        $this->assertSame([], Order::nextStatuses('cancelled'));
        $this->assertSame([], Order::nextStatuses('returned'));
    }

    public function test_only_unpaid_cash_on_delivery_that_is_going_ahead_can_be_marked_paid(): void
    {
        $order = new Order(['payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => 'delivered']);
        $this->assertTrue($order->canBeMarkedPaid());
        $this->assertFalse((new Order(['payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => 'cancelled']))->canBeMarkedPaid());
        $this->assertFalse((new Order(['payment_method' => 'mock_gateway', 'payment_status' => 'unpaid', 'status' => 'pending']))->canBeMarkedPaid());
        $this->assertFalse((new Order(['payment_method' => 'cod', 'payment_status' => 'paid', 'status' => 'delivered']))->canBeMarkedPaid());
    }
}
