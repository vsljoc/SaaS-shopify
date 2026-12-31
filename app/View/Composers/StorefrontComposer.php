<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Services\CartService;
use App\Services\ToolSwitches;
use App\Site\Sections\RenderContext;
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
        // Builder pages pass a RenderContext ($ctx); older views pass $site and $preview.
        $ctx = $data['ctx'] ?? null;
        $site = $data['site'] ?? ($ctx instanceof RenderContext ? $ctx->site : null);
        $isStore = ($site->site_type ?? null) === 'ecommerce';
        $private = ! empty($data['preview']) || ($ctx instanceof RenderContext && ($ctx->preview || $ctx->demo || $ctx->editing));
        $count = 0;
        if ($isStore && tenancy()->initialized && ! $private && app(ToolSwitches::class)->on('orders.checkout')) {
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
