<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Models\Tenant;
use App\Platform\Screens;
use App\Services\Attention;
use App\Services\SiteOverviewService;
use Illuminate\Support\Collection;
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
    private const LAST_SITE = 'shell.site';

    private ?Collection $sites = null;

    public function __construct(
        private readonly TenantServiceInterface $tenants,
        private readonly SiteOverviewService $overview,
        private readonly Attention $attention,
        private readonly Screens $screens,
    ) {}

    public function compose(View $view): void
    {
        $user = auth()->user();
        if ($this->sites === null) {
            $this->sites = $user ? $this->tenants->listOwned($user) : collect();
        }
        $data = $view->getData();
        $site = $data['shellSite'] ?? null;
        $here = $site ?? $this->siteOpenedLast();
        if ($site !== null && $this->sites->contains('id', $site->id)) {
            session([self::LAST_SITE => $site->id]);
        }
        $seen = $user ? $this->attention->for($user, $this->sites) : ['items' => [], 'counts' => [], 'sites' => []];
        $facts = $here ? ($seen['sites'][$here->id] ?? []) : [];

        $view->with([
            'shellUser' => $user,
            'shellSites' => $this->sites,
            'shellHere' => $here,
            'shellMenu' => $this->screens->menu($user, $here),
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

    /** Whole records only: the list of sites has a few columns, and a hotel is told by its template. */
    private function siteOpenedLast(): ?Tenant
    {
        $active = $this->sites->where('status', 'active');
        $id = $active->firstWhere('id', session(self::LAST_SITE))?->id ?? $active->first()?->id;

        return $id === null ? null : Tenant::query()->find($id);
    }
}
