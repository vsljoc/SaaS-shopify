<?php
declare(strict_types=1);
namespace Modules\Tanent\Repositories;
interface TenantInterface
{
    public function createTenant(array $data): void;
}
