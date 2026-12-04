<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\CustomerAccountService;
use App\Services\StorefrontContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

/** "Forgot your password?" for shoppers: a link by email, then a new password. */
class PasswordResetController extends Controller
{
    public function __construct(
        private readonly CustomerAccountService $accounts,
        private readonly StorefrontContext $storefront,
    ) {}

    public function request(): Response|RedirectResponse
    {
        if (Auth::guard('storefront')->check()) {
            return redirect()->route('storefront.settings');
        }

        return response()->view('storefront.auth.forgot-password', $this->storefront->branding());
    }

    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:254']], ['email.*' => 'Enter the email address you signed up with.']);
        $branding = $this->storefront->branding();
        $store = (string) ($branding['content']['brand_name'] ?? config('app.name'));
        $this->accounts->sendResetLink($data['email'], $store, static fn (string $token, string $email): string => route('storefront.password.reset', ['token' => $token, 'email' => $email]));

        // The same answer whether or not the address has an account.
        return redirect()->route('storefront.password.request')->withInput($request->only('email'))->with('status', 'If '.mb_strtolower(trim($data['email'])).' has an account here, we have emailed a link to choose a new password. It works for '.CustomerAccountService::RESET_MINUTES.' minutes.');
    }

    public function edit(Request $request, string $token): Response
    {
        return response()->view('storefront.auth.reset-password', $this->storefront->branding() + [
            'token' => $token, 'email' => (string) $request->query('email', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'confirmed', Password::min(8), 'different:email'],
        ], [
            'email.*' => 'Enter the email address you signed up with.',
            'password.required' => 'Choose a new password.',
            'password.confirmed' => 'The two passwords do not match.',
            'password.min' => 'Use at least 8 characters.',
            'password.different' => 'Do not use your email address as your password.',
        ]);
        $customer = $this->accounts->resetPassword($data['email'], $data['token'], $data['password']);
        Auth::guard('storefront')->login($customer);
        $request->session()->regenerate();

        return redirect()->route('storefront.account')->with('status', 'Your password was changed and you are signed in.');
    }
}
