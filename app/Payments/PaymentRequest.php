<?php

declare(strict_types=1);

namespace App\Payments;

use App\Models\Tenant\Order;
use App\Models\Tenant\OrderPayment;

/** One amount to be paid: an order of a store, or money for the platform itself (plans, wallet). */
final class PaymentRequest
{
    public function __construct(
        /** Ours, unique for every try. PhonePe and Paytm know the payment by it. */
        public readonly string $reference,
        public readonly string $label,
        public readonly int $amountMinor,
        public readonly string $currency = 'INR',
        public readonly ?string $gatewayOrderId = null,
        public readonly ?string $email = null,
        public readonly ?string $phone = null,
        public readonly string $customer = 'guest',
    ) {}

    public static function forOrder(OrderPayment $payment, Order $order): self
    {
        return new self(
            reference: 'SP'.$payment->id.'-'.$order->order_number,
            label: 'Order '.$order->order_number,
            amountMinor: (int) $payment->amount_minor,
            currency: (string) $payment->currency,
            gatewayOrderId: $payment->gateway_order_id,
            email: $order->relationLoaded('customer') ? $order->customer?->email : null,
            phone: $order->shipping_phone,
            customer: 'customer'.$order->customer_id,
        );
    }
}
