<?php

declare(strict_types=1);

namespace App\Services;

use App\Billing\PlatformWebhookSignatures;
use App\Repositories\PlatformWebhookRepository;
use App\Services\Billing\PlanCheckout;
use JsonException;

class PlatformWebhookService
{
    public function __construct(private readonly PlatformWebhookRepository $events) {}

    public function receive(string $provider, string $rawBody, string $signature,
        ?string $razorpayEventId = null): string
    {
        abort_unless(in_array($provider, ['stripe', 'razorpay'], true), 404);
        abort_if(strlen($rawBody) > 262144, 413);
        $secret = config('platform_billing.'.$provider.'.webhook_secret');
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

        return $result;
    }
}
