<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\AddToCartRequest;
use App\Http\Requests\Storefront\UpdateCartItemRequest;
use App\Services\CartService;
use App\Services\StorefrontContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly StorefrontContext $storefront,
    ) {}

    public function index(Request $request): Response
    {
        $lines = $this->cartService->lines($this->cartService->resolveCart($request));

        return response()->view('storefront.cart.index', $this->storefront->branding() + [
            'lines' => $lines,
            'hasProblems' => $this->cartService->hasProblems($lines),
        ]);
    }

    public function add(AddToCartRequest $request): RedirectResponse
    {
        $this->cartService->addToCart(
            $request,
            (int) $request->input('product_id'),
            $request->variantId(),
            (int) ($request->input('quantity') ?? 1),
        );

        return redirect()->route('storefront.cart')->with('success', 'Item added to cart.');
    }

    public function update(UpdateCartItemRequest $request, int $itemId): RedirectResponse
    {
        $cart = $this->cartService->resolveCart($request);
        abort_unless($cart, 404);

        $this->cartService->updateQuantity($cart, $itemId, (int) $request->input('quantity'));

        return redirect()->route('storefront.cart');
    }

    public function remove(Request $request, int $itemId): RedirectResponse
    {
        $cart = $this->cartService->resolveCart($request);
        abort_unless($cart, 404);

        $this->cartService->removeItem($cart, $itemId);

        return redirect()->route('storefront.cart');
    }
}
