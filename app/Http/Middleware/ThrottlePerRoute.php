<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * The `throttle` middleware, counted for each route on its own. Laravel counts every limit without a name together
 * for one person, so ten quick saves on one page would answer "too many requests" on a page never used before.
 * Limits that have a name or a prefix keep the counter they share on purpose.
 */
final class ThrottlePerRoute extends ThrottleRequests
{
    /** Checks before saving (CheckBeforeSaving) save nothing, so they have their own, wider limit. */
    private const CHECKS = 120;

    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        if (is_string($maxAttempts) && func_num_args() === 3 && $this->limiter->limiter($maxAttempts) !== null) {
            return parent::handle($request, $next, $maxAttempts);
        }
        if ($request instanceof Request && CheckBeforeSaving::isCheck($request)) {
            return parent::handle($request, $next, self::CHECKS, 1, 'check|');
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix !== '' ? $prefix : $this->routeKey($request));
    }

    private function routeKey(Request $request): string
    {
        $route = $request->route();

        return $route === null ? '' : 'route|'.($route->getName() ?? $request->method().' '.$route->uri()).'|';
    }
}
