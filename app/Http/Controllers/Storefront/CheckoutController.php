<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\PlaceOrderRequest;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\StorefrontContext;
use App\Services\Checkout\Quote;
use App\Services\Checkout\QuoteCalculator;
use App\Payments\PaymentService;
use App\Shipping\IndianStates;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkout,
        private readonly StorefrontContext $storefront,
        private readonly QuoteCalculator $quotes,
        private readonly PaymentService $payments,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            return $this->toSignIn();
        }

        $lines = $this->cartService->lines($this->cartService->resolveCart($request));
        if ($lines->isEmpty()) {
            return redirect()->route('storefront.cart');
        }
        if ($this->cartService->hasProblems($lines)) {
            return redirect()->route('storefront.cart')
                ->with('error', 'Some items in your cart need attention before you check out.');
        }

        $address = $customer->defaultAddress();
        $state = old('shipping_state', $address?->state);
        $pincode = old('shipping_postal_code', $address?->postal_code);
        // The summary includes the cash-on-delivery fee when cash is the preselected (first available) way to pay.
        $method = (string) old('payment_method', '');
        if ($method === '') {
            $first = collect($this->methods($this->quotes->quote($lines, $state, $pincode, null)))->firstWhere('available', true);
            $method = (string) ($first['key'] ?? '');
        }
        $code = old('coupon');
        $quote = $this->quotes->quote($lines, $state, $pincode, $method ?: null, is_string($code) ? $code : null, (int) $customer->id);

        return response()->view('storefront.checkout.index', $this->storefront->branding() + [
            'lines' => $lines,
            'customer' => $customer,
            'address' => $address,
            'addresses' => $customer->orderedAddresses(),
            'quote' => $quote,
            'hasCoupons' => \App\Models\Tenant\Coupon::query()->where('active', true)->exists(),
            'methods' => $this->methods($quote),
            'quoteUrl' => route('storefront.checkout.quote'),
            'states' => IndianStates::LIST,
        ]);
    }

    /** GET /checkout/quote?state=&pincode=&method= : the summary for an address and way of paying (PAYMENTS.md §2). */
    public function quote(Request $request): JsonResponse
    {
        $customer = Auth::guard('storefront')->user();
        abort_unless($customer !== null, 401);
        $lines = $this->cartService->lines($this->cartService->resolveCart($request));
        $state = $request->query('state');
        $pincode = $request->query('pincode');
        $method = $request->query('method');
        $quote = $this->quotes->quote($lines, is_string($state) ? mb_substr($state, 0, 100) : null, is_string($pincode) ? mb_substr($pincode, 0, 20) : null, is_string($method) ? $method : null,
            is_string($request->query('coupon')) ? mb_substr($request->query('coupon'), 0, 40) : null, (int) $customer->id);

        return response()->json($quote->toArray() + ['methods' => $this->methods($quote)]);
    }

    /**
     * Ways of paying on offer: cash on delivery first when available, then the store's gateways.
     *
     * @return list<array{key: string, label: string, note: string, available: bool}>
     */
    private function methods(Quote $quote): array
    {
        $cod = $this->quotes->cod();
        $out = [];
        if ($cod['enabled']) {
            $fee = $this->quotes->shipping()['mode'] === 'platform' ? $this->quotes->platform()['cod_fee_minor'] : $cod['fee_minor'];
            $out[] = [
                'key' => 'cod', 'label' => 'Cash on delivery', 'available' => $quote->codAvailable,
                'note' => $quote->codAvailable
                    ? 'Pay in cash when the parcel arrives'.($fee > 0 ? ' · '.Money::format($fee).' cash-handling fee' : '').'.'
                    : (string) $quote->codReason,
            ];
        }
        $notes = [
            'razorpay' => ['Razorpay', 'UPI, cards, net banking and wallets.'],
            'stripe' => ['Card payment', 'Visa, Mastercard and American Express, through Stripe.'],
            'phonepe' => ['PhonePe', 'UPI, cards and net banking with PhonePe.'],
            'paytm' => ['Paytm', 'UPI, cards, net banking and the Paytm wallet.'],
        ];
        foreach (array_keys($this->payments->activeSettings()) as $provider) {
            $out[] = ['key' => $provider, 'label' => $notes[$provider][0], 'note' => $notes[$provider][1], 'available' => true];
        }
        if (app()->environment(['local', 'testing'])) {
            $out[] = ['key' => 'mock_gateway', 'label' => 'Test payment', 'note' => 'Marks the order paid at once. Only on this local copy.', 'available' => true];
        }

        return $out;
    }

    public function placeOrder(PlaceOrderRequest $request): RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        $cart = $this->cartService->resolveCart($request);
        if (! $cart || ! $cart->items()->exists()) {
            return redirect()->route('storefront.cart');
        }

        try {
            $order = $this->checkout->placeOrder($customer, $cart, $request->validated());
        } catch (ValidationException $e) {
            // The address or the way of paying: fix it on the checkout page.
            if (array_intersect(array_keys($e->errors()), ['shipping_postal_code', 'payment_method', 'coupon']) !== []) {
                return redirect()->route('storefront.checkout')->withErrors($e->errors())->withInput();
            }

            return redirect()->route('storefront.cart')
                ->withErrors($e->errors())
                ->with('error', 'Some items changed while you were checking out. Nothing was charged and no order was placed. Check your cart and try again.');
        }

        return $order->awaitsPayment()
            ? redirect()->route('storefront.order.pay', $order->order_number)
            : redirect()->route('storefront.order.confirmation', $order->order_number);
    }

    private function toSignIn(): RedirectResponse
    {
        return redirect()->route('storefront.login', ['redirect' => route('storefront.checkout', [], false)]);
    }
}
