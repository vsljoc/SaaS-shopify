<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Repositories\SitePresentationRepository;
use App\Services\CartService;
use App\Site\TemplateRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly SitePresentationRepository $presentations,
        private readonly TemplateRegistry $templates,
    ) {}

    public function index(Request $request): Response
    {
        $cart = $this->cartService->resolveCart($request);
        $items = $cart ? $cart->items()->with('product')->get() : collect();

        return response()->view('storefront.cart.index', $this->brandingData() + [
            'cart' => $cart,
            'items' => $items,
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        $cart = $this->cartService->getOrCreateCart($request);
        $this->cartService->addItem($cart, (int) $request->input('product_id'), (int) ($request->input('quantity', 1)));

        return redirect()->route('storefront.cart')->with('success', 'Item added to cart');
    }

    public function update(Request $request, int $itemId): RedirectResponse
    {
        $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:99']]);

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
