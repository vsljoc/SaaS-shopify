<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\TwoStepSignIn;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The platform owner's screens open only after the owner turned on two-step sign-in (config platform.two_step_required). */
final class RequireTwoStep
{
    public function __construct(private readonly TwoStepSignIn $steps) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (str_starts_with((string) $request->route()?->getName(), 'platform.') && $this->steps->missing($request->user())) {
            return $request->expectsJson() ? response()->json(['message' => 'Turn on two-step sign-in first.'], 403)
                : redirect()->to(route('settings.edit').'#two-step')->with('two_step_needed', true);
        }

        return $next($request);
    }
}
