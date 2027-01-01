<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Mcp\McpKeys;
use App\Services\Mcp\McpSession;
use App\Services\Mcp\McpSignIn;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the AI connector (/mcp). The only way in is "Authorization: Bearer" with a person's own key, or the token an
 * app got when they connected it by sign-in: no cookie or browser session counts here, and nobody is signed in for the
 * rest of the app. Tools read the session from the request (McpSession) and cannot be reached without one.
 *
 * Hosted AI apps send the requests of all their users from a few addresses. So what one of them does wrong must never
 * stop another: a working key is not held back by an address, and a missing or ended sign-in does not count as a guess.
 */
final class McpKey
{
    /** Longest request in bytes: a full page of 60 sections fits easily. */
    private const MAX_BYTES = 1048576;

    /** Wrong keys from one address in ten minutes before it has to wait. */
    private const WRONG_KEYS = 20;

    public function __construct(private readonly McpKeys $keys) {}

    public function handle(Request $request, Closure $next): Response
    {
        $sent = (string) $request->bearerToken();
        $session = $this->keys->open($sent);
        if (! $session) {
            $wrong = 'mcp-wrong:'.$request->ip();
            if ($sent !== '' && ! str_starts_with($sent, McpSignIn::ACCESS)) {
                if (RateLimiter::tooManyAttempts($wrong, self::WRONG_KEYS)) {
                    return $this->refuse(429, 'Too many wrong keys. Wait a few minutes and try again.', RateLimiter::availableIn($wrong));
                }
                RateLimiter::hit($wrong, 600);
            }

            return $this->refuse(401, 'Not signed in, or the key is wrong or has ended. Sign in from your app, or create a key on the "Connect AI" page and send it as "Authorization: Bearer <key>".', signIn: $sent === '' ? '' : ', error="invalid_token"');
        }
        $limiter = 'mcp-key:'.$session->keyId;
        if (RateLimiter::tooManyAttempts($limiter, McpKeys::PER_MINUTE)) {
            return $this->refuse(429, 'Too many requests. The limit is '.McpKeys::PER_MINUTE.' a minute for each key.', RateLimiter::availableIn($limiter));
        }
        RateLimiter::hit($limiter, 60);
        if (($why = $this->keys->refusal($session->user)) !== null) {
            return $this->refuse(403, $why);
        }
        if (strlen($request->getContent()) > self::MAX_BYTES) {
            return $this->refuse(413, 'This request is larger than 1 MB. Send smaller changes.');
        }
        $this->keys->used($session->keyId, $request->ip());
        $request->attributes->set(McpSession::class, $session);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** @param string|null $signIn set to tell the app where it can sign in (RFC 9728) */
    private function refuse(int $status, string $message, ?int $retryAfter = null, ?string $signIn = null): Response
    {
        return response()->json(['message' => $message], $status, array_filter([
            'Cache-Control' => 'no-store',
            'WWW-Authenticate' => $signIn === null ? null : 'Bearer realm="mcp"'.$signIn.', resource_metadata="'.route('api.mcp.resource').'", scope="'.implode(' ', array_keys(McpKeys::SCOPES)).'"',
            'Retry-After' => $retryAfter === null ? null : (string) $retryAfter,
        ]));
    }
}
