<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PlatformWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformWebhookController extends Controller
{
    public function __construct(private readonly PlatformWebhookService $webhooks) {}

    public function receive(Request $request, string $provider): JsonResponse
    {
        if (in_array($provider, ['phonepe', 'paytm'], true)) {
            return response()->json(['status' => $this->webhooks->notice($provider, $request->getContent(), ['authorization' => (string) $request->header('Authorization', '')])]);
        }
        $signature = $provider === 'stripe'
            ? (string) $request->header('Stripe-Signature', '')
            : (string) $request->header('X-Razorpay-Signature', '');
        $status = $this->webhooks->receive($provider, $request->getContent(), $signature,
            $request->header('X-Razorpay-Event-Id'));

        return response()->json(['status' => $status]);
    }
}
