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

    public function makeCommerce(Request $request): View|RedirectResponse
    {
        return $this->galleryPage($request, 'ecommerce', 'E-commerce', 'buildecommerce');
    }

    public function makeWebsite(Request $request): View|RedirectResponse
    {
        return $this->galleryPage($request, 'dynamic_website', 'Dynamic Website', 'buildwebsite');
    }

    private function galleryPage(Request $request, string $kind, string $slot, string $method): View|RedirectResponse
    {
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $category = (string) $request->query('category', '');
        // The category list holds both kinds of site; one of the other kind ("ecommerce.food") opens that kind's page.
        foreach (['ecommerce' => 'makecommerce', 'dynamic_website' => 'makewebsite'] as $other => $route) {
            if (str_starts_with($category, $other.'.')) {
                $category = substr($category, strlen($other) + 1);
                if ($other !== $kind) {
                    return redirect()->route($route, array_filter(['category' => $category, 'search' => $search], static fn (string $v): bool => $v !== ''));
                }
            }
        }
        $data = $this->gallery->page($kind, $category, $search);
        $page = $data['templates'];
        $templates = $page->getCollection()->keyBy('key')->all();
        // Chosen on a preview page, before filtering, or in a form that came back: shown first when this page of
        // the gallery does not have it, so the choice is not lost.
        $wanted = $request->old('template_key') ?? $request->query('template');
        $wanted = is_string($wanted) && $wanted !== '' ? $wanted : null;
        if ($wanted !== null && ! isset($templates[$wanted])) {
            $chosen = $this->gallery->chosen($kind, $wanted);
            $templates = $chosen ? [$wanted => $chosen] + $templates : $templates;
            $wanted = $chosen ? $wanted : null;
        }

        return view('tanent::tenant.make-store', array_merge($data, [
            'slot' => $slot, 'method' => $method, 'templatePage' => $page,
            'templates' => $templates, 'chosen' => $wanted,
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
