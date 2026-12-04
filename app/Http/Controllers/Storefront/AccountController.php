<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Middleware\StorefrontSessionGuard;
use App\Http\Requests\Storefront\SaveAddressRequest;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerAddress;
use App\Services\CustomerAccountService;
use App\Services\StorefrontContext;
use App\Shipping\IndianStates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

/** The shopper's addresses and settings (design/notes/ACCOUNT.md). */
class AccountController extends Controller
{
    public function __construct(
        private readonly CustomerAccountService $accounts,
        private readonly StorefrontContext $storefront,
    ) {}

    public function addresses(): Response|RedirectResponse
    {
        $customer = $this->customer();
        if (! $customer) {
            return $this->toSignIn(route('storefront.addresses', [], false));
        }

        return response()->view('storefront.account.addresses', $this->storefront->branding() + [
            'customer' => $customer, 'addresses' => $customer->orderedAddresses(), 'max' => CustomerAccountService::MAX_ADDRESSES,
        ]);
    }

    public function create(): Response|RedirectResponse
    {
        $customer = $this->customer();
        if (! $customer) {
            return $this->toSignIn(route('storefront.addresses.create', [], false));
        }

        return $this->form($customer, null);
    }

    public function store(SaveAddressRequest $request): RedirectResponse
    {
        $customer = $this->customer() ?? abort(401);
        $this->accounts->addAddress($customer, $request->address());

        return redirect()->route('storefront.addresses')->with('status', 'Address saved.');
    }

    public function edit(int $addressId): Response|RedirectResponse
    {
        $customer = $this->customer();
        if (! $customer) {
            return $this->toSignIn(route('storefront.addresses', [], false));
        }

        return $this->form($customer, $customer->addresses()->whereKey($addressId)->firstOrFail());
    }

    public function update(SaveAddressRequest $request, int $addressId): RedirectResponse
    {
        $customer = $this->customer() ?? abort(401);
        $this->accounts->updateAddress($customer, $addressId, $request->address());

        return redirect()->route('storefront.addresses')->with('status', 'Address updated.');
    }

    public function destroy(int $addressId): RedirectResponse
    {
        $customer = $this->customer() ?? abort(401);
        $this->accounts->deleteAddress($customer, $addressId);

        return redirect()->route('storefront.addresses')->with('status', 'Address deleted.');
    }

    public function makeDefault(int $addressId): RedirectResponse
    {
        $customer = $this->customer() ?? abort(401);
        $this->accounts->makeDefault($customer, $addressId);

        return redirect()->route('storefront.addresses')->with('status', 'Default address changed.');
    }

    public function settings(): Response|RedirectResponse
    {
        $customer = $this->customer();
        if (! $customer) {
            return $this->toSignIn(route('storefront.settings', [], false));
        }

        return response()->view('storefront.account.settings', $this->storefront->branding() + [
            'customer' => $customer, 'hasOrders' => $customer->hasMany(\App\Models\Tenant\Order::class)->exists(),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $customer = $this->customer() ?? abort(401);
        $data = $request->validateWithBag('profile', [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() \-]{7,20}$/'],
            'marketing_opt_in' => ['nullable', 'boolean'],
        ], ['name.required' => 'Enter your name.', 'phone.regex' => 'Enter a phone number, like +91 98201 44617.']);
        $this->accounts->updateProfile($customer, trim($data['name']), isset($data['phone']) && trim($data['phone']) !== '' ? trim($data['phone']) : null, $request->boolean('marketing_opt_in'));

        return redirect()->route('storefront.settings')->with('status', 'Profile saved.');
    }

    public function updateEmail(Request $request): RedirectResponse
    {
        $customer = $this->customer() ?? abort(401);
        $data = $request->validateWithBag('email', [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'current_password' => ['required', 'string'],
        ], ['email.*' => 'Enter an email address, like name@example.com.', 'current_password.required' => 'Enter your current password to change your email.']);
        $this->accounts->updateEmail($customer, $data['email'], $data['current_password']);

        return redirect()->route('storefront.settings')->with('status', 'Email changed. Use '.mb_strtolower(trim($data['email'])).' to sign in from now on.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $customer = $this->customer() ?? abort(401);
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::min(8), 'different:current_password', 'not_in:'.$customer->email],
        ], [
            'current_password.required' => 'Enter your current password.',
            'password.required' => 'Choose a new password.',
            'password.confirmed' => 'The two new passwords do not match.',
            'password.min' => 'Use at least 8 characters.',
            'password.different' => 'Choose a password different from the current one.',
            'password.not_in' => 'Do not use your email address as your password.',
        ]);
        $this->accounts->updatePassword($customer, $data['current_password'], $data['password']);
        // This session stays signed in; others end at their next request.
        $request->session()->put(StorefrontSessionGuard::KEY, $customer->fresh()->sessionFingerprint());
        $request->session()->regenerate();

        return redirect()->route('storefront.settings')->with('status', 'Password changed. You are signed out on your other devices.');
    }

    public function destroyAccount(Request $request): RedirectResponse
    {
        $customer = $this->customer() ?? abort(401);
        $data = $request->validateWithBag('delete', [
            'current_password' => ['required', 'string'],
            'confirm' => ['required', 'in:DELETE'],
        ], ['current_password.required' => 'Enter your password to delete your account.', 'confirm.*' => 'Type DELETE in capital letters to confirm.']);
        $this->accounts->deleteAccount($customer, $data['current_password']);
        Auth::guard('storefront')->logout();
        $request->session()->forget(StorefrontSessionGuard::KEY);
        $request->session()->regenerate();

        return redirect()->route('storefront.login')->with('status', 'Your account was deleted. Your orders stay with the store for its records.');
    }

    private function form(Customer $customer, ?CustomerAddress $address): Response
    {
        return response()->view('storefront.account.address-form', $this->storefront->branding() + [
            'customer' => $customer, 'address' => $address, 'states' => IndianStates::LIST,
            'isFirst' => $address === null && ! $customer->addresses()->exists(),
        ]);
    }

    private function customer(): ?Customer
    {
        $customer = Auth::guard('storefront')->user();

        return $customer instanceof Customer ? $customer : null;
    }

    private function toSignIn(string $back): RedirectResponse
    {
        return redirect()->route('storefront.login', ['redirect' => $back]);
    }
}
