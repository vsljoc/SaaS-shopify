<?php

declare(strict_types=1);

namespace Modules\Tanent\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Site\TemplateRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Tanent\Http\Requests\Tenant\TenantRequest;
use Modules\Tanent\Services\TenantServiceInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class TenantController extends Controller
{
    public function __construct(private TenantServiceInterface $tenantService, private TemplateRegistry $templates) {}

    public function makeCommerce(): View
    {
        return view('tanent::tenant.make-store', ['slot' => 'E-commerce', 'method' => 'buildecommerce', 'templates' => $this->templates->allFor('ecommerce')]);
    }

    public function makeWebsite(): View
    {
        return view('tanent::tenant.make-store', ['slot' => 'Dynamic Website', 'method' => 'buildwebsite', 'templates' => $this->templates->allFor('dynamic_website')]);
    }

    public function buildEcommerce(TenantRequest $request): JsonResponse|RedirectResponse
    {
        return $this->provision($request, 'ecommerce');
    }

    public function buildDynamicWebsite(TenantRequest $request): JsonResponse|RedirectResponse
    {
        return $this->provision($request, 'dynamic_website');
    }

    public function provisioningStatus(string $tenantId): View
    {
        $tenant = $this->tenantService->findOwned(request()->user(), $tenantId);
        abort_unless($tenant, 404);

        $selected = request()->query('template');
        $template = is_string($selected) && $this->templates->get($selected, $tenant->site_type) ? $selected : null;
        return view('tanent::tenant.provisioning-status', ['tenant' => $tenant, 'template' => $template]);
    }

    private function provision(TenantRequest $request, string $type): JsonResponse|RedirectResponse
    {
        $owner = $request->user();
        abort_unless($owner, 401);

        try {
            $tenant = $this->tenantService->createTenant($owner, $request->validated(), $type);

            if (! $request->expectsJson()) {
                return redirect()->route('sites.provisioning', ['tenantId' => $tenant->id, 'template' => $request->validated('template_key')], 303);
            }

            return response()->json([
                'status' => true,
                'message' => 'Site provisioning has been queued.',
                'tenant_id' => $tenant->id,
                'provisioning_status' => $tenant->status,
            ], 202);
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $failure) {
            $incident = (string) Str::uuid();
            Log::error('Site reservation failed', [
                'incident_id' => $incident, 'actor_id' => $owner->getKey(), 'exception_type' => $failure::class,
            ]);

            return response()->json([
                'status' => false, 'message' => 'Unable to queue site provisioning.', 'incident_id' => $incident,
            ], 503);
        }
    }
}
