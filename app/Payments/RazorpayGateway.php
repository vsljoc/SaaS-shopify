<?php

declare(strict_types=1);

namespace App\Payments;

use App\Models\Tenant\Order;
use App\Models\Tenant\OrderPayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Razorpay Orders + Checkout.js, signature check on return, webhooks (PAYMENTS.md §3). */
final class RazorpayGateway implements PaymentGateway
{
    private const API = 'https://api.razorpay.com/v1';

    public function __construct(private readonly string $keyId, private readonly string $keySecret, private readonly ?string $webhookSecret) {}

    public function provider(): string
    {
        return 'razorpay';
    }

    public function start(OrderPayment $payment, Order $order, array $urls): array
    {
        $response = $this->call(fn () => $this->http()->post(self::API.'/orders', [
            'amount' => $payment->amount_minor,
            'currency' => $payment->currency,
            'receipt' => mb_substr($order->order_number, 0, 40),
            'notes' => ['order_number' => $order->order_number, 'payment' => (string) $payment->id],
        ]));
        $id = (string) ($response['id'] ?? '');
        if ($id === '') {
            throw new GatewayException('Razorpay did not start the payment. Try again in a moment.');
        }

        return [
            'gateway_order_id' => $id,
            'redirect_url' => null,
            'client' => [
                'key' => $this->keyId, 'order_id' => $id, 'amount' => $payment->amount_minor, 'currency' => $payment->currency,
                'callback_url' => $urls['callback'],
            ],
            'payload' => ['order' => array_intersect_key($response, array_flip(['id', 'amount', 'currency', 'status', 'receipt']))],
        ];
    }

    public function confirm(OrderPayment $payment, array $input): GatewayResult
    {
        $orderId = (string) ($input['razorpay_order_id'] ?? '');
        $paymentId = (string) ($input['razorpay_payment_id'] ?? '');
        $signature = (string) ($input['razorpay_signature'] ?? '');
        if ($orderId !== $payment->gateway_order_id || $paymentId === '' || ! hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $this->keySecret), $signature)) {
            throw new GatewayException('We could not confirm this payment. If money left your account, it will be refunded by Razorpay.');
        }
        $details = $this->call(fn () => $this->http()->get(self::API.'/payments/'.rawurlencode($paymentId)));
        if (($details['status'] ?? null) === 'authorized') {
            $details = $this->call(fn () => $this->http()->post(self::API.'/payments/'.rawurlencode($paymentId).'/capture', [
                'amount' => (int) ($details['amount'] ?? $payment->amount_minor), 'currency' => $details['currency'] ?? $payment->currency,
            ]));
        }
        $status = (string) ($details['status'] ?? '');

        return new GatewayResult(
            gatewayOrderId: $orderId,
            paid: $status === 'captured',
            paymentId: $paymentId,
            amountMinor: isset($details['amount']) ? (int) $details['amount'] : null,
            currency: isset($details['currency']) ? strtoupper((string) $details['currency']) : null,
            failed: $status === 'failed',
            error: $status === 'failed' ? (string) ($details['error_description'] ?? 'The payment failed.') : null,
            payload: ['payment' => array_intersect_key($details, array_flip(['id', 'order_id', 'amount', 'currency', 'status', 'method']))],
        );
    }

    public function webhook(string $body, array $headers): ?GatewayResult
    {
        $signature = (string) ($headers['x-razorpay-signature'] ?? '');
        if ($this->webhookSecret === null || $this->webhookSecret === '' || ! hash_equals(hash_hmac('sha256', $body, $this->webhookSecret), $signature)) {
            throw new GatewayException('Bad signature.');
        }
        $event = json_decode($body, true);
        $entity = $event['payload']['payment']['entity'] ?? null;
        if (! is_array($entity) || ! in_array($event['event'] ?? null, ['payment.captured', 'order.paid', 'payment.failed'], true) || empty($entity['order_id'])) {
            return null;
        }
        $failed = ($event['event'] ?? null) === 'payment.failed';

        return new GatewayResult(
            gatewayOrderId: (string) $entity['order_id'],
            paid: ! $failed && ($entity['status'] ?? null) === 'captured',
            paymentId: (string) ($entity['id'] ?? ''),
            amountMinor: isset($entity['amount']) ? (int) $entity['amount'] : null,
            currency: isset($entity['currency']) ? strtoupper((string) $entity['currency']) : null,
            failed: $failed,
            error: $failed ? (string) ($entity['error_description'] ?? 'The payment failed.') : null,
            payload: ['webhook' => $event['event'] ?? null],
        );
    }

    private function http(): PendingRequest
    {
        return Http::withBasicAuth($this->keyId, $this->keySecret)->acceptJson()->asJson()->timeout(15)->retry(2, 300, throw: false);
    }

    /** @param callable(): \Illuminate\Http\Client\Response $request */
    private function call(callable $request): array
    {
        try {
            $response = $request();
        } catch (Throwable) {
            throw new GatewayException('Razorpay could not be reached. Try again in a moment.');
        }
        if (! $response->successful()) {
            throw new GatewayException((string) ($response->json('error.description') ?: 'Razorpay refused the request. Check the keys in Payments.'));
        }

        return (array) $response->json();
    }
}
