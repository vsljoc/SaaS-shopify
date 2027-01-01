<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedOnDomainException;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Stancl\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;

class InitializeActiveTenant
{
    public function __construct(
        private readonly DomainTenantResolver $resolver,
        private readonly Tenancy $tenancy,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $site = $this->activeTenant($request->getHost());
            if ($site->status === \App\Services\SiteLifecycle::SUSPENDED) {
                return response()->view('errors.site-offline', [], 503, ['Retry-After' => '86400', 'Cache-Control' => 'no-store']);
            }
            // A site with an address of its own is at home there; orders on their way back from a payment stay where they began.
            if ($site->main_domain && $request->getHost() === $site->platform_host && $request->isMethodSafe() && ! $request->is('order/*', 'webhooks/*', '_custom-code/*')) {
                return new \Illuminate\Http\RedirectResponse('https://'.$site->main_domain.$request->getRequestUri(), 302);
            }
            $this->tenancy->initialize($site);

            return app(\App\Services\SiteTraffic::class)->after($site, $request, $next($request));
        } finally {
            if ($this->tenancy->initialized) {
                $this->tenancy->end();
            }
            DomainTenantResolver::$currentDomain = null;
        }
    }

    private function activeTenant(string $host): Tenant
    {
        try {
            $tenant = $this->resolver->resolveWithoutCache($host);
        } catch (TenantCouldNotBeIdentifiedOnDomainException) {
            abort(404);
        }

        abort_unless(in_array($tenant->status, ['active', \App\Services\SiteLifecycle::SUSPENDED], true), 404);

        return $tenant;
    }
}
