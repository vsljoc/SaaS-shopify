<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SiteThemeRepository;
use App\Site\Sections\RenderContext;
use App\Site\SiteRenderContextFactory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Branding for storefront pages rendered inside an initialised tenant: the site, its render
 * context ($ctx: published theme with header, footer and menus) and, for views that still read
 * them, the old `content` and `template` keys. Shared by the home, page, product, project, cart,
 * checkout, account and order pages and by the store-styled 404.
 */
final class StorefrontContext
{
    public function __construct(
        private readonly SiteThemeRepository $themes,
        private readonly SiteRenderContextFactory $contexts,
    ) {}

    /** @return array{site: \App\Models\Tenant, ctx: RenderContext, content: array, template: array} */
    public function branding(?RenderContext $ctx = null): array
    {
        $site = tenancy()->tenant;
        $ctx ??= $this->contexts->forPublic($site, request());

        return [
            'site' => $site,
            'ctx' => $ctx,
            'content' => self::contentFromTheme($ctx->theme, (string) $site->store_name),
            'template' => $ctx->template,
        ];
    }

    /** Whether visitors can see the site: the owner has published it from the editor. */
    public function isPublished(): bool
    {
        try {
            return is_array($this->themes->readCurrentTenant()['published'] ?? null);
        } catch (Throwable) {
            return false;
        }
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
            if (($site->site_type ?? null) !== 'ecommerce' || ! $this->isPublished()) {
                return null;
            }

            return response()->view('storefront.errors.404', $this->branding(), 404);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The `content` keys some storefront views read (brand, contact email, announcement, footer
     * line, accent), taken from the theme in use.
     */
    public static function contentFromTheme(array $theme, string $fallbackBrand): array
    {
        $header = $theme['sections']['header']['settings'] ?? [];
        $footer = $theme['sections']['footer']['settings'] ?? [];
        $announcement = $theme['sections']['announcement']['settings'] ?? [];

        return [
            'template_key' => $theme['template_key'] ?? null,
            'accent_token' => $theme['accent_token'] ?? 'template',
            'brand_name' => (string) (($header['brand'] ?? '') !== '' ? $header['brand'] : $fallbackBrand),
            'contact_email' => (string) ($footer['email'] ?? ''),
            'intro' => (string) ($theme['seo']['description'] ?? ''),
            'announcement_text' => (string) ($announcement['text'] ?? ''),
            'show_announcement' => (bool) ($announcement['enabled'] ?? false),
            'footer_text' => (string) ($footer['text'] ?? ''),
            'header_style' => ($header['layout'] ?? 'classic') === 'centered' ? 'centered' : 'classic',
            'logo_path' => null,
        ];
    }
}
