<?php

declare(strict_types=1);

namespace App\Services\Calendar\Payments;

use App\Models\Calendar\BookingPayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Razorpay Payment Links (hosted page) with the workspace's key id and secret. */
final class RazorpayProvider implements PaymentProvider
{
    private const API = 'https://api.razorpay.com/v1';

    private function http(array $c): PendingRequest
    {
        return Http::withBasicAuth($c['key_id'], $c['key_secret'])->acceptJson()->timeout(20)->connectTimeout(5);
    }

    public function fields(): array
    {
        return ['key_id' => 'Key id (rzp_…)', 'key_secret' => 'Key secret', 'webhook_secret' => 'Webhook secret'];
    }

    public function webhookEvents(): array
    {
        return ['payment_link.paid'];
    }

    public function isLive(array $c): bool
    {
        return str_starts_with($c['key_id'] ?? '', 'rzp_live_');
    }

    public function verify(array $c): string
    {
        if (! preg_match('/^rzp_(test|live)_[A-Za-z0-9]{8,}$/', $c['key_id'] ?? '')) {
            throw ValidationException::withMessages(['key_id' => 'This does not look like a Razorpay key id.']);
        }
        if (strlen($c['key_secret'] ?? '') < 10) {
            throw ValidationException::withMessages(['key_secret' => 'Add the key secret shown with this key id.']);
        }
        if (strlen($c['webhook_secret'] ?? '') < 8) {
            throw ValidationException::withMessages(['webhook_secret' => 'Add the secret you set on the Razorpay webhook (at least 8 characters).']);
        }
        $r = $this->http($c)->get(self::API.'/payment_links', ['count' => 1]);
        if (! $r->successful()) {
            throw ValidationException::withMessages(['key_id' => 'Razorpay did not accept these keys: '.($r->json('error.description') ?? 'error '.$r->status()).'.']);
        }

        return 'Razorpay '.($this->isLive($c) ? 'live' : 'test mode');
    }

    public function createCheckout(array $c, BookingPayment $p, array $info): array
    {
        $r = $this->http($c)->asJson()->post(self::API.'/payment_links', [
            'amount' => $p->amount_minor, 'currency' => $p->currency, 'accept_partial' => false,
            'description' => mb_substr($info['title'].' · '.$info['when'], 0, 2000),
            // Unique per payment: Razorpay refuses a second link with the same reference, so a retry cannot double-charge.
            'reference_id' => 'cal-'.$p->id,
            'expire_by' => $p->expires_at->getTimestamp(),
            'customer' => array_filter(['name' => mb_substr($info['name'], 0, 120), 'email' => $info['email']]),
            'notify' => ['sms' => false, 'email' => false],
            'reminder_enable' => false,
            'callback_url' => $info['return_url'], 'callback_method' => 'get',
            'notes' => ['booking' => $info['booking_uid'], 'payment' => (string) $p->id],
        ]);
        if (! $r->successful() || ! $r->json('id') || ! $r->json('short_url')) {
            throw new \RuntimeException('Razorpay link failed: '.($r->json('error.description') ?? 'error '.$r->status()));
        }

        return ['ref' => (string) $r->json('id'), 'url' => (string) $r->json('short_url')];
    }

    public function paidStatus(array $c, BookingPayment $p): ?array
    {
        $r = $this->http($c)->get(self::API.'/payment_links/'.rawurlencode((string) $p->checkout_ref));
        if (! $r->successful()) {
            throw new \RuntimeException('Razorpay lookup failed: '.$r->status());
        }
        if ($r->json('status') !== 'paid') {
            return null;
        }
        $payment = collect((array) $r->json('payments'))->first(fn ($x) => in_array($x['status'] ?? null, ['captured', 'authorized'], true));

        return $payment ? ['checkout_ref' => (string) $r->json('id'), 'payment_ref' => (string) $payment['payment_id'], 'amount' => (int) $r->json('amount_paid'), 'currency' => strtoupper((string) $r->json('currency'))] : null;
    }

    public function readWebhook(array $c, string $body, array $headers): array
    {
        $expected = hash_hmac('sha256', $body, (string) $c['webhook_secret']);
        if (! hash_equals($expected, (string) ($headers['x-razorpay-signature'] ?? ''))) {
            throw new PaymentSignatureException('Bad Razorpay signature.');
        }
        $event = json_decode($body, true);
        if (! is_array($event)) {
            throw new PaymentSignatureException('Unreadable Razorpay event.');
        }
        $type = (string) ($event['event'] ?? '');
        $id = (string) ($headers['x-razorpay-event-id'] ?? '') ?: 'body-'.hash('sha256', $body);
        $paid = null;
        if ($type === 'payment_link.paid') {
            $link = (array) ($event['payload']['payment_link']['entity'] ?? []);
            $pay = (array) ($event['payload']['payment']['entity'] ?? []);
            if (($link['status'] ?? null) === 'paid' && ! empty($pay['id'])) {
                $paid = ['checkout_ref' => (string) $link['id'], 'payment_ref' => (string) $pay['id'], 'amount' => (int) ($pay['amount'] ?? 0), 'currency' => strtoupper((string) ($pay['currency'] ?? ''))];
            }
        }

        return ['event_id' => $id, 'type' => $type, 'paid' => $paid];
    }

    public function refund(array $c, BookingPayment $p): string
    {
        $r = $this->http($c)->asJson()->post(self::API.'/payments/'.rawurlencode((string) $p->payment_ref).'/refund', [
            'amount' => $p->amount_minor, 'receipt' => 'cal-refund-'.$p->id, 'notes' => ['payment' => (string) $p->id],
        ]);
        if (! $r->successful()) {
            // A full refund that already happened (dashboard or an earlier try) counts as done.
            if (str_contains(strtolower((string) $r->json('error.description')), 'fully refunded')) {
                return 'already_refunded';
            }
            throw new \RuntimeException('Razorpay refund failed: '.($r->json('error.description') ?? 'error '.$r->status()));
        }

        return (string) $r->json('id');
    }
}
