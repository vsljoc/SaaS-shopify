<?php

declare(strict_types=1);

namespace App\Services;

use App\Billing\PlatformWebhookSignatures;
use App\Repositories\PlatformWebhookRepository;
use App\Payments\GatewayException;
use App\Payments\GatewayResult;
use App\Services\Billing\PlanCheckout;
use App\Services\Billing\PlatformGateways;
use JsonException;

class PlatformWebhookService
{
    public function __construct(private readonly PlatformWebhookRepository $events, private readonly PlatformGateways $gateways) {}

    public function receive(string $provider, string $rawBody, string $signature,
        ?string $razorpayEventId = null): string
    {
        abort_unless(in_array($provider, ['stripe', 'razorpay'], true), 404);
        abort_if(strlen($rawBody) > 262144, 413);
        $gateway = $this->gateways->all()->get($provider);
        $secret = $gateway?->webhook_secret ?: config('platform_billing.'.$provider.'.webhook_secret');
        abort_unless(is_string($secret) && $secret !== '', 503);

        $verified = $provider === 'stripe'
            ? PlatformWebhookSignatures::stripe($rawBody, $signature, $secret)
            : PlatformWebhookSignatures::razorpay($rawBody, $signature, $secret);
        abort_unless($verified, 400);

        try {
            $payload = json_decode($rawBody, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400);
        }
        abort_unless(is_array($payload), 400);
        $eventId = $provider === 'stripe' ? ($payload['id'] ?? null) : $razorpayEventId;
        $type = $provider === 'stripe' ? ($payload['type'] ?? null) : ($payload['event'] ?? null);
        abort_unless(is_string($eventId) && preg_match('/\A[A-Za-z0-9_:-]{1,120}\z/', $eventId), 400);
        abort_unless(is_string($type) && preg_match('/\A[a-zA-Z0-9_.:-]{1,120}\z/', $type), 400);

        $result = $this->events->record($provider, $eventId, $type, $rawBody);
        abort_if($result === 'conflict', 409);

        if ($provider === 'razorpay' && $type === 'payment.captured') {
            app(WalletService::class)->creditCapturedPayment((array) data_get($payload, 'payload.payment.entity', []));
            // A plan that waited for this payment starts now, even when the buyer closed the page.
            app(PlanCheckout::class)->finishOrder((string) data_get($payload, 'payload.payment.entity.order_id'));
        }
        if ($provider === 'stripe' && $gateway?->webhook_secret && str_starts_with($type, 'checkout.session.')) {
            $this->arrived('stripe', rescue(fn () => PlatformGateways::make($gateway)->webhook($rawBody, ['stripe-signature' => $signature])));
        }

        return $result;
    }

    /** PhonePe and Paytm: the gateway checks who sent it. @param array<string, string> $headers */
    public function notice(string $provider, string $rawBody, array $headers): string
    {
        abort_if(strlen($rawBody) > 262144, 413);
        $gateway = $this->gateways->all()->get($provider);
        abort_unless($gateway !== null, 503);
        try {
            $arrived = PlatformGateways::make($gateway)->webhook($rawBody, $headers);
        } catch (GatewayException) {
            abort(400);
        }
        // These two number no events: the same words are the same event.
        $result = $this->events->record($provider, hash('sha256', $rawBody), 'payment', $rawBody);
        $this->arrived($provider, $arrived);

        return $result;
    }

    private function arrived(string $provider, ?GatewayResult $result): void
    {
        if ($result?->paid) {
            app(WalletService::class)->credit($provider, $result);
            app(PlanCheckout::class)->finishOrder($result->gatewayOrderId);
        }
    }
}
