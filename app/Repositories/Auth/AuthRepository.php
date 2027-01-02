<?php

declare(strict_types=1);

namespace App\Repositories\Auth;

use App\Repositories\Auth\AuthInterface;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
class AuthRepository implements AuthInterface
{
    // app/Repositories/Auth/AuthRepository.php
    public function normalUserRegister(array $data, Request $request): User
    {
        $data['role'] = 'customer_owner';
        $user = User::create($data);
        \App\Services\Push\Alerts::platform('New customer', $user->name.' made an account.', '/dashboard', 'signup-'.$user->id);
        $user->sendEmailVerificationNotification();
        Auth::login($user, true);
        $request->session()->regenerate();
        return $user;
    }
}
