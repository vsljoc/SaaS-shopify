<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\SiteTemplate;
use App\Platform\ToolCatalog;
use App\Services\ToolSwitches;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Stops the routes of a tool that the platform owner switched off (Platform → Sidebar & tools). */
final class BlockSwitchedOffTools
{
    public function __construct(private readonly ToolSwitches $tools) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route()?->getName();
        $key = $this->tools->blocking($route);
        if ($key === null || $this->isTemplateWork($request, $route)) {
            return $next($request);
        }

        $tool = ToolCatalog::find($key);
        $public = Str::is(['book.*', 'storefront.*', 'hotel.*'], (string) $route);
        $message = $public ? $this->visitorMessage((string) $route) : $tool['label'].' is switched off right now. Nothing was deleted.';
        if ($request->expectsJson() || Str::is('api.*', (string) $route)) {
            return response()->json(['message' => $message], 404)->header('Cache-Control', 'no-store');
        }

        return response()->view('errors.switched-off', [
            'label' => $tool['label'], 'message' => $message, 'public' => $public,
            'canManage' => ! $public && (bool) $request->user()?->isSuperAdmin(),
        ], 404)->header('Cache-Control', 'no-store');
    }

    private function visitorMessage(string $route): string
    {
        foreach (ToolCatalog::all() as $tool) {
            if (isset($tool['visitors']) && Str::is($tool['public'], $route)) {
                return $tool['visitors'];
            }
        }

        return 'This is not available right now.';
    }

    /** Templates are made in the same editor, so the platform owner can open it for a template while Design is off. */
    private function isTemplateWork(Request $request, ?string $route): bool
    {
        return Str::is(['sites.design', 'sites.editor', 'sites.editor.*'], (string) $route)
            && (bool) $request->user()?->can('manage-templates')
            && SiteTemplate::query()->where('workspace_tenant_id', (string) $request->route('tenantId'))->exists();
    }
}
