<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Order;
use App\Models\Tenant\Review;
use App\Repositories\SitePresentationRepository;
use App\Site\TemplateRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly SitePresentationRepository $presentations,
        private readonly TemplateRegistry $templates,
    ) {}

    public function index(): Response
    {
        $customer = Auth::guard('storefront')->user();
        abort_unless($customer, 401);

        $orders = Order::where('customer_id', $customer->id)->orderByDesc('created_at')->paginate(10);

        return response()->view('storefront.orders.index', $this->brandingData() + compact('orders', 'customer'));
    }

    public function show(string $orderNumber): Response
    {
        $customer = Auth::guard('storefront')->user();
        abort_unless($customer, 401);

        $order = Order::where('order_number', $orderNumber)
            ->where('customer_id', $customer->id)
            ->with(['items', 'statusHistory'])
            ->firstOrFail();

        return response()->view('storefront.orders.show', $this->brandingData() + compact('order', 'customer'));
    }

    public function confirmation(string $orderNumber): Response
    {
        $customer = Auth::guard('storefront')->user();
        abort_unless($customer, 401);

        $order = Order::where('order_number', $orderNumber)
            ->where('customer_id', $customer->id)
            ->with('items')
            ->firstOrFail();

        return response()->view('storefront.orders.confirmation', $this->brandingData() + compact('order'));
    }

    public function submitReview(Request $request, string $orderNumber): RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        abort_unless($customer, 401);

        $order = Order::where('order_number', $orderNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $request->validate([
            'product_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);

        $existing = Review::where('product_id', $request->input('product_id'))
            ->where('customer_id', $customer->id)
            ->exists();

        if (! $existing) {
            Review::create([
                'product_id' => $request->input('product_id'),
                'customer_id' => $customer->id,
                'order_id' => $order->id,
                'rating' => $request->input('rating'),
                'title' => $request->input('title'),
                'body' => $request->input('body'),
                'is_verified_purchase' => true,
            ]);
        }

        return redirect()->route('storefront.order.show', $orderNumber)->with('success', 'Review submitted');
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
