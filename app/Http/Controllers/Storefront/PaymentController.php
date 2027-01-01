<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderPayment;
use App\Payments\GatewayException;
use App\Payments\PaymentService;
use App\Services\StorefrontOrderService;
use App\Services\Checkout\QuoteCalculator;
use App\Services\StorefrontContext;
use App\Shipping\ShippingSettings;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paying an online order (design/notes/PAYMENTS.md §3): the pay page, starting a payment with
 * the order's provider, the provider's return or callback, switching the way of paying and
 * cancelling an unpaid order. Only the shopper who placed the order gets here.
 */
class PaymentController extends Controller
{
    private const LABELS = Order::PROVIDER_LABELS;

    public function __construct(
        private readonly PaymentService $payments,
        private readonly StorefrontOrderService $orders,
        private readonly StorefrontContext $storefront,
        private readonly QuoteCalculator $quotes,
    ) {}

    public function show(Request $request, string $orderNumber): Response|RedirectResponse
    {
        $order = $this->order($orderNumber);
        if ($order instanceof RedirectResponse) {
            return $order;
        }
        if (! $order->awaitsPayment()) {
            return redirect()->route($order->status === Order::STATUS_CANCELLED ? 'storefront.order.show' : 'storefront.order.confirmation', $order->order_number);
        }

        $provider = (string) $order->payment_method;
        $razorpay = null;
        $error = session('payment_error');
        if ($provider === 'razorpay') {
            try {
                $started = $this->payments->start($order, 'razorpay', $this->urls($order, 'razorpay'));
                $client = $started['client'];
                $customer = $order->customer;
                $razorpay = $client + [
                    'name' => (string) ($this->storefront->branding()['content']['brand_name'] ?? config('app.name')),
                    'description' => 'Order '.$order->order_number,
                    'prefill' => ['name' => (string) $order->shipping_name, 'email' => (string) ($customer?->email ?? ''), 'contact' => (string) $order->shipping_phone],
                ];
            } catch (GatewayException $failure) {
                $error ??= $failure->getMessage();
            }
        }
        $latest = $order->payments()->first();

        return response()->view('storefront.orders.pay', $this->storefront->branding() + [
            'order' => $order,
            'payment' => [
                'provider' => $provider,
                'provider_label' => self::LABELS[$provider] ?? ucfirst($provider),
                'status' => $latest?->status ?? OrderPayment::STATUS_CREATED,
                'error' => $error ?? ($latest?->status === OrderPayment::STATUS_FAILED ? $latest->error : null),
            ],
            'razorpay' => $razorpay,
            'redirectUrl' => in_array($provider, ['stripe', 'phonepe', 'paytm'], true) ? route('storefront.order.pay.start', $order->order_number) : null,
            'otherMethods' => $this->otherMethods($order),
        ]);
    }

    /** POST: send the shopper to Stripe, PhonePe or Paytm. */
    public function start(Request $request, string $orderNumber): Response
    {
        $order = $this->order($orderNumber);
        if ($order instanceof RedirectResponse) {
            return $order;
        }
        try {
            $started = $this->payments->start($order, (string) $order->payment_method, $this->urls($order, (string) $order->payment_method));
        } catch (GatewayException $failure) {
            return redirect()->route('storefront.order.pay', $order->order_number)->with('payment_error', $failure->getMessage());
        }

        if ($started['form']) {
            return response()->view('partials.post-away', ['form' => $started['form'], 'to' => self::LABELS[(string) $order->payment_method]])->header('Cache-Control', 'no-store, private');
        }

        return $started['redirect_url'] ? redirect()->away($started['redirect_url']) : redirect()->route('storefront.order.pay', $order->order_number);
    }

    /** POST from the Razorpay Checkout handler. */
    public function razorpay(Request $request, string $orderNumber): RedirectResponse
    {
        return $this->confirm($orderNumber, 'razorpay', $request->only(['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature']));
    }

    /** GET back from Stripe Checkout (?session_id=). */
    public function stripe(Request $request, string $orderNumber): RedirectResponse
    {
        return $this->confirm($orderNumber, 'stripe', ['session_id' => (string) $request->query('session_id', '')]);
    }

    /** GET back from PhonePe. */
    public function phonepe(Request $request, string $orderNumber): RedirectResponse
    {
        return $this->confirm($orderNumber, 'phonepe', []);
    }

    /**
     * POST back from Paytm. It comes from Paytm's page, so the browser sends no session with it: what happened is
     * read from the signed answer, and the shopper goes on to their order from there.
     */
    public function paytm(Request $request, string $orderNumber): RedirectResponse
    {
        $this->payments->webhook('paytm', $request->getContent(), []);

        return redirect()->route('storefront.order.pay.paytm.back', $orderNumber);
    }

    /** GET, after paytm(): now with the shopper's session. */
    public function paytmBack(Request $request, string $orderNumber): RedirectResponse
    {
        return $this->confirm($orderNumber, 'paytm', []);
    }

    /** POST: pay another way (another gateway, or cash on delivery when offered). */
    public function switch(Request $request, string $orderNumber): Response
    {
        $order = $this->order($orderNumber);
        if ($order instanceof RedirectResponse) {
            return $order;
        }
        $keys = array_column($this->otherMethods($order), 'key');
        $method = $request->validate(['payment_method' => ['required', Rule::in($keys)]], ['payment_method.*' => 'Choose one of the ways to pay shown.'])['payment_method'];
        if ($method === 'cod') {
            $this->payments->switchToCod($order, $this->codFee());

            return redirect()->route('storefront.order.confirmation', $order->order_number)->with('status', 'You will pay in cash when the parcel arrives.');
        }
        $order->update(['payment_method' => $method, 'payment_provider' => $method]);

        return $method === 'razorpay'
            ? redirect()->route('storefront.order.pay', $order->order_number)
            : $this->start($request, $orderNumber);
    }

    /** POST: give up on paying; the order is cancelled and its items go back on sale. */
    public function cancel(Request $request, string $orderNumber): RedirectResponse
    {
        $order = $this->order($orderNumber);
        if ($order instanceof RedirectResponse) {
            return $order;
        }
        $this->payments->cancelUnpaid($order);

        return redirect()->route('storefront.order.show', $order->order_number)->with('status', 'Your order was cancelled. Nothing was charged.');
    }

    private function confirm(string $orderNumber, string $provider, array $input): RedirectResponse
    {
        $order = $this->order($orderNumber);
        if ($order instanceof RedirectResponse) {
            return $order;
        }
        try {
            $payment = $this->payments->confirm($order, $provider, $input);
        } catch (GatewayException $failure) {
            return redirect()->route('storefront.order.pay', $order->order_number)->with('payment_error', $failure->getMessage());
        }
        if ($payment->status === OrderPayment::STATUS_PAID) {
            return redirect()->route('storefront.order.confirmation', $order->order_number)->with('status', 'Payment received. Thank you!');
        }

        return redirect()->route('storefront.order.pay', $order->order_number)->with('payment_error', $payment->status === OrderPayment::STATUS_FAILED
            ? ($payment->error ?: 'The payment did not go through. Try again or choose another way to pay.')
            : 'We are still waiting for '.(self::LABELS[$provider] ?? $provider).' to confirm the payment. Refresh this page in a minute.');
    }

    /** @return array{return: string, cancel: string, callback: string} */
    private function urls(Order $order, string $provider): array
    {
        $pay = route('storefront.order.pay', $order->order_number);

        return [
            'return' => match ($provider) {
                'stripe' => route('storefront.order.pay.stripe', $order->order_number),
                'phonepe' => route('storefront.order.pay.phonepe', $order->order_number),
                default => $pay,
            },
            'cancel' => $pay,
            'callback' => route($provider === 'paytm' ? 'storefront.order.pay.paytm' : 'storefront.order.pay.razorpay', $order->order_number),
        ];
    }

    /** @return list<array{key: string, label: string, note: string}> */
    private function otherMethods(Order $order): array
    {
        $out = [];
        foreach (array_keys($this->payments->activeSettings()) as $provider) {
            if ($provider !== $order->payment_method) {
                $out[] = ['key' => $provider, 'label' => self::LABELS[$provider], 'note' => 'Pay '.Money::format((int) $order->total_minor).' with '.self::LABELS[$provider].'.'];
            }
        }
        $cod = $this->quotes->cod();
        $fee = $this->codFee();
        $total = (int) $order->subtotal_minor + (int) $order->shipping_minor;
        $served = $this->served((string) $order->shipping_postal_code);
        if ($cod['enabled'] && $served && ($cod['max_order_minor'] === null || $total <= $cod['max_order_minor'])) {
            $out[] = ['key' => 'cod', 'label' => self::LABELS['cod'], 'note' => 'Pay '.Money::format($total + $fee).' in cash when the parcel arrives'.($fee > 0 ? ' (includes a '.Money::format($fee).' fee)' : '').'.'];
        }

        return $out;
    }

    private function codFee(): int
    {
        return $this->quotes->shipping()['mode'] === 'platform' ? $this->quotes->platform()['cod_fee_minor'] : $this->quotes->cod()['fee_minor'];
    }

    private function served(string $pincode): bool
    {
        $pincodes = $this->quotes->shipping()['pincodes'];
        $pincode = ShippingSettings::pincode($pincode);
        if ($pincode === null || $pincodes['mode'] === 'all') {
            return true;
        }
        $match = ShippingSettings::pincodeMatches($pincode, $pincodes['list']);

        return $pincodes['mode'] === 'only' ? $match : ! $match;
    }

    /** The signed-in shopper's order, or a redirect to sign in. */
    private function order(string $orderNumber): Order|RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            return redirect()->route('storefront.login', ['redirect' => route('storefront.order.pay', $orderNumber, false)]);
        }
        $order = $this->orders->find($customer, $orderNumber);
        $order->loadMissing('customer');

        return $order;
    }
}
