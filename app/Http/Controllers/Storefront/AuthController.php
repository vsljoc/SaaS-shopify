<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\CustomerLoginRequest;
use App\Http\Requests\Storefront\CustomerRegisterRequest;
use App\Models\Tenant\Customer;
use App\Repositories\SitePresentationRepository;
use App\Site\TemplateRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly SitePresentationRepository $presentations,
        private readonly TemplateRegistry $templates,
    ) {}

    public function showLogin(): Response
    {
        if (Auth::guard('storefront')->check()) {
            return redirect()->route('storefront.account');
        }

        return response()->view('storefront.auth.login', $this->brandingData());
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

        return redirect()->intended(route('storefront.account'));
    }

    public function showRegister(): Response
    {
        if (Auth::guard('storefront')->check()) {
            return redirect()->route('storefront.account');
        }

        return response()->view('storefront.auth.register', $this->brandingData());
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

        Auth::guard('storefront')->login($customer);
        $request->session()->regenerate();

        return redirect()->route('storefront.account');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('storefront')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function account(): Response
    {
        $customer = Auth::guard('storefront')->user();
        if (! $customer) {
            return redirect()->route('storefront.login');
        }

        return response()->view('storefront.auth.account', $this->brandingData() + [
            'customer' => $customer,
        ]);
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
