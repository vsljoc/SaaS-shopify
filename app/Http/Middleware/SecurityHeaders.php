<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Safe defaults for every response. Pages may only be framed by this site, so another site cannot load the
 * dashboard in a hidden frame and trick a signed-in user into clicking (clickjacking). Responses that set
 * their own framing policy, such as the chat widget and meeting rooms, keep it.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;
        $csp = (string) $headers->get('Content-Security-Policy', '');
        if (! $headers->has('X-Frame-Options') && ! str_contains($csp, 'frame-ancestors')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
            if ($csp === '') {
                $headers->set('Content-Security-Policy', "frame-ancestors 'self'");
            }
        }
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        if (! $headers->has('X-Content-Type-Options')) {
            $headers->set('X-Content-Type-Options', 'nosniff');
        }

        return $response;
    }
}
