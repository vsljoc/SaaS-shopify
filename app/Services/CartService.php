<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteProduct;
use App\Models\Tenant\Cart;
use App\Models\Tenant\CartItem;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SiteProductVariant;
use App\Repositories\LinePictureRepository;
use App\Repositories\VariantStockRepository;
use App\Support\CartLine;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The shopper's cart. A line is one variant of a product (unique per cart); stock is checked per
 * variant and the price is the variant's override or the product's price.
 */
class CartService
{
    public function __construct(
        private readonly VariantStockRepository $stock,
        private readonly LinePictureRepository $pictures,
    ) {}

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
     * Adds one variant of a published product. A product with options needs $variantId; a
     * product without options sells its Default variant. The quantity of that variant already in
     * the cart counts against its stock, so a shopper can never hold more than is left.
     *
     * @throws ValidationException keyed product_id, variant_id or quantity
     */
    public function addToCart(Request $request, int $productId, ?int $variantId, int $quantity = 1): CartItem
    {
        $product = SiteProduct::query()->where('status', 'published')->with('options')->find($productId);
        if (! $product) {
            throw ValidationException::withMessages(['product_id' => 'This piece is no longer available.']);
        }
        $variant = $this->chooseVariant($product, $variantId);

        $existing = $this->resolveCart($request);
        $inCart = $existing
            ? (int) CartItem::where('cart_id', $existing->id)->where('variant_id', $variant->id)->value('quantity')
            : 0;
        $this->assertWithinStock($product, $variant, $inCart + $quantity, $inCart);

        return $this->addItem($this->getOrCreateCart($request), $product, $variant, $quantity);
    }

    /** Adds to the variant's line (one per cart), at the variant's current price. */
    public function addItem(Cart $cart, SiteProduct $product, SiteProductVariant $variant, int $quantity = 1): CartItem
    {
        $price = $variant->effectivePriceMinor($product);

        return DB::transaction(function () use ($cart, $product, $variant, $quantity, $price): CartItem {
            // One writer per cart at a time, so a double submit adds to the line instead of failing.
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();
            $item = CartItem::where('cart_id', $cart->id)->where('variant_id', $variant->id)->first();
            if ($item) {
                $item->update(['quantity' => $item->quantity + $quantity, 'unit_price_minor' => $price]);

                return $item;
            }

            return CartItem::create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'quantity' => $quantity,
                'unit_price_minor' => $price,
            ]);
        });
    }

    /**
     * Zero removes the line. A positive quantity must not exceed the variant's stock.
     *
     * @throws ValidationException keyed items.{itemId}
     */
    public function updateQuantity(Cart $cart, int $itemId, int $quantity): void
    {
        $item = CartItem::with(['product', 'variant'])->where('cart_id', $cart->id)->where('id', $itemId)->firstOrFail();

        if ($quantity <= 0) {
            $item->delete();
            return;
        }

        $key = 'items.'.$item->id;
        if (! CartLine::buyable($item->product, $item->variant)) {
            throw ValidationException::withMessages([$key => 'No longer available. Remove it to check out.']);
        }
        $stock = (int) $item->variant->stock_quantity;
        if ($stock <= 0) {
            $what = CartLine::titleOf($item->variant) ?? 'This piece';
            throw ValidationException::withMessages([$key => $what.' has sold out. Remove it to check out.']);
        }
        if ($quantity > $stock) {
            throw ValidationException::withMessages([$key => 'Only '.$stock.' left. Choose '.$stock.' or fewer.']);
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

        $items = $cart->items()->with(['product', 'variant'])->orderBy('id')->get();
        $paths = $this->picturePaths($items);

        return $items->map(fn (CartItem $item): CartLine => CartLine::for($item, $paths[$item->id] ?? null));
    }

    /**
     * Storage path of each line's picture (variant picture, else the product's first gallery
     * picture, else its legacy image). Needs product and variant loaded.
     *
     * @param  iterable<CartItem>  $items
     * @return array<int, ?string> cart item id => path
     */
    public function picturePaths(iterable $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $lines[$item->id] = [$item->product, $item->variant];
        }

        return $this->pictures->paths($lines);
    }

    /** @param Collection<int, CartLine> $lines */
    public function hasProblems(Collection $lines): bool
    {
        return $lines->contains(fn (CartLine $line): bool => $line->problem !== null);
    }

    /**
     * Moves the guest's session cart onto the customer after sign-in or registration.
     * Lines for the same variant are added together; checkout re-checks stock.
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
                $match = CartItem::where('cart_id', $own->id)
                    ->when(
                        $line->variant_id !== null,
                        fn ($query) => $query->where('variant_id', $line->variant_id),
                        fn ($query) => $query->whereNull('variant_id')->where('product_id', $line->product_id),
                    )
                    ->first();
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

    /**
     * The variant being bought: the one chosen (it must be this product's and switched on), or
     * the Default variant of a product without options.
     *
     * @throws ValidationException keyed variant_id or product_id
     */
    private function chooseVariant(SiteProduct $product, ?int $variantId): SiteProductVariant
    {
        $hasOptions = $product->options->isNotEmpty();

        if ($variantId === null) {
            if ($hasOptions) {
                throw ValidationException::withMessages(['variant_id' => $this->chooseMessage($product)]);
            }
            $variant = $this->stock->defaultVariant($product);
            if (! $variant->is_active) {
                throw ValidationException::withMessages(['product_id' => 'This piece is no longer available.']);
            }

            return $variant;
        }

        $variant = SiteProductVariant::query()->where('product_id', $product->id)->find($variantId);
        if (! $variant) {
            throw ValidationException::withMessages(['variant_id' => 'That choice is not available for this piece.'
                .($hasOptions ? ' '.$this->chooseMessage($product) : '')]);
        }
        if (! $variant->is_active) {
            throw ValidationException::withMessages($hasOptions
                ? ['variant_id' => $this->variantName($variant).' is no longer available. Choose another '.$this->optionWords($product, 'or').'.']
                : ['product_id' => 'This piece is no longer available.']);
        }

        return $variant;
    }

    private function assertWithinStock(SiteProduct $product, SiteProductVariant $variant, int $wanted, int $inCart): void
    {
        $stock = (int) $variant->stock_quantity;
        if ($stock <= 0) {
            $message = $product->options->isNotEmpty() && CartLine::titleOf($variant) !== null
                ? $this->variantName($variant).' has sold out. Choose another '.$this->optionWords($product, 'or').'.'
                : 'This piece has sold out.';

            throw ValidationException::withMessages(['quantity' => $message]);
        }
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

    /** "Choose a colour and size." from the product's option names, in their order. */
    private function chooseMessage(SiteProduct $product): string
    {
        $words = $this->optionWords($product, 'and');

        return 'Choose '.(preg_match('/^[aeiou]/i', $words) ? 'an ' : 'a ').$words.'.';
    }

    /** "colour and size", "colour, size or fabric". Names in capitals (EU) keep their case. */
    private function optionWords(SiteProduct $product, string $joiner): string
    {
        $names = $product->options->pluck('name')
            ->map(static fn ($name): string => trim((string) $name))
            ->filter(static fn (string $name): bool => $name !== '')
            ->map(static fn (string $name): string => $name === mb_strtoupper($name) ? $name : mb_strtolower($name))
            ->values()->all();
        if (count($names) <= 1) {
            return $names[0] ?? 'option';
        }
        $last = array_pop($names);

        return implode(', ', $names).' '.$joiner.' '.$last;
    }

    private function variantName(SiteProductVariant $variant): string
    {
        return CartLine::titleOf($variant) ?? 'This option';
    }
}
