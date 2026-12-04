<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Site\TemplateDemo;
use App\Site\TemplateRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Shows a template filled with invented sample content (TemplateDemo), with a ribbon whose two
 * actions depend on where the owner came from:
 *   ?from=onboarding (default)           Back to templates / Use this template (new site form)
 *   ?from=editor&site={uuid they manage} Back to the editor / Switch to this template
 * Any other value, or a site the user cannot manage, falls back to the onboarding actions.
 */
class TemplatePreviewController extends Controller
{
    public function __invoke(Request $request, string $key, TemplateRegistry $templates): View
    {
        $category = str_starts_with($key, 'ecommerce-') ? 'ecommerce' : 'dynamic_website';
        $template = $templates->get($key, $category);
        abort_unless($template, 404);

        $demo = TemplateDemo::for($key);
        $site = new Tenant();
        $site->site_type = $category;
        $site->platform_host = $request->getHost();
        $site->store_name = $demo['content']['brand_name'];

        return view('sites.public', [
            'site' => $site, 'content' => $demo['content'], 'template' => $template,
            'preview' => false, 'templateDemo' => true,
            'products' => collect($demo['products']), 'projects' => collect($demo['projects']),
            'ribbon' => $this->ribbon($request, $key, $category),
        ]);
    }

    /** @return array{back: string, backLabel: string, use: string, useLabel: string} */
    private function ribbon(Request $request, string $key, string $category): array
    {
        $siteId = $request->query('site');
        if ($request->query('from') === 'editor' && is_string($siteId) && Str::isUuid($siteId)) {
            $site = Tenant::query()->find($siteId);
            if ($site && $site->site_type === $category && $request->user()?->can('manage', $site)) {
                return [
                    'back' => route('sites.design', ['tenantId' => $site->id]), 'backLabel' => 'Back to the editor',
                    'use' => route('sites.design', ['tenantId' => $site->id, 'template' => $key]), 'useLabel' => 'Switch to this template',
                ];
            }
        }
        $create = $category === 'ecommerce' ? 'makecommerce' : 'makewebsite';

        return [
            'back' => route($create), 'backLabel' => 'Back to templates',
            'use' => route($create, ['template' => $key]), 'useLabel' => 'Use this template',
        ];
    }
}
