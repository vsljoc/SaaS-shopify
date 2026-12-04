<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SitePresentationRepository;
use App\Site\TemplateRegistry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Branding for storefront pages rendered inside an initialised tenant: the site, its published
 * content and its template manifest. Shared by the cart, checkout, account and order pages and
 * by the store-styled 404.
 */
final class StorefrontContext
{
    public function __construct(
        private readonly SitePresentationRepository $presentations,
        private readonly TemplateRegistry $templates,
    ) {}

    /** @return array{site: \App\Models\Tenant, content: array, template: array} */
    public function branding(): array
    {
        $site = tenancy()->tenant;
        $content = $this->presentations->readCurrentTenant()['published'] ?? null;
        $template = is_array($content) ? $this->templates->forContent($content, $site->site_type) : null;

        return [
            'site' => $site,
            'content' => is_array($content) ? $content : ['brand_name' => $site->store_name, 'contact_email' => ''],
            'template' => $template ?? $this->templates->get('ecommerce-modern-store', 'ecommerce'),
        ];
    }

    /**
     * The store-styled 404 for a published online store, or null so the platform 404 renders
     * (no tenant initialised, a business website, an unpublished store, or a JSON request).
     */
    public function notFoundResponse(Request $request): ?Response
    {
        if (! tenancy()->initialized || $request->expectsJson()) {
            return null;
        }
        try {
            $site = tenancy()->tenant;
            if (($site->site_type ?? null) !== 'ecommerce') {
                return null;
            }
            $content = $this->presentations->readCurrentTenant()['published'] ?? null;
            $template = is_array($content) ? $this->templates->forContent($content, 'ecommerce') : null;
            if (! $template) {
                return null;
            }

            return response()->view('storefront.errors.404', compact('site', 'content', 'template'), 404);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
