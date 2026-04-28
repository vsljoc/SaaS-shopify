<?php
declare(strict_types=1);
namespace App\Repositories\Auth;
use App\Models\User;
interface AuthInterface
{
    public function normalUserRegister(array $data): User;
}
