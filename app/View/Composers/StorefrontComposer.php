<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Services\CartService;
use Illuminate\View\View;
use Throwable;

/**
 * Gives every storefront page the cart count and the shopper's sign-in state for the header.
 * Runs inside the tenant context set up by the storefront controllers.
 */
final class StorefrontComposer
{
    public function __construct(private readonly CartService $carts) {}

    public function compose(View $view): void
    {
        $data = $view->getData();
        $isStore = ($data['site']->site_type ?? null) === 'ecommerce';
        $count = 0;
        if ($isStore && tenancy()->initialized && empty($data['preview'])) {
            try {
                $count = $this->carts->itemCount(request());
            } catch (Throwable) {
                $count = 0;
            }
        }

        $view->with([
            'cartCount' => $count,
            'shopper' => $isStore && tenancy()->initialized ? auth('storefront')->user() : null,
        ]);
    }
}
