<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class WidgetTransport
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');
        try {
            // Widget code runs inside our iframe. No cross-origin API access or cookies.
            abort_unless($request->header('Origin') === $request->getSchemeAndHttpHost(), 403);
            abort_if((int) $request->header('Content-Length', 0) > 16000, 413);
            $response = $next($request);
        } catch (\Throwable $error) {
            $status = $error instanceof ValidationException ? 422 : ($error instanceof HttpExceptionInterface ? $error->getStatusCode() : 503);
            if ($status >= 500) {
                report($error);
            }
            $response = response()->json([], $status);
        }
        // Laravel may have rendered an exception inside the routing pipeline already.
        if ($response->getStatusCode() >= 400) {
            $status = $response->getStatusCode();
            $message = match ($status) {
                401 => 'This chat session expired. Start a new chat.',
                409 => 'This request or published information changed. Please send a new question.',
                422 => 'The question could not be answered. Check your message or try again later.',
                429 => 'This chat has reached a temporary usage limit. Please try again later.',
                default => 'This chatbot is unavailable. Please contact the website directly.',
            };
            $response = response()->json(['message' => $message], $status);
        }
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
