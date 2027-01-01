<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\Auth\AuthInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use App\Models\User;

class AuthService
{
    /** Generic on purpose: never say which of the two was wrong. The login view shows it above the form. */
    public const INVALID_CREDENTIALS = 'That email and password do not match an account. Check both and try again.';

    public const LOCKED = 'This account is locked. Write to us if you think it is a mistake.';

    protected AuthInterface $authRepository;
    public function __construct(AuthInterface $authRepository)
    {
        $this->authRepository = $authRepository;
    }
    public function normalUserRegisterService(array $data, Request $request): User
    {
        return $this->authRepository->normalUserRegister($data, $request);
    }

    /** @return bool false while the second step is still to come */
    public function normalUserLoginService(array $data, Request $request): bool
    {
        $known = \App\Models\User::query()->where('email', $data['email'])->first();
        // Said only to somebody who knows the password, so nobody can find out who is locked.
        if ($known?->getAttribute('suspended_at') !== null && Auth::validate(['email' => $data['email'], 'password' => $data['password']])) {
            throw ValidationException::withMessages(['email' => self::LOCKED]);
        }
        if ($known !== null && app(TwoStepSignIn::class)->on($known)) {
            if (! Auth::validate(['email' => $data['email'], 'password' => $data['password']])) {
                event(new \Illuminate\Auth\Events\Failed('web', $known, ['email' => $data['email']]));
                throw ValidationException::withMessages(['email' => self::INVALID_CREDENTIALS]);
            }
            $request->session()->regenerate();
            $request->session()->put(TwoStepSignIn::PENDING, ['id' => $known->getKey(), 'at' => now()->getTimestamp(), 'stamp' => hash('sha256', $known->getAuthPassword())]);

            return false;
        }
        if (!Auth::attempt([
            'email' => $data['email'],
            'password' => $data['password']
        ])) {
            throw ValidationException::withMessages([
                'email' => self::INVALID_CREDENTIALS,
            ]);
        }

        $request->session()->regenerate();

        return true;
    }
}
