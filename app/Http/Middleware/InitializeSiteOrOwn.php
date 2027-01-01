<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\OwnSite;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the few site routes that also answer on the platform's own address: there the platform's own website is the
 * site (App\Services\OwnSite), anywhere else the site of the host as usual.
 */
class InitializeSiteOrOwn
{
    public function __construct(private readonly InitializeActiveTenant $byHost, private readonly OwnSite $own, private readonly Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getHost(), config('tenancy.central_domains'), true)) {
            return $this->byHost->handle($request, $next);
        }
        $site = $this->own->live();
        abort_unless($site, 404);
        $this->tenancy->initialize($site);
        try {
            return app(\App\Services\SiteTraffic::class)->after($site, $request, $next($request));
        } finally {
            if ($this->tenancy->initialized) {
                $this->tenancy->end();
            }
        }
    }
}
