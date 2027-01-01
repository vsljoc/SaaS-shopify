<?php

declare(strict_types=1);

namespace App\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * PhonePe Standard Checkout v2: OAuth token, pay request with a redirect, order status on return,
 * webhooks authenticated with SHA256(username:password).
 */
final class PhonePeGateway implements PaymentGateway
{
    private const HOSTS = [
        'test' => ['auth' => 'https://api-preprod.phonepe.com/apis/pg-sandbox', 'pg' => 'https://api-preprod.phonepe.com/apis/pg-sandbox'],
        'live' => ['auth' => 'https://api.phonepe.com/apis/identity-manager', 'pg' => 'https://api.phonepe.com/apis/pg'],
    ];

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $clientVersion,
        private readonly bool $test,
        private readonly ?string $webhookUsername,
        private readonly ?string $webhookPassword,
    ) {}

    public function provider(): string
    {
        return 'phonepe';
    }

    /** The merchant order id PhonePe knows this payment by. */
    public static function merchantOrderId(PaymentRequest $payment): string
    {
        return mb_substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', $payment->reference), 0, 63);
    }

    public function start(PaymentRequest $payment, array $urls): array
    {
        $merchantOrderId = self::merchantOrderId($payment);
        $response = $this->call(fn () => Http::withHeaders(['Authorization' => 'O-Bearer '.$this->token()])->acceptJson()->asJson()->timeout(15)
            ->post($this->host('pg').'/checkout/v2/pay', [
                'merchantOrderId' => $merchantOrderId,
                'amount' => $payment->amountMinor,
                'expireAfter' => 1800,
                'metaInfo' => ['udf1' => $payment->label],
                'paymentFlow' => [
                    'type' => 'PG_CHECKOUT',
                    'message' => $payment->label,
                    'merchantUrls' => ['redirectUrl' => $urls['return']],
                ],
            ]));
        if (empty($response['redirectUrl'])) {
            throw new GatewayException('PhonePe did not start the payment. Try again in a moment.');
        }

        return [
            'gateway_order_id' => $merchantOrderId,
            'redirect_url' => (string) $response['redirectUrl'],
            'client' => null,
            'payload' => ['pay' => array_intersect_key($response, array_flip(['orderId', 'state', 'expireAt']))],
        ];
    }

    public function confirm(PaymentRequest $payment, array $input): GatewayResult
    {
        $status = $this->call(fn () => Http::withHeaders(['Authorization' => 'O-Bearer '.$this->token()])->acceptJson()->timeout(15)
            ->get($this->host('pg').'/checkout/v2/order/'.rawurlencode((string) $payment->gatewayOrderId).'/status'));

        return $this->result((string) $payment->gatewayOrderId, $status);
    }

    public function webhook(string $body, array $headers): ?GatewayResult
    {
        $expected = $this->webhookUsername && $this->webhookPassword ? hash('sha256', $this->webhookUsername.':'.$this->webhookPassword) : null;
        $given = strtolower(trim((string) ($headers['authorization'] ?? '')));
        if ($expected === null || ! hash_equals($expected, $given)) {
            throw new GatewayException('Bad signature.');
        }
        $event = json_decode($body, true);
        $payload = $event['payload'] ?? null;
        if (! is_array($payload) || ! in_array($event['event'] ?? null, ['checkout.order.completed', 'checkout.order.failed'], true) || empty($payload['merchantOrderId'])) {
            return null;
        }

        return $this->result((string) $payload['merchantOrderId'], $payload);
    }

    public function refund(PaymentRequest $payment, string $paymentId, string $reference): string
    {
        $refundId = mb_substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', $reference), 0, 63);
        $answer = $this->call(fn () => Http::withHeaders(['Authorization' => 'O-Bearer '.$this->token()])->acceptJson()->asJson()->timeout(15)
            ->post($this->host('pg').'/payments/v2/refund', [
                'merchantRefundId' => $refundId, 'originalMerchantOrderId' => (string) $payment->gatewayOrderId, 'amount' => $payment->amountMinor,
            ]));
        if (($answer['state'] ?? null) === 'FAILED') {
            throw new GatewayException('PhonePe did not accept the refund.');
        }

        return (string) ($answer['refundId'] ?? $refundId);
    }

    public function check(): void
    {
        $this->token(true);
    }

    private function result(string $merchantOrderId, array $status): GatewayResult
    {
        $state = (string) ($status['state'] ?? '');
        $detail = is_array($status['paymentDetails'][0] ?? null) ? $status['paymentDetails'][0] : [];

        return new GatewayResult(
            gatewayOrderId: $merchantOrderId,
            paid: $state === 'COMPLETED',
            paymentId: isset($detail['transactionId']) ? (string) $detail['transactionId'] : (isset($status['orderId']) ? (string) $status['orderId'] : null),
            amountMinor: isset($status['amount']) ? (int) $status['amount'] : null,
            currency: 'INR',
            failed: $state === 'FAILED',
            error: $state === 'FAILED' ? 'The payment failed.' : null,
            payload: ['status' => array_intersect_key($status, array_flip(['orderId', 'state', 'amount']))],
        );
    }

    private function token(bool $fresh = false): string
    {
        $key = 'phonepe-token:'.hash('sha256', $this->clientId.'|'.$this->clientSecret.'|'.$this->clientVersion.'|'.($this->test ? 'test' : 'live'));
        $cached = $fresh ? null : Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $response = $this->call(fn () => Http::asForm()->acceptJson()->timeout(15)->post($this->host('auth').'/v1/oauth/token', [
            'client_id' => $this->clientId, 'client_version' => $this->clientVersion,
            'client_secret' => $this->clientSecret, 'grant_type' => 'client_credentials',
        ]));
        $token = (string) ($response['access_token'] ?? '');
        if ($token === '') {
            throw new GatewayException('PhonePe refused the keys. Check them in Payments.');
        }
        $expiresAt = (int) ($response['expires_at'] ?? 0);
        Cache::put($key, $token, max(60, ($expiresAt > 0 ? $expiresAt - time() : 3600) - 120));

        return $token;
    }

    private function host(string $kind): string
    {
        return self::HOSTS[$this->test ? 'test' : 'live'][$kind];
    }

    /** @param callable(): \Illuminate\Http\Client\Response $request */
    private function call(callable $request): array
    {
        try {
            $response = $request();
        } catch (GatewayException $e) {
            throw $e;
        } catch (Throwable) {
            throw new GatewayException('PhonePe could not be reached. Try again in a moment.');
        }
        if (! $response->successful()) {
            throw new GatewayException((string) ($response->json('message') ?: 'PhonePe refused the request. Check the keys in Payments.'));
        }

        return (array) $response->json();
    }
}
