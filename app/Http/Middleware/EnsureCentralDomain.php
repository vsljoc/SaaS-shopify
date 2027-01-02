<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Calendar\OwnAddress;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCentralDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        // A booking page may also answer at a domain of its owner, and only that page does.
        abort_unless(OwnAddress::isPlatform($request->getHost()) || OwnAddress::serves($request), 404);

        return $next($request);
    }
}
