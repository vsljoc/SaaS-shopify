<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/** Passwords of platform accounts: the reset link by email, and a new password that signs other devices out. */
final class AccountPasswords
{
    public static function rule(): PasswordRule
    {
        return PasswordRule::min(8)->mixedCase()->letters()->numbers()->symbols();
    }

    public static function minutes(): int
    {
        return (int) config('auth.passwords.users.expire');
    }

    /** Runs after the answer was sent, so its speed does not tell whether the address has an account. */
    public function sendLink(string $email): void
    {
        defer(static fn () => rescue(static fn () => Password::broker('users')->sendResetLink(['email' => $email])));
    }

    /** @throws ValidationException when the link is wrong, used or too old */
    public function reset(string $email, string $token, string $password): void
    {
        $status = Password::broker('users')->reset(compact('email', 'token', 'password'), fn (User $user, string $new) => $this->change($user, $new));
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['link' => 'This link has expired or was already used. Ask for a new one.']);
        }
    }

    /** @param ?string $keep the session that stays signed in */
    public function change(User $user, string $password, ?string $keep = null): void
    {
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->getAuthIdentifier())
                ->when($keep !== null, static fn ($q) => $q->where('id', '!=', $keep))->delete();
        }
    }
}
