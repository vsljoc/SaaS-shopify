<?php
declare(strict_types=1);
namespace Modules\Tanent\Services;

interface TenantServiceInterface
{
    public function createTenant(array $data): void;
}
