<?php

declare(strict_types=1);

namespace App\Services;

class MockPaymentGateway
{
    public function createOrder(int $amountMinor, string $currency, string $orderNumber, array $meta = []): array
    {
        return [
            'gateway_order_id' => 'mock_' . bin2hex(random_bytes(12)),
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'status' => 'created',
            'payment_url' => null,
        ];
    }

    public function capturePayment(string $gatewayOrderId, array $payload = []): array
    {
        return [
            'gateway_order_id' => $gatewayOrderId,
            'payment_id' => 'mock_pay_' . bin2hex(random_bytes(8)),
            'status' => 'captured',
            'method' => 'mock_card',
        ];
    }

    public function verifyPayment(string $paymentId): array
    {
        return [
            'payment_id' => $paymentId,
            'status' => 'captured',
            'verified' => true,
        ];
    }

    public function refund(string $paymentId, int $amountMinor): array
    {
        return [
            'refund_id' => 'mock_rfnd_' . bin2hex(random_bytes(8)),
            'payment_id' => $paymentId,
            'amount_minor' => $amountMinor,
            'status' => 'processed',
        ];
    }
}
