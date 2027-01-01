<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\SubmitReviewRequest;
use App\Services\Checkout\QuoteCalculator;
use App\Services\StorefrontContext;
use App\Services\StorefrontOrderService;
use App\Services\StorefrontReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends Controller
{
    public function __construct(
        private readonly StorefrontContext $storefront,
        private readonly StorefrontOrderService $orders,
        private readonly StorefrontReviewService $reviews,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            return $this->toSignIn($request);
        }

        return response()->view('storefront.orders.index', $this->storefront->branding() + [
            'orders' => $this->orders->paginate($customer),
            'customer' => $customer,
        ]);
    }

    public function show(Request $request, string $orderNumber): Response|RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            return $this->toSignIn($request);
        }

        $order = $this->orders->find($customer, $orderNumber);

        return response()->view('storefront.orders.show', $this->storefront->branding() + [
            'order' => $order,
            'customer' => $customer,
            'timeline' => $this->orders->timeline($order),
            'eta' => $this->eta(),
            'canInvoice' => app(\App\Services\InvoiceService::class)->possible($order),
            'canReview' => $this->reviews->canReview($order),
            'ratings' => $this->reviews->ratingsFor($customer, $order),
        ]);
    }

    public function confirmation(Request $request, string $orderNumber): Response|RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            return $this->toSignIn($request);
        }

        return response()->view('storefront.orders.confirmation', $this->storefront->branding() + [
            'order' => $this->orders->find($customer, $orderNumber),
            'customer' => $customer,
            'eta' => $this->eta(),
        ]);
    }

    public function invoice(string $orderNumber, \App\Services\InvoiceService $invoices): Response|RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            return redirect()->route('storefront.login');
        }

        return response()->view('storefront.orders.invoice', $invoices->of($this->orders->find($customer, $orderNumber)) + ['back' => route('storefront.order.show', $orderNumber)]);
    }

    public function submitReview(SubmitReviewRequest $request, string $orderNumber): RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        $order = $this->orders->find($customer, $orderNumber);

        $this->reviews->submit($customer, $order, $request->validated());

        return redirect()->route('storefront.order.show', $orderNumber)
            ->with('success', 'Review submitted. It now shows on the product page.');
    }

    /** Guests go to the store sign-in and come back to the page they asked for. */
    private function toSignIn(Request $request): RedirectResponse
    {
        return redirect()->route('storefront.login', ['redirect' => '/'.ltrim($request->path(), '/')]);
    }

    /** The store's delivery estimate (its own, or Studio shipping's). */
    private function eta(): ?string
    {
        $quotes = app(QuoteCalculator::class);
        $eta = $quotes->shipping()['mode'] === 'platform' ? $quotes->platform()['eta'] : $quotes->shipping()['eta'];

        return $eta !== '' ? $eta : null;
    }
}
