<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteProduct;
use App\Models\Tenant\Cart;
use App\Models\Tenant\CartItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CartService
{
    public function getOrCreateCart(Request $request): Cart
    {
        $customer = Auth::guard('storefront')->user();

        if ($customer) {
            $cart = Cart::where('customer_id', $customer->id)->first();
            if ($cart) {
                return $cart;
            }

            $sessionCart = $request->session()->get('cart_id')
                ? Cart::find($request->session()->get('cart_id'))
                : null;

            if ($sessionCart && ! $sessionCart->customer_id) {
                $sessionCart->update(['customer_id' => $customer->id]);
                $request->session()->forget('cart_id');
                return $sessionCart;
            }

            $cart = Cart::create(['customer_id' => $customer->id]);
            return $cart;
        }

        $cartId = $request->session()->get('cart_id');
        if ($cartId) {
            $cart = Cart::find($cartId);
            if ($cart) {
                return $cart;
            }
        }

        $cart = Cart::create(['session_id' => $request->session()->getId()]);
        $request->session()->put('cart_id', $cart->id);
        return $cart;
    }

    public function resolveCart(Request $request): ?Cart
    {
        $customer = Auth::guard('storefront')->user();

        if ($customer) {
            return Cart::where('customer_id', $customer->id)->first();
        }

        $cartId = $request->session()->get('cart_id');
        return $cartId ? Cart::find($cartId) : null;
    }

    public function addItem(Cart $cart, int $productId, int $quantity = 1): CartItem
    {
        $product = SiteProduct::findOrFail($productId);

        $item = CartItem::where('cart_id', $cart->id)
            ->where('product_id', $productId)
            ->first();

        if ($item) {
            $item->update([
                'quantity' => $item->quantity + $quantity,
                'unit_price_minor' => $product->price_minor,
            ]);
            return $item;
        }

        return CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $productId,
            'quantity' => $quantity,
            'unit_price_minor' => $product->price_minor,
        ]);
    }

    public function updateQuantity(Cart $cart, int $itemId, int $quantity): void
    {
        $item = CartItem::where('cart_id', $cart->id)->where('id', $itemId)->firstOrFail();

        if ($quantity <= 0) {
            $item->delete();
        } else {
            $item->update(['quantity' => $quantity]);
        }
    }

    public function removeItem(Cart $cart, int $itemId): void
    {
        CartItem::where('cart_id', $cart->id)->where('id', $itemId)->delete();
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
        $cart->delete();
    }

    public function itemCount(Request $request): int
    {
        $cart = $this->resolveCart($request);
        return $cart ? $cart->itemCount() : 0;
    }
}
