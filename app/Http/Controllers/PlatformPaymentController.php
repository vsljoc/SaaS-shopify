<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Payments\GatewayException;
use App\Payments\Gateways;
use App\Services\Billing\PlanCheckout;
use App\Services\Billing\PlatformGateways;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Paying the platform on the page of a provider: on the way there, and back. */
final class PlatformPaymentController extends Controller
{
    public function __construct(private readonly WalletService $wallet, private readonly PlanCheckout $orders) {}

    public function go(Request $r, string $deposit): Response
    {
        $row = $this->mine($r, $deposit);
        $go = json_decode((string) $row->go, true) ?: [];
        if ($row->status !== 'pending' || $go === []) {
            return redirect()->route('payments.back', $deposit);
        }

        return (isset($go['form']) ? response()->view('partials.post-away', ['form' => $go['form'], 'to' => Gateways::label($row->provider)]) : redirect()->away($go['url']))
            ->setCache(['no_store' => true, 'private' => true]);
    }

    public function back(Request $r, string $deposit): RedirectResponse
    {
        $row = $this->mine($r, $deposit);
        $problem = null;
        if (! $r->boolean('cancelled')) {
            try {
                // Stripe's page comes back with the number of its session; it has to be the one that was started.
                $problem = $this->wallet->confirmDeposit($deposit, ['session_id' => (string) $r->query('session_id', $row->provider_order_id)] + array_map('strval', array_filter($r->only(['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature']), 'is_string')));
            } catch (ValidationException $e) {
                $problem = $e->getMessage();
            }
        }
        $this->orders->finish($deposit);
        $paid = $this->mine($r, $deposit)->status === 'paid';
        $order = $this->orders->waitingFor($deposit);
        if ($order?->status === 'done') {
            return redirect()->route('billing.checkout.done', $order->invoice_id);
        }
        $to = $order ? redirect()->route('billing.checkout', ['workspace' => $order->workspace_id]) : redirect()->route('wallet.index');
        if ($order?->status === 'failed') {
            return $to->withErrors(['plan' => $order->message]);
        }
        if ($paid) {
            return $to->with('status', 'Payment received. It is in your wallet.');
        }

        return $r->boolean('cancelled') || $problem !== null
            ? $to->withErrors(['plan' => $problem ?? 'The payment was cancelled. Nothing was charged.'])
            : $to->with('status', Gateways::label($row->provider).' has not confirmed the payment yet. The money reaches your wallet as soon as it does'.($order ? ', and your plan starts then.' : '.'));
    }

    /** Paytm sends the buyer back with a form, so without their session. Its signature is checked, then they go on. */
    public function paytm(Request $r, PlatformGateways $gateways, string $deposit): RedirectResponse
    {
        try {
            if ($result = $gateways->gateway('paytm')->webhook($r->getContent(), [])) {
                $this->wallet->credit('paytm', $result);
                $this->orders->finishOrder($result->gatewayOrderId);
            }
        } catch (GatewayException) {
            // Looked up again on the next page.
        }

        return redirect()->route('payments.back', $deposit);
    }

    private function mine(Request $r, string $deposit): object
    {
        $row = DB::connection(config('tenancy.database.central_connection'))->table('wallet_deposits')->where('id', $deposit)->where('user_id', $r->user()->id)->first();
        abort_unless($row !== null, 404);

        return $row;
    }
}
