<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\StorefrontPasswordReset;
use App\Models\Tenant\Cart;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A shopper's own account on a store (design/notes/ACCOUNT.md): saved addresses, profile, email,
 * password, store news, deleting the account and resetting a forgotten password. Runs inside the
 * store's tenant context (storefront requests).
 */
class CustomerAccountService
{
    public const MAX_ADDRESSES = 20;

    /** Minutes a password reset link works. */
    public const RESET_MINUTES = 60;

    /** @param array{label: string, name: ?string, phone: ?string, line_1: string, line_2: ?string, city: string, state: string, postal_code: string, is_default: bool} $data */
    public function addAddress(Customer $customer, array $data): CustomerAddress
    {
        return DB::connection('tenant')->transaction(function () use ($customer, $data): CustomerAddress {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();
            $count = $customer->addresses()->count();
            if ($count >= self::MAX_ADDRESSES) {
                throw ValidationException::withMessages(['line_1' => 'You can save up to '.self::MAX_ADDRESSES.' addresses. Delete one you no longer use first.']);
            }
            $default = $data['is_default'] || $count === 0;
            if ($default) {
                $customer->addresses()->update(['is_default' => false]);
            }

            return $customer->addresses()->create(['country' => 'IN', 'is_default' => $default] + self::fields($data));
        });
    }

    public function updateAddress(Customer $customer, int $addressId, array $data): CustomerAddress
    {
        return DB::connection('tenant')->transaction(function () use ($customer, $addressId, $data): CustomerAddress {
            $address = $this->address($customer, $addressId, lock: true);
            if ($data['is_default'] && ! $address->is_default) {
                $customer->addresses()->update(['is_default' => false]);
            }
            $address->update(self::fields($data) + ['is_default' => $address->is_default || $data['is_default']]);

            return $address;
        });
    }

    public function deleteAddress(Customer $customer, int $addressId): void
    {
        DB::connection('tenant')->transaction(function () use ($customer, $addressId): void {
            $address = $this->address($customer, $addressId, lock: true);
            $wasDefault = (bool) $address->is_default;
            $address->delete();
            if ($wasDefault) {
                $next = $customer->addresses()->orderByDesc('updated_at')->orderByDesc('id')->first();
                $next?->update(['is_default' => true]);
            }
        });
    }

    public function makeDefault(Customer $customer, int $addressId): void
    {
        DB::connection('tenant')->transaction(function () use ($customer, $addressId): void {
            $address = $this->address($customer, $addressId, lock: true);
            $customer->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });
    }

    /**
     * Saves a checkout address when it differs from every saved one; the first becomes the default.
     *
     * $data['address'] is the checkout's address box: its first line is line 1, the rest line 2.
     *
     * @param array{name: string, phone: string, address: string, city: string, state: string, postal_code: string} $data
     */
    public function rememberCheckoutAddress(Customer $customer, array $data): void
    {
        [$line1, $line2] = array_pad(preg_split('/
||
/', trim($data['address']), 2) ?: [''], 2, null);
        $data['line_1'] = mb_substr(trim((string) $line1), 0, 255);
        $data['line_2'] = $line2 !== null && trim($line2) !== '' ? mb_substr(trim((string) preg_replace('/\s*\R\s*/', ', ', $line2)), 0, 255) : null;
        $postal = preg_replace('/\s+/', '', $data['postal_code']);
        $same = static fn (?string $a, ?string $b): bool => mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));
        foreach ($customer->addresses()->get() as $saved) {
            if ($same($saved->line_1, $data['line_1']) && $same($saved->line_2, $data['line_2']) && $same($saved->city, $data['city']) && $same($saved->postal_code, $postal)) {
                $updates = array_filter(['name' => $saved->name ?: $data['name'], 'phone' => $saved->phone ?: $data['phone']]);
                $saved->update($updates);

                return;
            }
        }
        if ($customer->addresses()->count() >= self::MAX_ADDRESSES) {
            return;
        }
        $this->addAddress($customer, [
            'label' => 'home', 'name' => $data['name'], 'phone' => $data['phone'], 'line_1' => $data['line_1'], 'line_2' => $data['line_2'],
            'city' => $data['city'], 'state' => \App\Shipping\IndianStates::canonical($data['state']) ?? $data['state'], 'postal_code' => $postal, 'is_default' => false,
        ]);
    }

    public function updateProfile(Customer $customer, string $name, ?string $phone, bool $marketing): void
    {
        $customer->update(['name' => $name, 'phone' => $phone, 'marketing_opt_in' => $marketing]);
    }

    public function updateEmail(Customer $customer, string $email, string $currentPassword): void
    {
        $this->checkPassword($customer, $currentPassword, 'email');
        $email = mb_strtolower(trim($email));
        if (Customer::query()->whereRaw('lower(email) = ?', [$email])->where('id', '!=', $customer->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'Another account already uses this email address.'])->errorBag('email');
        }
        $customer->update(['email' => $email]);
    }

    /** Changes the password; sessions on other devices end (StorefrontSessionGuard). */
    public function updatePassword(Customer $customer, string $currentPassword, string $password): void
    {
        $this->checkPassword($customer, $currentPassword, 'password');
        $customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
    }

    /**
     * Deletes the account: personal details, addresses and cart are removed; orders stay with
     * the store for its records (their delivery details were copied onto each order).
     */
    public function deleteAccount(Customer $customer, string $currentPassword): void
    {
        $this->checkPassword($customer, $currentPassword, 'delete');
        $oldEmail = (string) $customer->email;
        DB::connection('tenant')->transaction(function () use ($customer, $oldEmail): void {
            $customer->addresses()->delete();
            Cart::query()->where('customer_id', $customer->id)->get()->each(static function (Cart $cart): void {
                $cart->items()->delete();
                $cart->delete();
            });
            $customer->forceFill([
                'name' => 'Deleted customer',
                'email' => 'deleted-'.$customer->id.'-'.Str::lower(Str::random(10)).'@deleted.invalid',
                'phone' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'marketing_opt_in' => false,
                'email_verified_at' => null,
                'deleted_at' => now(),
            ])->save();
            DB::connection('tenant')->table('customer_password_reset_tokens')->where('email', $oldEmail)->delete();
        });
    }

    /**
     * Emails a reset link when the address has an account. Says nothing either way (the caller
     * shows the same message), and sends at most one link a minute per address.
     */
    public function sendResetLink(string $email, string $storeName, callable $url): void
    {
        $email = mb_strtolower(trim($email));
        $customer = Customer::query()->whereRaw('lower(email) = ?', [$email])->whereNull('deleted_at')->first();
        if (! $customer) {
            return;
        }
        $tokens = DB::connection('tenant')->table('customer_password_reset_tokens');
        $recent = $tokens->where('email', $customer->email)->value('created_at');
        if ($recent !== null && now()->diffInSeconds(\Illuminate\Support\Carbon::parse($recent), true) < 60) {
            return;
        }
        $token = Str::random(64);
        DB::connection('tenant')->table('customer_password_reset_tokens')->updateOrInsert(
            ['email' => $customer->email],
            ['token' => hash('sha256', $token), 'created_at' => now()],
        );
        app(SiteMailService::class)->send(tenancy()->tenant, $customer->email,
            new StorefrontPasswordReset($storeName, (string) $customer->name, $url($token, $customer->email), self::RESET_MINUTES), true);
    }

    /** Sets a new password from a reset link; returns the shopper to sign in. */
    public function resetPassword(string $email, string $token, string $password): Customer
    {
        $email = mb_strtolower(trim($email));
        $customer = Customer::query()->whereRaw('lower(email) = ?', [$email])->whereNull('deleted_at')->first();
        $row = $customer ? DB::connection('tenant')->table('customer_password_reset_tokens')->where('email', $customer->email)->first() : null;
        $valid = $row !== null && hash_equals((string) $row->token, hash('sha256', $token))
            && $row->created_at !== null && now()->diffInMinutes(\Illuminate\Support\Carbon::parse($row->created_at), true) <= self::RESET_MINUTES;
        if (! $valid) {
            throw ValidationException::withMessages(['email' => 'This reset link has expired or was already used. Ask for a new one.']);
        }
        $customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        DB::connection('tenant')->table('customer_password_reset_tokens')->where('email', $customer->email)->delete();

        return $customer;
    }

    private function address(Customer $customer, int $addressId, bool $lock = false): CustomerAddress
    {
        $query = $customer->addresses()->whereKey($addressId);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    private function checkPassword(Customer $customer, string $password, string $bag): void
    {
        if (! Hash::check($password, (string) $customer->getAuthPassword())) {
            throw ValidationException::withMessages(['current_password' => 'That is not your current password.'])->errorBag($bag);
        }
    }

    /** @return array<string, mixed> */
    private static function fields(array $data): array
    {
        return [
            'label' => mb_substr((string) $data['label'], 0, 40),
            'name' => $data['name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'line_1' => $data['line_1'],
            'line_2' => $data['line_2'] ?? null,
            'city' => $data['city'],
            'state' => $data['state'],
            'postal_code' => $data['postal_code'],
        ];
    }
}
