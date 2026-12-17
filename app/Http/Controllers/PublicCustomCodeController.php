<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant\SitePage;
use App\Repositories\SiteCustomCodeRepository;
use App\Repositories\SiteThemeRepository;
use Illuminate\Http\Response;

class PublicCustomCodeController extends Controller
{
    public function __construct(
        private readonly SiteCustomCodeRepository $codes,
        private readonly SiteThemeRepository $themes,
    ) {}

    public function __invoke(string $kind, ?int $pageId = null): Response
    {
        $site = tenancy()->tenant;
        abort_unless($this->themes->isLive($site), 404);
        if ($pageId !== null) {
            abort_unless(SitePage::query()->whereKey($pageId)->where('visible', true)->whereNotNull('published')->exists(), 404);
        }
        $body = $this->codes->published($site, $pageId)[$kind];
        return response($body, 200, [
            'Content-Type' => $kind === 'css' ? 'text/css; charset=UTF-8' : 'text/javascript; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
