<?php
declare(strict_types=1);
namespace App\Services;
use App\Repositories\Auth\AuthInterface;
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
}
