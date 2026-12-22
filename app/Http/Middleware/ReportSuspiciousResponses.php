<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\AdminSecurityAlerts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ReportSuspiciousResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $status = $response->getStatusCode();
        if (in_array($status, [400, 403, 404, 419, 429], true) || $status >= 500) {
            rescue(fn () => app(AdminSecurityAlerts::class)->report(new HttpException($status)));
        }
        return $response;
    }
}
