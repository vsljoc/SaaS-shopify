<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SitePreviewService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Private draft preview on the central host (owner/admin only, never indexed). */
class SitePreviewController extends Controller
{
    public function __construct(private readonly SitePreviewService $previews) {}

    public function __invoke(Request $request, string $tenantId, ?int $pageId = null): Response
    {
        $site = Tenant::query()->find($tenantId);
        abort_unless($site, 404);
        $html = $this->previews->render($request->user(), $site, $pageId, $request->boolean('editing'), $request);

        return response($html)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Cache-Control', 'no-store, private');
    }
}
