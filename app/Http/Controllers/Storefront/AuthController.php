<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\CustomerLoginRequest;
use App\Http\Requests\Storefront\CustomerRegisterRequest;
use App\Models\Tenant\Customer;
use App\Services\CartService;
use App\Services\StorefrontContext;
use App\Services\StorefrontOrderService;
use App\Support\SafeRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly StorefrontContext $storefront,
        private readonly CartService $carts,
        private readonly StorefrontOrderService $orders,
    ) {}

    public function showLogin(Request $request): Response|RedirectResponse
    {
        $redirect = SafeRedirect::path($request->query('redirect'));
        if (Auth::guard('storefront')->check()) {
            return redirect()->to($redirect ?? route('storefront.account'));
        }

        return response()->view('storefront.auth.login', $this->storefront->branding() + ['redirect' => $redirect]);
    }

    public function login(CustomerLoginRequest $request): RedirectResponse
    {
        $credentials = $request->only('email', 'password');

        if (! Auth::guard('storefront')->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => __('These credentials do not match our records.'),
            ]);
        }

        $request->session()->regenerate();
        $this->carts->mergeGuestCart($request, Auth::guard('storefront')->user());

        $redirect = SafeRedirect::path($request->input('redirect'));

        return $redirect ? redirect()->to($redirect) : redirect()->intended(route('storefront.account'));
    }

    public function showRegister(Request $request): Response|RedirectResponse
    {
        $redirect = SafeRedirect::path($request->query('redirect'));
        if (Auth::guard('storefront')->check()) {
            return redirect()->to($redirect ?? route('storefront.account'));
        }

        return response()->view('storefront.auth.register', $this->storefront->branding() + ['redirect' => $redirect]);
    }

    public function register(CustomerRegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $existing = Customer::where('email', $validated['email'])->exists();
        if ($existing) {
            throw ValidationException::withMessages([
                'email' => __('An account with this email already exists.'),
            ]);
        }

        $customer = Customer::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
        ]);
        if (($store = tenancy()->tenant) !== null) {
            \App\Services\Push\Alerts::site((string) $store->getTenantKey(), 'customers', 'New customer at '.$store->store_name, $customer->name.' made an account.', \App\Services\Push\Alerts::path('sites.customers', ['tenantId' => $store->getTenantKey()]), 'customer-'.$store->getTenantKey().'-'.$customer->id);
        }

        Auth::guard('storefront')->login($customer);
        $request->session()->regenerate();
        $this->carts->mergeGuestCart($request, $customer);

        return redirect()->to(SafeRedirect::path($validated['redirect'] ?? null) ?? route('storefront.account'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('storefront')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function account(): Response|RedirectResponse
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            return redirect()->route('storefront.login');
        }

        return response()->view('storefront.auth.account', $this->storefront->branding() + [
            'customer' => $customer,
            'address' => $customer->defaultAddress(),
            'addressCount' => $customer->addresses()->count(),
            'recentOrders' => $this->orders->recent($customer),
        ]);
    }
}
