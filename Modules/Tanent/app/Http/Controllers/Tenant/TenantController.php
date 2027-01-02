<?php

declare(strict_types=1);

namespace Modules\Tanent\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlanLimits;
use App\Site\TemplateRegistry;
use App\Services\StartSetups;
use App\Services\TemplateGalleryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function __construct(private TenantServiceInterface $tenantService, private TemplateRegistry $templates, private TemplateGalleryService $gallery, private PlanLimits $limits) {}

    public function makeCommerce(Request $request): View
    {
        return $this->galleryPage($request, 'ecommerce', 'E-commerce', 'buildecommerce');
    }

    public function makeWebsite(Request $request): View
    {
        return $this->galleryPage($request, 'dynamic_website', 'Dynamic Website', 'buildwebsite');
    }

    private function galleryPage(Request $request, string $kind, string $slot, string $method): View
    {
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $category = (string) $request->query('category', '');
        $data = $this->gallery->page($kind, $category, $search);
        $page = $data['templates'];
        $templates = $page->getCollection()->keyBy('key')->all();
        // The template the owner came with ("Use this template", or a form sent back) may sit on a later page.
        $chosen = $request->old('template_key') ?? $request->query('template');
        if (is_string($chosen) && $chosen !== '' && ! isset($templates[$chosen]) && ($found = $this->templates->selectable($chosen, $kind))) {
            $templates = [$chosen => $found] + $templates;
        }

        return view('tanent::tenant.make-store', array_merge($data, [
            'slot' => $slot, 'method' => $method, 'templatePage' => $page,
            'templates' => $templates,
            'room' => $this->limits->missingForSite($request->user()),
        ]));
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

        // The template chosen at reservation is stored on the site; an explicit ?template= still wins.
        $selected = request()->query('template') ?? $tenant->template_key;
        $manifest = is_string($selected) ? $this->templates->get($selected, $tenant->site_type) : null;
        $template = $manifest ? $selected : null;
        return view('tanent::tenant.provisioning-status', ['tenant' => $tenant, 'template' => $template, 'manifest' => $manifest]);
    }

    private function provision(TenantRequest $request, string $type): JsonResponse|RedirectResponse
    {
        $owner = $request->user();
        abort_unless($owner, 401);

        try {
            $tenant = $this->tenantService->createTenant($owner, $request->validated(), $type);
            rescue(fn () => app(StartSetups::class)->siteMade($request, $owner, $tenant));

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

            if (! $request->expectsJson()) {
                // Form posts go back to the form with what was typed and a reference, never the exception.
                return back()->withInput()->with('error', "We couldn't reserve your site just now, so nothing was created. Try again in a minute. If it keeps happening, quote reference {$incident}.");
            }

            return response()->json([
                'status' => false, 'message' => 'Unable to queue site provisioning.', 'incident_id' => $incident,
            ], 503);
        }
    }
}
