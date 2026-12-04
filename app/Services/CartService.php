<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteProduct;
use App\Models\Tenant\Cart;
use App\Models\Tenant\CartItem;
use App\Models\Tenant\Customer;
use App\Support\CartLine;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    /**
     * Adds a published product that is in stock. The quantity already in the cart counts
     * against the stock, so a shopper can never hold more than is left.
     *
     * @throws ValidationException (product_id or quantity)
     */
    public function addToCart(Request $request, int $productId, int $quantity = 1): CartItem
    {
        $product = SiteProduct::query()->where('status', 'published')->find($productId);
        if (! $product) {
            throw ValidationException::withMessages(['product_id' => 'This piece is no longer available.']);
        }
        if ($product->stock_quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'This piece has sold out.']);
        }

        $existing = $this->resolveCart($request);
        $inCart = $existing
            ? (int) CartItem::where('cart_id', $existing->id)->where('product_id', $product->id)->value('quantity')
            : 0;
        $this->assertWithinStock($product, $inCart + $quantity, $inCart);

        return $this->addItem($this->getOrCreateCart($request), $product, $quantity);
    }

    public function addItem(Cart $cart, SiteProduct $product, int $quantity = 1): CartItem
    {
        $item = CartItem::where('cart_id', $cart->id)
            ->where('product_id', $product->id)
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
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price_minor' => $product->price_minor,
        ]);
    }

    /**
     * Zero removes the line. A positive quantity must not exceed the product's stock.
     *
     * @throws ValidationException keyed items.{itemId}
     */
    public function updateQuantity(Cart $cart, int $itemId, int $quantity): void
    {
        $item = CartItem::where('cart_id', $cart->id)->where('id', $itemId)->firstOrFail();

        if ($quantity <= 0) {
            $item->delete();
            return;
        }

        $product = $item->product;
        $key = 'items.'.$item->id;
        if (! $product || $product->status !== 'published') {
            throw ValidationException::withMessages([$key => 'No longer available. Remove it to check out.']);
        }
        if ($product->stock_quantity <= 0) {
            throw ValidationException::withMessages([$key => 'This piece has sold out. Remove it to check out.']);
        }
        if ($quantity > $product->stock_quantity) {
            throw ValidationException::withMessages([$key => 'Only '.$product->stock_quantity.' left. Choose '.$product->stock_quantity.' or fewer.']);
        }

        $item->update(['quantity' => $quantity]);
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

    /** @return Collection<int, CartLine> */
    public function lines(?Cart $cart): Collection
    {
        if (! $cart) {
            return collect();
        }

        return $cart->items()->with('product')->orderBy('id')->get()->map(fn (CartItem $item): CartLine => CartLine::for($item));
    }

    /** @param Collection<int, CartLine> $lines */
    public function hasProblems(Collection $lines): bool
    {
        return $lines->contains(fn (CartLine $line): bool => $line->problem !== null);
    }

    /**
     * Moves the guest's session cart onto the customer after sign-in or registration.
     * Lines for the same product are added together; checkout re-checks stock.
     */
    public function mergeGuestCart(Request $request, Customer $customer): void
    {
        $cartId = $request->session()->pull('cart_id');
        if (! $cartId) {
            return;
        }
        $guest = Cart::whereKey($cartId)->whereNull('customer_id')->first();
        if (! $guest) {
            return;
        }

        DB::transaction(function () use ($guest, $customer): void {
            $own = Cart::where('customer_id', $customer->id)->lockForUpdate()->first();
            if (! $own) {
                $guest->update(['customer_id' => $customer->id, 'session_id' => null]);
                return;
            }
            foreach ($guest->items()->get() as $line) {
                $match = CartItem::where('cart_id', $own->id)->where('product_id', $line->product_id)->first();
                if ($match) {
                    $match->update(['quantity' => $match->quantity + $line->quantity]);
                    $line->delete();
                } else {
                    $line->update(['cart_id' => $own->id]);
                }
            }
            $guest->delete();
        });
    }

    private function assertWithinStock(SiteProduct $product, int $wanted, int $inCart): void
    {
        $stock = (int) $product->stock_quantity;
        if ($wanted <= $stock) {
            return;
        }
        $left = $stock - $inCart;
        $message = match (true) {
            $inCart > 0 && $left > 0 => 'Only '.$left.' more can be added. You already have '.$inCart.' in your cart.',
            $inCart > 0 => 'You already have all '.$stock.' in your cart.',
            default => 'Only '.$stock.' left. Choose '.$stock.' or fewer.',
        };

        throw ValidationException::withMessages(['quantity' => $message]);
    }
}
