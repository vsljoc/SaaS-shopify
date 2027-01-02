<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Attention;
use App\Services\SetupGuides;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** After somebody changed something, what needs a look is read again: a solved alert is gone on the very next page. */
final class ForgetAttention
{
    public function __construct(private readonly Attention $attention, private readonly SetupGuides $guides) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethodSafe() && ! $request->isAttemptingPrecognition() && ($user = $request->user()) !== null) {
            $this->attention->forget($user);
            $this->guides->forget($user);
        }

        return $response;
    }
}
