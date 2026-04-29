<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\Auth\AuthInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthService
{
    protected AuthInterface $authRepository;
    public function __construct(AuthInterface $authRepository)
    {
        $this->authRepository = $authRepository;
    }
    public function normalUserRegisterService(array $data)
    {
        return $this->authRepository->normalUserRegister($data);
    }

    public function normalUserLoginService(array $data): void
    {
        if (!Auth::attempt([
            'email' => $data['email'],
            'password' => $data['password']
        ])) {
            throw ValidationException::withMessages([
                'email' => 'Invalid credentials',
            ]);
        }

        request()->session()->regenerate();
    }
}
