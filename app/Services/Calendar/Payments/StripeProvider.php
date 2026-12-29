<?php

declare(strict_types=1);

namespace App\Services\Calendar\Payments;

use App\Models\Calendar\BookingPayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Stripe Checkout (hosted page) through the REST API with the workspace's secret key. */
final class StripeProvider implements PaymentProvider
{
    private const API = 'https://api.stripe.com/v1';

    /** Signed events older than this are refused (replays). */
    private const TOLERANCE = 300;

    private function http(array $c): PendingRequest
    {
        return Http::withToken($c['secret_key'])->asForm()->acceptJson()->timeout(20)->connectTimeout(5);
    }

    public function fields(): array
    {
        return ['secret_key' => 'Secret key (sk_… or a restricted rk_… key)', 'webhook_secret' => 'Webhook signing secret (whsec_…)'];
    }

    public function webhookEvents(): array
    {
        return ['checkout.session.completed', 'checkout.session.async_payment_succeeded'];
    }

    public function isLive(array $c): bool
    {
        return (bool) preg_match('/^(sk|rk)_live_/', $c['secret_key'] ?? '');
    }

    public function verify(array $c): string
    {
        if (! preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', $c['secret_key'] ?? '')) {
            throw ValidationException::withMessages(['secret_key' => 'This does not look like a Stripe secret key.']);
        }
        if (! preg_match('/^whsec_[A-Za-z0-9]{10,}$/', $c['webhook_secret'] ?? '')) {
            throw ValidationException::withMessages(['webhook_secret' => 'This does not look like a Stripe webhook signing secret.']);
        }
        // A cheap read the checkout key needs anyway.
        $r = $this->http($c)->get(self::API.'/checkout/sessions', ['limit' => 1]);
        if (! $r->successful()) {
            throw ValidationException::withMessages(['secret_key' => 'Stripe did not accept this key: '.($r->json('error.message') ?? 'error '.$r->status()).'.']);
        }

        return 'Stripe '.($this->isLive($c) ? 'live' : 'test mode');
    }

    public function createCheckout(array $c, BookingPayment $p, array $info): array
    {
        $r = $this->http($c)->withHeaders(['Idempotency-Key' => 'cal-checkout-'.$p->id])->post(self::API.'/checkout/sessions', [
            'mode' => 'payment',
            'success_url' => $info['return_url'],
            'cancel_url' => $info['return_url'],
            'client_reference_id' => $info['booking_uid'],
            'customer_email' => $info['email'],
            'expires_at' => $p->expires_at->getTimestamp(),
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => strtolower($p->currency), 'unit_amount' => $p->amount_minor,
                'product_data' => ['name' => mb_substr($info['title'], 0, 250), 'description' => mb_substr($info['when'], 0, 500)],
            ]]],
            'metadata' => ['booking' => $info['booking_uid'], 'payment' => (string) $p->id],
            'payment_intent_data' => ['metadata' => ['booking' => $info['booking_uid'], 'payment' => (string) $p->id]],
        ]);
        if (! $r->successful() || ! $r->json('id') || ! $r->json('url')) {
            throw new \RuntimeException('Stripe checkout failed: '.($r->json('error.message') ?? 'error '.$r->status()));
        }

        return ['ref' => (string) $r->json('id'), 'url' => (string) $r->json('url')];
    }

    public function paidStatus(array $c, BookingPayment $p): ?array
    {
        $r = $this->http($c)->get(self::API.'/checkout/sessions/'.rawurlencode((string) $p->checkout_ref));
        if (! $r->successful()) {
            throw new \RuntimeException('Stripe lookup failed: '.$r->status());
        }

        return self::paid($r->json());
    }

    private static function paid(array $s): ?array
    {
        if (($s['payment_status'] ?? null) !== 'paid' || empty($s['payment_intent'])) {
            return null;
        }
        $intent = is_array($s['payment_intent']) ? $s['payment_intent']['id'] : $s['payment_intent'];

        return ['checkout_ref' => (string) $s['id'], 'payment_ref' => (string) $intent, 'amount' => (int) $s['amount_total'], 'currency' => strtoupper((string) $s['currency'])];
    }

    public function readWebhook(array $c, string $body, array $headers): array
    {
        $header = (string) ($headers['stripe-signature'] ?? '');
        $time = null;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $time = ctype_digit($v) ? (int) $v : null;
            } elseif ($k === 'v1') {
                $sigs[] = $v;
            }
        }
        $expected = hash_hmac('sha256', $time.'.'.$body, (string) $c['webhook_secret']);
        if ($time === null || abs(time() - $time) > self::TOLERANCE || ! collect($sigs)->contains(fn ($s) => hash_equals($expected, $s))) {
            throw new PaymentSignatureException('Bad Stripe signature.');
        }
        $event = json_decode($body, true);
        if (! is_array($event) || empty($event['id'])) {
            throw new PaymentSignatureException('Unreadable Stripe event.');
        }
        $type = (string) ($event['type'] ?? '');

        return ['event_id' => (string) $event['id'], 'type' => $type,
            'paid' => in_array($type, $this->webhookEvents(), true) ? self::paid((array) ($event['data']['object'] ?? [])) : null];
    }

    public function refund(array $c, BookingPayment $p): string
    {
        $r = $this->http($c)->withHeaders(['Idempotency-Key' => 'cal-refund-'.$p->id])->post(self::API.'/refunds', [
            'payment_intent' => $p->payment_ref, 'metadata' => ['payment' => (string) $p->id],
        ]);
        // Already refunded in Stripe's dashboard counts as done.
        if (! $r->successful() && $r->json('error.code') === 'charge_already_refunded') {
            return 'already_refunded';
        }
        if (! $r->successful() || ! $r->json('id')) {
            throw new \RuntimeException('Stripe refund failed: '.($r->json('error.message') ?? 'error '.$r->status()));
        }

        return (string) $r->json('id');
    }
}
