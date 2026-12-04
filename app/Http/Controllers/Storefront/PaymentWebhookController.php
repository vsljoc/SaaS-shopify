<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /webhooks/payments/{provider} on the store's own address (no session, no CSRF). The
 * signature is checked with the store's webhook secret; a bad one gets 400 and changes nothing.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentService $payments): JsonResponse
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower($name)] = (string) ($values[0] ?? '');
        }
        $body = (string) $request->getContent();
        if (strlen($body) > 512 * 1024) {
            return response()->json(['ok' => false], 413);
        }

        return $payments->webhook($provider, $body, $headers)
            ? response()->json(['ok' => true])
            : response()->json(['ok' => false], 400);
    }
}
