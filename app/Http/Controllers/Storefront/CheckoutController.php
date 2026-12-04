<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\PlaceOrderRequest;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\StorefrontContext;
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

        return response()->view('storefront.checkout.index', $this->storefront->branding() + [
            'lines' => $lines,
            'customer' => $customer,
            'address' => $customer->defaultAddress(),
        ]);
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
            return redirect()->route('storefront.cart')
                ->withErrors($e->errors())
                ->with('error', 'Some items changed while you were checking out. Nothing was charged and no order was placed. Check your cart and try again.');
        }

        return redirect()->route('storefront.order.confirmation', $order->order_number);
    }

    private function toSignIn(): RedirectResponse
    {
        return redirect()->route('storefront.login', ['redirect' => route('storefront.checkout', [], false)]);
    }
}
