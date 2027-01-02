<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Platform\Guides;
use App\Platform\Screens;
use App\Services\LastSite;
use App\Services\SetupGuides;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Tanent\Services\TenantServiceInterface;

/** "Setup guide": every feature with how far it is, and one page for each of them. */
final class SetupGuideController extends Controller
{
    public function __construct(private readonly SetupGuides $guides, private readonly Screens $screens, private readonly TenantServiceInterface $tenants, private readonly LastSite $last) {}

    public function index(Request $request): View
    {
        $site = $this->site($request);

        return view('guides.index', ['site' => $site, 'guides' => $this->guides->all($request->user(), $site, $this->screens->menu($request->user(), $site))]);
    }

    public function show(Request $request, string $guide): View
    {
        $site = $this->site($request);
        $found = Guides::of($guide) === null ? null : $this->guides->one($guide, $request->user(), $site, $this->screens->menu($request->user(), $site));
        abort_if($found === null, 404);

        return view('guides.show', ['site' => $site, 'guide' => $found]);
    }

    private function site(Request $request): ?Tenant
    {
        return $this->last->of($this->tenants->listOwned($request->user()));
    }
}
