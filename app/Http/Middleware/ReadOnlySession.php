<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\NullSessionHandler;
use SessionHandlerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * For background reads such as balance refreshes and inbox polls: the session is read (so the user is signed in)
 * but never written back. Otherwise a poll would use up a one-time message meant for the next page, or save an
 * older copy of the session over one a form submission had just written.
 */
final class ReadOnlySession
{
    private const KEY = '_readonly_session_handler';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            $session = $request->session();
            // Kept on the request: Laravel builds a new instance of this class to call terminate().
            $request->attributes->set(self::KEY, $session->getHandler());
            $session->setHandler(new NullSessionHandler);
        }

        return $next($request);
    }

    /** Runs after the session was "saved" to nowhere: put the real store back for anything that follows. */
    public function terminate(Request $request, Response $response): void
    {
        $handler = $request->attributes->get(self::KEY);
        if ($handler instanceof SessionHandlerInterface && $request->hasSession()) {
            $request->session()->setHandler($handler);
        }
    }
}
