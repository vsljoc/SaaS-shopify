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
            $this->tenancy->initialize($this->activeTenant($request->getHost()));

            return $next($request);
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

        abort_unless($tenant->status === 'active', 404);

        return $tenant;
    }
}
