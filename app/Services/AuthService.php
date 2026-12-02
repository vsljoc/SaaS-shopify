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
                'email' => 'Invalid credentials',
            ]);
        }

        $request->session()->regenerate();
    }
}
