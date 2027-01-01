<?php

declare(strict_types=1);

namespace App\Payments;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Paytm's hosted page: a token for the amount, a form the browser posts, a signed answer, and the status API. The answer
 * that comes with the browser only tells us to look: what was paid is always asked from Paytm itself.
 */
final class PaytmGateway implements PaymentGateway
{
    public function __construct(
        private readonly string $mid,
        private readonly string $merchantKey,
        private readonly bool $test,
        private readonly string $website = '',
    ) {}

    public function provider(): string
    {
        return 'paytm';
    }

    /** Letters and digits only, 50 at most. */
    public static function orderId(PaymentRequest $payment): string
    {
        return mb_substr((string) preg_replace('/[^A-Za-z0-9]/', '', $payment->reference), 0, 50);
    }

    public function start(PaymentRequest $payment, array $urls): array
    {
        $orderId = self::orderId($payment);
        $answer = $this->call('/theia/api/v1/initiateTransaction?'.http_build_query(['mid' => $this->mid, 'orderId' => $orderId]), [
            'requestType' => 'Payment',
            'mid' => $this->mid,
            'websiteName' => $this->website !== '' ? $this->website : ($this->test ? 'WEBSTAGING' : 'DEFAULT'),
            'orderId' => $orderId,
            'callbackUrl' => $urls['callback'],
            'txnAmount' => ['value' => self::rupees($payment->amountMinor), 'currency' => $payment->currency],
            'userInfo' => ['custId' => preg_replace('/[^A-Za-z0-9]/', '', $payment->customer) ?: 'guest'],
        ]);
        $token = (string) ($answer['txnToken'] ?? '');
        if (($answer['resultInfo']['resultStatus'] ?? null) !== 'S' || $token === '') {
            throw new GatewayException(self::reason($answer, 'Paytm did not start the payment. Try again in a moment.'));
        }

        return [
            'gateway_order_id' => $orderId,
            'redirect_url' => null,
            'client' => null,
            'form' => [
                'action' => $this->host().'/theia/api/v1/showPaymentPage?'.http_build_query(['mid' => $this->mid, 'orderId' => $orderId]),
                'fields' => ['mid' => $this->mid, 'orderId' => $orderId, 'txnToken' => $token],
            ],
            'payload' => [],
        ];
    }

    public function confirm(PaymentRequest $payment, array $input): GatewayResult
    {
        return $this->status((string) $payment->gatewayOrderId);
    }

    public function webhook(string $body, array $headers): ?GatewayResult
    {
        $given = json_decode($body, true);
        if (! is_array($given)) {
            parse_str($body, $given);
        }
        $given = array_filter($given, static fn (mixed $v): bool => $v === null || is_scalar($v));
        if (empty($given['CHECKSUMHASH']) || ! PaytmChecksum::verify($given, $this->merchantKey, (string) $given['CHECKSUMHASH']) || ($given['MID'] ?? null) !== $this->mid) {
            throw new GatewayException('Bad signature.');
        }

        return empty($given['ORDERID']) ? null : $this->status((string) $given['ORDERID']);
    }

    public function refund(PaymentRequest $payment, string $paymentId, string $reference): string
    {
        $refId = mb_substr((string) preg_replace('/[^A-Za-z0-9]/', '', $reference), 0, 50);
        $answer = $this->call('/refund/apply', [
            'mid' => $this->mid, 'txnType' => 'REFUND', 'orderId' => (string) $payment->gatewayOrderId,
            'txnId' => $paymentId, 'refId' => $refId, 'refundAmount' => self::rupees($payment->amountMinor),
        ]);
        // 617: this refund was asked for already.
        if (! in_array($answer['resultInfo']['resultStatus'] ?? null, ['PENDING', 'TXN_SUCCESS'], true) && (string) ($answer['resultInfo']['resultCode'] ?? '') !== '617') {
            throw new GatewayException(self::reason($answer, 'Paytm did not accept the refund.'));
        }

        return (string) ($answer['refundId'] ?? $refId);
    }

    public function check(): void
    {
        // An order that does not exist: Paytm says so only after it has accepted the merchant ID and the signature.
        $answer = $this->call('/v3/order/status', ['mid' => $this->mid, 'orderId' => 'KEYCHECK'.time()]);
        if (! in_array((string) ($answer['resultInfo']['resultCode'] ?? ''), ['331', '334'], true)) {
            throw new GatewayException(self::reason($answer, 'Paytm does not accept these keys.'));
        }
    }

    private function status(string $orderId): GatewayResult
    {
        $answer = $this->call('/v3/order/status', ['mid' => $this->mid, 'orderId' => $orderId]);
        $state = (string) ($answer['resultInfo']['resultStatus'] ?? '');

        return new GatewayResult(
            gatewayOrderId: $orderId,
            paid: $state === 'TXN_SUCCESS' && ($answer['orderId'] ?? null) === $orderId,
            paymentId: isset($answer['txnId']) ? (string) $answer['txnId'] : null,
            amountMinor: isset($answer['txnAmount']) ? (int) round((float) $answer['txnAmount'] * 100) : null,
            currency: 'INR',
            failed: $state === 'TXN_FAILURE',
            error: $state === 'TXN_FAILURE' ? self::reason($answer, 'The payment failed.') : null,
            payload: ['status' => array_intersect_key($answer, array_flip(['txnId', 'orderId', 'txnAmount', 'paymentMode'])) + ['state' => $state]],
        );
    }

    private static function rupees(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    private static function reason(array $answer, string $otherwise): string
    {
        $said = trim((string) ($answer['resultInfo']['resultMsg'] ?? ''));

        return $said !== '' ? 'Paytm says: '.$said : $otherwise;
    }

    private function host(): string
    {
        return $this->test ? 'https://securestage.paytmpayments.com' : 'https://secure.paytmpayments.com';
    }

    /** The signature covers the body exactly as it is sent, so it is written once. @return array<string, mixed> */
    private function call(string $path, array $body): array
    {
        $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        try {
            $response = Http::acceptJson()->timeout(15)->withBody('{"body":'.$json.',"head":{"signature":'.json_encode(PaytmChecksum::sign($json, $this->merchantKey), JSON_UNESCAPED_SLASHES).'}}', 'application/json')
                ->post($this->host().$path);
        } catch (Throwable) {
            throw new GatewayException('Paytm could not be reached. Try again in a moment.');
        }
        if (! $response->successful() || ! is_array($response->json('body'))) {
            throw new GatewayException('Paytm refused the request. Check the keys in Payments.');
        }

        return $response->json('body');
    }
}
