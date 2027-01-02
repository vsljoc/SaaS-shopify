<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Billing\WalletBilling;
use App\Services\SalesCart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Buying a plan without an account first: /cart and /checkout on the platform's own address. The last step, paying,
 * needs an account and is App\Http\Controllers\BillingCheckoutController.
 */
final class SalesCartController extends Controller
{
    public function __construct(private readonly SalesCart $cart) {}

    /** A link may fill the cart: /cart?plan=…&interval=annual, or /cart?addon=… */
    public function show(Request $r): Response|RedirectResponse
    {
        $plan = $r->query('plan');
        $addon = $r->query('addon');
        if (is_string($plan) || is_string($addon)) {
            $interval = in_array($r->query('interval'), array_keys(WalletBilling::INTERVALS), true) ? $r->query('interval') : null;
            $there = (! is_string($plan) || $this->cart->choose($r, $plan, $interval)) && (! is_string($addon) || $this->cart->add($r, $addon));

            return redirect()->to(url('/cart'))->with('status', $there ? null : 'That is not on sale any more. Here is what is.');
        }

        return $this->page('sales.cart', ['cart' => $this->cart->read($r)]);
    }

    public function update(Request $r): RedirectResponse
    {
        if ($r->boolean('empty')) {
            $this->cart->clear($r, $r->user());

            return redirect()->to(url('/cart'));
        }
        $d = $r->validate([
            'plan' => ['required', 'uuid'], 'interval' => ['required', Rule::in(array_keys(WalletBilling::INTERVALS))],
            'addons' => ['sometimes', 'array', 'max:60'], 'addons.*' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);
        $this->cart->put($r, $d['plan'], $d['interval'], $d['addons'] ?? []);

        return redirect()->to(url($r->boolean('checkout') ? '/checkout' : '/cart'));
    }

    public function checkout(Request $r): Response|RedirectResponse
    {
        $cart = $this->cart->read($r);
        if ($cart === null) {
            return redirect()->to(url('/cart'));
        }
        $pay = (string) $this->cart->payUrl($r);
        if ($r->user() !== null) {
            return redirect()->to($pay);
        }
        // Signing up and logging in both go on here afterwards.
        $r->session()->put('url.intended', $pay);

        return $this->page('sales.checkout', ['cart' => $cart]);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
