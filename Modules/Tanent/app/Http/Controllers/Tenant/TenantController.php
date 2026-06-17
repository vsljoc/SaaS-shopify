<?php

declare(strict_types=1);

namespace Modules\Tanent\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Modules\Tanent\Http\Requests\Tenant\TenantRequest;
use Modules\Tanent\Services\TenantServiceInterface;

class TenantController extends Controller
{
    protected TenantServiceInterface $tenantService;

    public function __construct(TenantServiceInterface $tenantService)
    {
        $this->tenantService = $tenantService;
    }

    public function makeCommerce(): View
    {
        $slot = 'E-commerce';
        $method = 'buildecommerce';
        return view('tanent::tenant.make-store',  compact('slot', 'method'));
    }

    public function buildEcommerce(TenantRequest $request): JsonResponse
    {

        try {
            $data = array_merge(['featurePath'=> 'migrations/tenant/Ecommerce'], $request->validated());
            $this->tenantService->createTenant($data);
            return response()->json(['status' => true, 'message' => 'E-commerce tenant created successfully!']);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => 'Failed to create tenant: ' . $e->getMessage()], 402);
        }
    }

    public function makeWebsite(): View
    {
        $slot = 'Dynamic Website';
        $method = 'buildwebsite';
        return view('tanent::tenant.make-store',  compact('slot', 'method'));
    }

    public function buildDynamicWebsite(TenantRequest $request): JsonResponse
    {
        try {
            $data = array_merge(['featurePath'=> 'migrations/tenant/Dynamicwebsite'], $request->validated());
            $this->tenantService->createTenant($data);
            return response()->json(['status' => true, 'message' => 'Dynamic Website tenant created successfully!']);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => 'Failed to create tenant: ' . $e->getMessage()], 402);
        }
    }
}
