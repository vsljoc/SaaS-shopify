<?php
declare(strict_types=1);
namespace App\Repositories\Auth;
use App\Models\User;
use Illuminate\Http\Request;
interface AuthInterface
{
    public function normalUserRegister(array $data, Request $request): User;
}
