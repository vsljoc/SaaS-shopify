<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Tenant\Order;

/**
 * Shopper-facing words and status-chip tones for order, payment and payment-method values.
 * Tones map to the storefront .sf-status--{tone} modifiers ('' is the neutral chip).
 */
final class OrderLabels
{
    private const STATUS = [
        Order::STATUS_PENDING => 'Pending',
        Order::STATUS_CONFIRMED => 'Confirmed',
        Order::STATUS_PROCESSING => 'Processing',
        Order::STATUS_SHIPPED => 'Shipped',
        Order::STATUS_OUT_FOR_DELIVERY => 'Out for delivery',
        Order::STATUS_DELIVERED => 'Delivered',
        Order::STATUS_CANCELLED => 'Cancelled',
        Order::STATUS_RETURNED => 'Returned',
    ];

    private const STATUS_TONE = [
        Order::STATUS_PENDING => 'warn',
        Order::STATUS_DELIVERED => 'ok',
        Order::STATUS_CANCELLED => 'bad',
    ];

    private const PAYMENT = [
        Order::PAYMENT_PAID => 'Paid',
        Order::PAYMENT_UNPAID => 'Unpaid',
        Order::PAYMENT_FAILED => 'Payment failed',
        Order::PAYMENT_REFUNDED => 'Refunded',
    ];

    private const PAYMENT_TONE = [
        Order::PAYMENT_PAID => 'ok',
        Order::PAYMENT_FAILED => 'bad',
    ];

    private const METHOD = [
        'cod' => 'Cash on delivery',
        'mock_gateway' => 'Online, test mode',
        'razorpay' => 'Razorpay',
        'stripe' => 'Stripe',
        'phonepe' => 'PhonePe',
        'paytm' => 'Paytm',
    ];

    public static function status(?string $status): string
    {
        return self::STATUS[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));
    }

    public static function statusTone(?string $status): string
    {
        return self::STATUS_TONE[$status] ?? '';
    }

    public static function payment(?string $status): string
    {
        return self::PAYMENT[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));
    }

    public static function paymentTone(?string $status): string
    {
        return self::PAYMENT_TONE[$status] ?? '';
    }

    public static function method(?string $method): string
    {
        return self::METHOD[$method] ?? ucfirst(str_replace('_', ' ', (string) $method));
    }

    /** Label used on the tracking timeline, where "pending" reads as the moment the order was placed. */
    public static function step(string $status): string
    {
        return $status === Order::STATUS_PENDING ? 'Placed' : self::status($status);
    }
}
