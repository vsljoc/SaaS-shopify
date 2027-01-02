<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Platform\Screens;
use App\Services\Attention;
use App\Services\LastSite;
use App\Services\SetupGuides;
use App\Services\SiteOverviewService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Modules\Tanent\Services\TenantServiceInterface;

/**
 * Supplies the shell (layouts.admin) with the signed-in account, the sites it can open, the menu, what needs a look
 * in any tool, and the site whose own screens stand in the menu: the site of the page, otherwise the one opened last.
 *
 * In site context the page also gets that site's state (live or not, draft, open orders), read in its own tenant
 * context, so only while tenancy is not initialised (views never initialise tenancy).
 *
 * Pages may pass 'navCounts' and/or 'shellState' themselves; supplied values are never overridden.
 */
final class AdminShellComposer
{
    private ?Collection $sites = null;

    public function __construct(
        private readonly TenantServiceInterface $tenants,
        private readonly SiteOverviewService $overview,
        private readonly Attention $attention,
        private readonly Screens $screens,
        private readonly LastSite $last,
        private readonly SetupGuides $guides,
    ) {}

    public function compose(View $view): void
    {
        $user = auth()->user();
        if ($this->sites === null) {
            $this->sites = $user ? $this->tenants->listOwned($user) : collect();
        }
        $data = $view->getData();
        $site = $data['shellSite'] ?? null;
        $here = $site ?? $this->last->of($this->sites);
        if ($site !== null && $this->sites->contains('id', $site->id)) {
            $this->last->remember($site);
        }
        $seen = $user ? $this->attention->for($user, $this->sites) : ['items' => [], 'counts' => [], 'sites' => []];
        $facts = $here ? ($seen['sites'][$here->id] ?? []) : [];

        $menu = $this->screens->menu($user, $here);

        $view->with([
            'shellUser' => $user,
            'shellSites' => $this->sites,
            'shellHere' => $here,
            'shellMenu' => $menu,
            'shellGuide' => $this->guide($menu, $here),
            'shellAlerts' => $seen['items'],
            'shellCounts' => ['inbox' => $seen['counts']['inbox'] ?? 0, 'orders' => $facts['orders'] ?? 0, 'leads' => $facts['leads'] ?? 0, 'hotels' => $facts['requests'] ?? 0],
        ]);

        if (! $site || $view->offsetExists('shellState') || tenancy()->initialized) {
            return;
        }

        $state = $this->overview->shellState($site);
        $view->with('shellState', $state);

        // Menu count: open orders for the current store, unless the page already supplied counts.
        if (! $view->offsetExists('navCounts') && ($state['open_orders'] ?? null) !== null) {
            $view->with('navCounts', ['orders' => $state['open_orders']]);
        }
    }

    /**
     * The setup guide of the screen on show, while something in it is still to do. Only on the first page of a screen.
     *
     * @param  array<string, array{label: string, items: list<array<string, mixed>>}>  $menu
     * @return ?array<string, mixed>
     */
    private function guide(array $menu, ?\App\Models\Tenant $here): ?array
    {
        $route = Route::currentRouteName();
        $screen = Screens::current($route);
        if ($screen === null || Screens::route($screen) !== $route || tenancy()->initialized || ($user = auth()->user()) === null) {
            return null;
        }
        $guide = $this->guides->one($screen, $user, $here, $menu);

        return $guide === null || $guide['works'] ? null : $guide;
    }
}
