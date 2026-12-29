<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Calendar\Payments\PaidBookings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Stripe and Razorpay call this with signed events for one workspace's account. */
final class CalendarPaymentWebhookController extends Controller
{
    public function __invoke(Request $r, string $workspace, PaidBookings $payments): Response
    {
        $headers = collect($r->headers->all())->map(fn ($v) => is_array($v) ? (string) ($v[0] ?? '') : (string) $v)->all();
        $status = $payments->webhook($workspace, $r->getContent(), $headers);

        return response('', $status)->header('Cache-Control', 'no-store');
    }
}
