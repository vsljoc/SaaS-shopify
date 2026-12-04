<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteProduct;
use App\Models\Tenant\Cart;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Repositories\StorefrontOrderRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns the signed-in customer's cart into an order. Products are locked for the length of the
 * transaction so two shoppers cannot buy the last piece twice; a line that is unpublished, sold
 * out or over stock stops the whole order and nothing is written.
 */
class CheckoutService
{
    public function __construct(
        private readonly CartService $carts,
        private readonly MockPaymentGateway $gateway,
        private readonly StorefrontOrderRepository $orders,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated PlaceOrderRequest data
     *
     * @throws ValidationException keyed items.{cartItemId} when a line cannot be bought
     */
    public function placeOrder(Customer $customer, Cart $cart, array $data): Order
    {
        $order = DB::transaction(function () use ($customer, $cart, $data): Order {
            $items = $cart->items()->orderBy('id')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }

            $products = SiteProduct::query()
                ->whereIn('id', $items->pluck('product_id')->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $problems = [];
            foreach ($items as $item) {
                $product = $products->get($item->product_id);
                $name = $product->name ?? 'An item';
                if (! $product || $product->status !== 'published') {
                    $problems['items.'.$item->id] = $name.' is no longer available. Remove it to check out.';
                } elseif ($product->stock_quantity <= 0) {
                    $problems['items.'.$item->id] = $name.' has sold out. Remove it to check out.';
                } elseif ($item->quantity > $product->stock_quantity) {
                    $problems['items.'.$item->id] = 'Only '.$product->stock_quantity.' left of '.$name.'. Lower the quantity to check out.';
                }
            }
            if ($problems !== []) {
                throw ValidationException::withMessages($problems);
            }

            $subtotal = (int) $items->sum(fn ($item): int => $item->quantity * $item->unit_price_minor);
            $order = $this->orders->create([
                'order_number' => Order::generateOrderNumber(),
                'customer_id' => $customer->id,
                'status' => Order::STATUS_PENDING,
                'payment_status' => Order::PAYMENT_UNPAID,
                'payment_method' => $data['payment_method'],
                'subtotal_minor' => $subtotal,
                'total_minor' => $subtotal,
                'shipping_name' => $data['shipping_name'],
                'shipping_phone' => $data['shipping_phone'],
                'shipping_address' => $data['shipping_address'],
                'shipping_city' => $data['shipping_city'],
                'shipping_state' => $data['shipping_state'],
                'shipping_postal_code' => $data['shipping_postal_code'],
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($items as $item) {
                $product = $products->get($item->product_id);
                $this->orders->addItem($order, [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_image_path' => $product->image_path,
                    'quantity' => $item->quantity,
                    'unit_price_minor' => $item->unit_price_minor,
                    'line_total_minor' => $item->quantity * $item->unit_price_minor,
                ]);
                $product->decrement('stock_quantity', $item->quantity);
            }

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

        if (! empty($data['save_address'])) {
            $customer->addresses()->updateOrCreate(
                ['label' => 'default'],
                [
                    'line_1' => $data['shipping_address'],
                    'city' => $data['shipping_city'],
                    'state' => $data['shipping_state'],
                    'postal_code' => $data['shipping_postal_code'],
                    'is_default' => true,
                ]
            );
        }

        return $order;
    }
}
