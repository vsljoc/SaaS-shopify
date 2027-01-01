<?php

declare(strict_types=1);

namespace App\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Stripe Checkout Sessions (hosted page), session check on return, signed webhooks. */
final class StripeGateway implements PaymentGateway
{
    private const API = 'https://api.stripe.com/v1';

    /** Webhook timestamps older than this many seconds are refused (replays). */
    private const TOLERANCE = 300;

    public function __construct(private readonly string $secretKey, private readonly ?string $webhookSecret) {}

    public function provider(): string
    {
        return 'stripe';
    }

    public function start(PaymentRequest $payment, array $urls): array
    {
        $session = $this->call(fn () => $this->http()->asForm()->post(self::API.'/checkout/sessions', [
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($payment->currency),
                    'unit_amount' => $payment->amountMinor,
                    'product_data' => ['name' => $payment->label],
                ],
            ]],
            'success_url' => $urls['return'].(str_contains($urls['return'], '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $urls['cancel'],
            'client_reference_id' => $payment->reference,
            'customer_email' => $payment->email,
            'metadata' => ['for' => $payment->label, 'payment' => $payment->reference],
        ]));
        if (empty($session['id']) || empty($session['url'])) {
            throw new GatewayException('Stripe did not start the payment. Try again in a moment.');
        }

        return [
            'gateway_order_id' => (string) $session['id'],
            'redirect_url' => (string) $session['url'],
            'client' => null,
            'payload' => ['session' => array_intersect_key($session, array_flip(['id', 'amount_total', 'currency', 'status', 'payment_status']))],
        ];
    }

    public function confirm(PaymentRequest $payment, array $input): GatewayResult
    {
        $sessionId = (string) ($input['session_id'] ?? '');
        if ($sessionId === '' || $sessionId !== $payment->gatewayOrderId) {
            throw new GatewayException('We could not confirm this payment. Try again or choose another way to pay.');
        }

        return $this->result($this->call(fn () => $this->http()->get(self::API.'/checkout/sessions/'.rawurlencode($sessionId))));
    }

    public function webhook(string $body, array $headers): ?GatewayResult
    {
        $header = (string) ($headers['stripe-signature'] ?? '');
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$k][] = $v;
        }
        $timestamp = (int) ($parts['t'][0] ?? 0);
        $expected = $this->webhookSecret ? hash_hmac('sha256', $timestamp.'.'.$body, $this->webhookSecret) : null;
        $valid = $expected !== null && $timestamp > 0 && abs(time() - $timestamp) <= self::TOLERANCE
            && collect($parts['v1'] ?? [])->contains(static fn (string $sig): bool => hash_equals($expected, $sig));
        if (! $valid) {
            throw new GatewayException('Bad signature.');
        }
        $event = json_decode($body, true);
        $object = $event['data']['object'] ?? null;
        if (! is_array($object) || ! in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed'], true)) {
            return null;
        }

        return $this->result($object, failed: ($event['type'] ?? null) === 'checkout.session.async_payment_failed');
    }

    public function refund(PaymentRequest $payment, string $paymentId, string $reference): string
    {
        return (string) ($this->call(fn () => $this->http()->withHeaders(['Idempotency-Key' => 'refund-'.$reference])->asForm()->post(self::API.'/refunds', [
            'payment_intent' => $paymentId, 'amount' => $payment->amountMinor,
        ]))['id'] ?? $paymentId);
    }

    public function check(): void
    {
        $this->call(fn () => $this->http()->get(self::API.'/balance'));
    }

    private function result(array $session, bool $failed = false): GatewayResult
    {
        return new GatewayResult(
            gatewayOrderId: (string) ($session['id'] ?? ''),
            paid: ! $failed && ($session['payment_status'] ?? null) === 'paid',
            paymentId: is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null,
            amountMinor: isset($session['amount_total']) ? (int) $session['amount_total'] : null,
            currency: isset($session['currency']) ? strtoupper((string) $session['currency']) : null,
            failed: $failed,
            error: $failed ? 'The payment failed.' : null,
            payload: ['session' => array_intersect_key($session, array_flip(['id', 'amount_total', 'currency', 'status', 'payment_status', 'payment_intent']))],
        );
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->secretKey)->acceptJson()->timeout(15)->retry(2, 300, throw: false);
    }

    /** @param callable(): \Illuminate\Http\Client\Response $request */
    private function call(callable $request): array
    {
        try {
            $response = $request();
        } catch (Throwable) {
            throw new GatewayException('Stripe could not be reached. Try again in a moment.');
        }
        if (! $response->successful()) {
            throw new GatewayException((string) ($response->json('error.message') ?: 'Stripe refused the request. Check the keys in Payments.'));
        }

        return (array) $response->json();
    }
}
