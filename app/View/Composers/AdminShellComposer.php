<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Services\SiteOverviewService;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Modules\Tanent\Services\TenantServiceInterface;

/**
 * Supplies the admin shell with the signed-in account, the sites it can open (sidebar and site
 * switcher) and, in site context, the current site's state: live or not, whether a draft exists
 * and the open-order badge. Membership is read on the central connection; the site state is read
 * by SiteOverviewService in its own tenant context, so it is fetched only while tenancy is not
 * initialised (views never initialise tenancy).
 *
 * Pages may pass 'navCounts' and/or 'shellState' themselves; supplied values are never overridden.
 */
final class AdminShellComposer
{
    private ?Collection $sites = null;

    public function __construct(
        private readonly TenantServiceInterface $tenants,
        private readonly SiteOverviewService $overview,
    ) {}

    public function compose(View $view): void
    {
        $user = auth()->user();
        if ($this->sites === null) {
            $this->sites = $user ? $this->tenants->listOwned($user) : collect();
        }

        $view->with(['shellUser' => $user, 'shellSites' => $this->sites]);

        $site = $view->getData()['shellSite'] ?? null;
        if (! $site || $view->offsetExists('shellState') || tenancy()->initialized) {
            return;
        }

        $state = $this->overview->shellState($site);
        $view->with('shellState', $state);

        // Sidebar badge: open orders for the current store, unless the page already supplied counts.
        if (! $view->offsetExists('navCounts') && ($state['open_orders'] ?? null) !== null) {
            $view->with('navCounts', ['orders' => $state['open_orders']]);
        }
    }
}
