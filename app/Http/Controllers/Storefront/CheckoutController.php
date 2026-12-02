<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderItem;
use App\Repositories\SitePresentationRepository;
use App\Services\CartService;
use App\Services\MockPaymentGateway;
use App\Site\TemplateRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly MockPaymentGateway $gateway,
        private readonly SitePresentationRepository $presentations,
        private readonly TemplateRegistry $templates,
    ) {}

    public function show(Request $request): Response
    {
        $customer = Auth::guard('storefront')->user();
        abort_unless($customer, 401);

        $cart = $this->cartService->resolveCart($request);
        abort_unless($cart && $cart->items()->count() > 0, 404, 'Cart is empty');

        $items = $cart->items()->with('product')->get();
        $address = $customer->defaultAddress();

        return response()->view('storefront.checkout.index', $this->brandingData() + compact('cart', 'items', 'customer', 'address'));
    }

    public function placeOrder(Request $request): RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        abort_unless($customer, 401);

        $request->validate([
            'shipping_name' => ['required', 'string', 'max:255'],
            'shipping_phone' => ['required', 'string', 'max:20'],
            'shipping_address' => ['required', 'string', 'max:500'],
            'shipping_city' => ['required', 'string', 'max:100'],
            'shipping_state' => ['required', 'string', 'max:100'],
            'shipping_postal_code' => ['required', 'string', 'max:20'],
            'payment_method' => ['required', 'in:cod,mock_gateway'],
            'save_address' => ['nullable', 'boolean'],
        ]);

        $cart = $this->cartService->resolveCart($request);
        abort_unless($cart && $cart->items()->count() > 0, 404);

        $items = $cart->items()->with('product')->get();
        $subtotal = $cart->totalMinor();

        $order = DB::transaction(function () use ($request, $customer, $cart, $items, $subtotal) {
            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'customer_id' => $customer->id,
                'status' => Order::STATUS_PENDING,
                'payment_status' => $request->input('payment_method') === 'cod' ? Order::PAYMENT_UNPAID : Order::PAYMENT_UNPAID,
                'payment_method' => $request->input('payment_method'),
                'subtotal_minor' => $subtotal,
                'total_minor' => $subtotal,
                'shipping_name' => $request->input('shipping_name'),
                'shipping_phone' => $request->input('shipping_phone'),
                'shipping_address' => $request->input('shipping_address'),
                'shipping_city' => $request->input('shipping_city'),
                'shipping_state' => $request->input('shipping_state'),
                'shipping_postal_code' => $request->input('shipping_postal_code'),
                'notes' => $request->input('notes'),
            ]);

            foreach ($items as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product->name ?? 'Unknown',
                    'product_image_path' => $item->product->image_path ?? null,
                    'quantity' => $item->quantity,
                    'unit_price_minor' => $item->unit_price_minor,
                    'line_total_minor' => $item->quantity * $item->unit_price_minor,
                ]);

                if ($item->product) {
                    $item->product->decrement('stock_quantity', $item->quantity);
                }
            }

            $order->addStatusEntry(Order::STATUS_PENDING, 'Order placed');
            $this->cartService->clear($cart);

            return $order;
        });

        if ($request->input('payment_method') === 'mock_gateway') {
            $result = $this->gateway->createOrder($order->total_minor, 'INR', $order->order_number);
            $capture = $this->gateway->capturePayment($result['gateway_order_id']);
            $order->update([
                'payment_status' => Order::PAYMENT_PAID,
                'payment_reference' => $capture['payment_id'],
                'status' => Order::STATUS_CONFIRMED,
            ]);
            $order->addStatusEntry(Order::STATUS_CONFIRMED, 'Payment received (mock gateway)');
        }

        if ($request->boolean('save_address')) {
            $customer->addresses()->updateOrCreate(
                ['label' => 'default'],
                [
                    'line_1' => $request->input('shipping_address'),
                    'city' => $request->input('shipping_city'),
                    'state' => $request->input('shipping_state'),
                    'postal_code' => $request->input('shipping_postal_code'),
                    'is_default' => true,
                ]
            );
        }

        return redirect()->route('storefront.order.confirmation', $order->order_number);
    }

    private function brandingData(): array
    {
        $site = tenancy()->tenant;
        $content = $this->presentations->readCurrentTenant()['published'] ?? null;
        $template = $content ? $this->templates->forContent($content, $site->site_type) : null;

        return [
            'site' => $site,
            'content' => $content ?? ['brand_name' => $site->store_name, 'contact_email' => ''],
            'template' => $template ?? $this->templates->get('ecommerce-modern-store', 'ecommerce'),
        ];
    }
}
