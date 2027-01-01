<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant\Cart;
use App\Models\Tenant\CartItem;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Repositories\StorefrontOrderRepository;
use App\Repositories\VariantStockRepository;
use App\Payments\PaymentService;
use App\Services\Checkout\OrderTax;
use App\Services\Checkout\QuoteCalculator;
use App\Services\CustomerAccountService;
use App\Support\CartLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns the signed-in customer's cart into an order. The cart row, then the cart's variants and
 * then its products (each in id order) are locked for the length of the transaction, so two
 * shoppers cannot buy the last piece of a variant twice; a line that is unpublished, switched
 * off, sold out or over stock stops the whole order and nothing is written. Variant stock is
 * taken off and the products' totals are brought in step in the same transaction.
 */
class CheckoutService
{
    public function __construct(
        private readonly CartService $carts,
        private readonly MockPaymentGateway $gateway,
        private readonly StorefrontOrderRepository $orders,
        private readonly VariantStockRepository $stock,
        private readonly QuoteCalculator $quotes,
        private readonly PaymentService $payments,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated PlaceOrderRequest data
     *
     * @throws ValidationException keyed items.{cartItemId} when a line cannot be bought
     */
    public function placeOrder(Customer $customer, Cart $cart, array $data): Order
    {
        $order = DB::transaction(function () use ($customer, $cart, $data): Order {
            // The cart first (CartService::addItem locks it too): no line can be added between
            // reading the lines and clearing the cart, and the two cannot deadlock.
            Cart::query()->whereKey($cart->id)->lockForUpdate()->first();
            $items = $cart->items()->orderBy('id')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            $variants = $this->stock->lockVariants($items->pluck('variant_id')->all());
            $products = $this->stock->lockProducts($items->pluck('product_id')->all());
            foreach ($items as $item) {
                $item->setRelation('product', $products->get($item->product_id));
                $item->setRelation('variant', $item->variant_id !== null ? $variants->get($item->variant_id) : null);
            }

            $problems = [];
            foreach ($items as $item) {
                $problem = $this->problem($item);
                if ($problem !== null) {
                    $problems['items.'.$item->id] = $problem;
                }
            }
            if ($problems !== []) {
                throw ValidationException::withMessages($problems);
            }

            $pictures = $this->carts->picturePaths($items);
            $subtotal = (int) $items->sum(fn (CartItem $item): int => $item->quantity * $item->unit_price_minor);

            // A limited code is used by one order at a time.
            if (filled($data['coupon'] ?? null)) {
                \App\Models\Tenant\Coupon::query()->where('code', \App\Models\Tenant\Coupon::plain($data['coupon']))->lockForUpdate()->first();
            }
            // Shipping, cash-on-delivery fee and total from the store's rules (PAYMENTS.md §2).
            $method = (string) $data['payment_method'];
            $quote = $this->quotes->quote($items->map(static fn (CartItem $item): CartLine => CartLine::for($item)), $data['shipping_state'] ?? null, $data['shipping_postal_code'] ?? null, $method, $data['coupon'] ?? null, (int) $customer->id);
            if ($quote->couponProblem !== null) {
                throw ValidationException::withMessages(['coupon' => $quote->couponProblem]);
            }
            if (! $quote->deliverable) {
                throw ValidationException::withMessages(['shipping_postal_code' => (string) $quote->problem]);
            }
            if ($method === 'cod' && ! $quote->codAvailable) {
                throw ValidationException::withMessages(['payment_method' => (string) $quote->codReason]);
            }
            if (in_array($method, Order::ONLINE_METHODS, true) && ! isset($this->payments->activeSettings()[$method])) {
                throw ValidationException::withMessages(['payment_method' => 'This way of paying is not available right now. Choose another.']);
            }
            $order = $this->orders->create([
                'order_number' => Order::generateOrderNumber(),
                'customer_id' => $customer->id,
                'status' => Order::STATUS_PENDING,
                'payment_status' => Order::PAYMENT_UNPAID,
                'payment_method' => $method,
                'payment_provider' => $method,
                'subtotal_minor' => $subtotal,
                'shipping_minor' => $quote->shipping,
                'cod_fee_minor' => $quote->codFee,
                'shipping_mode' => $quote->mode,
                'discount_minor' => $quote->discount,
                'coupon_id' => $quote->coupon?->id,
                'coupon_code' => $quote->coupon?->code,
                'tax_minor' => (int) $quote->tax,
                'total_minor' => $quote->total,
                'shipping_name' => $data['shipping_name'],
                'shipping_phone' => $data['shipping_phone'],
                'shipping_address' => $data['shipping_address'],
                'shipping_city' => $data['shipping_city'],
                'shipping_state' => $data['shipping_state'],
                'shipping_postal_code' => $data['shipping_postal_code'],
                'notes' => $data['notes'] ?? null,
            ]);

            $shares = $quote->taxLines ?: OrderTax::share($items->mapWithKeys(static fn (CartItem $item): array => [$item->id => ['minor' => $item->quantity * $item->unit_price_minor, 'rate' => 0]])->all(), $quote->discount, 0)['lines'];
            $rate = $this->quotes->taxRate();
            foreach ($items as $item) {
                $product = $item->product;
                $variant = $item->variant;
                $line = $item->quantity * $item->unit_price_minor;
                $share = $shares[$item->id];
                $this->orders->addItem($order, [
                    'product_id' => $product->id,
                    'variant_id' => $variant->id,
                    'product_name' => $product->name,
                    'variant_title' => CartLine::titleOf($variant) ?? '',
                    'sku' => (string) ($variant->sku ?? ''),
                    'product_image_path' => $pictures[$item->id] ?? null,
                    'quantity' => $item->quantity,
                    'unit_price_minor' => $item->unit_price_minor,
                    'line_total_minor' => $line,
                    'discount_minor' => $share['discount'],
                    'tax_rate' => $rate === null ? 0 : (int) ($product->tax_rate ?? $rate),
                    'tax_minor' => $rate === null ? 0 : $share['tax'],
                    'hsn_code' => $product->hsn_code,
                ]);
                $this->stock->take($variant, $item->quantity, $order, (int) round(($line - $share['discount']) / $item->quantity));
            }
            $this->stock->syncProductTotals($products->keys()->all());

            $order->addStatusEntry(Order::STATUS_PENDING, 'Order placed');
            $this->carts->clear($cart);

            return $order;
        });

        // Simulated online payment (test mode): unchanged behaviour, marks the order paid at once.
        if ($data['payment_method'] === 'mock_gateway') {
            $result = $this->gateway->createOrder($order->total_minor, 'INR', $order->order_number);
            $capture = $this->gateway->capturePayment($result['gateway_order_id']);
            $order->update([
                'payment_status' => Order::PAYMENT_PAID,
                'payment_reference' => $capture['payment_id'],
                'status' => Order::STATUS_CONFIRMED,
            ]);
            $order->addStatusEntry(Order::STATUS_CONFIRMED, 'Payment received (mock gateway)');
        }

        // Saved as a new address only when it differs from every saved one (ACCOUNT.md §3).
        if (! empty($data['save_address'])) {
            app(CustomerAccountService::class)->rememberCheckoutAddress($customer, [
                'name' => (string) $data['shipping_name'],
                'phone' => (string) $data['shipping_phone'],
                'address' => (string) $data['shipping_address'],
                'city' => (string) $data['shipping_city'],
                'state' => (string) $data['shipping_state'],
                'postal_code' => (string) $data['shipping_postal_code'],
            ]);
        }

        // An online order is only told to the owner once it is paid (PaymentService).
        if (! $order->awaitsPayment()) {
            app(OrderNotices::class)->placed($order);
        }

        return $order;
    }

    /** What stops this line from being bought, read from the locked rows; null when it can be. */
    private function problem(CartItem $item): ?string
    {
        $name = CartLine::labelFor($item->product, $item->variant);
        if (! CartLine::buyable($item->product, $item->variant)) {
            return $name.' is no longer available. Remove it to check out.';
        }
        $stock = (int) $item->variant->stock_quantity;
        if ($stock <= 0) {
            return $name.' has sold out. Remove it to check out.';
        }
        if ($item->quantity > $stock) {
            return 'Only '.$stock.' left of '.$name.'. Lower the quantity to check out.';
        }

        return null;
    }
}
