<?php

declare(strict_types=1);

namespace App\Repositories\Auth;

use App\Repositories\Auth\AuthInterface;
use App\Models\User;

class AuthRepository implements AuthInterface
{
    // app/Repositories/Auth/AuthRepository.php
    public function normalUserRegister(array $data): User
    {
        $data['role'] = 'guest'; // Default role for new signups
        return User::create($data);
    }
}
