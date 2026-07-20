<?php
declare(strict_types=1);
namespace Modules\Tanent\Services;
use Modules\Tanent\Repositories\TenantInterface;
use Modules\Tanent\Services\TenantServiceInterface;
class TenantService implements TenantServiceInterface
{
    protected TenantInterface $tenantRepository;
    public function __construct(TenantInterface $tenantRepository)
    {
        $this->tenantRepository = $tenantRepository;
    }
    public function createTenant(array $data): void
    {
        $this->tenantRepository->createTenant($data);
    }
}
