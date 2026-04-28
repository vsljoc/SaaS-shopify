<?php
declare(strict_types=1);
namespace App\Repositories\Auth;
use App\Repositories\Auth\AuthInterface;
use App\Models\User;
class AuthRepository implements AuthInterface
{
    public function normalUserRegister(array $data): User
    {
        return User::create($data);
    }
}
