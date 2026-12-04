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

    protected AuthInterface $authRepository;
    public function __construct(AuthInterface $authRepository)
    {
        $this->authRepository = $authRepository;
    }
    public function normalUserRegisterService(array $data, Request $request): User
    {
        return $this->authRepository->normalUserRegister($data, $request);
    }

    public function normalUserLoginService(array $data, Request $request): void
    {
        if (!Auth::attempt([
            'email' => $data['email'],
            'password' => $data['password']
        ])) {
            throw ValidationException::withMessages([
                'email' => self::INVALID_CREDENTIALS,
            ]);
        }

        $request->session()->regenerate();
    }
}
