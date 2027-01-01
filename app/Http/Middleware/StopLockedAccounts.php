<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AuthService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Somebody the platform locked out is signed out at their next click, wherever they are signed in. */
final class StopLockedAccounts
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->getAttribute('suspended_at') === null) {
            return $next($request);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson() ? response()->json(['message' => AuthService::LOCKED], 403) : redirect()->route('login')->withErrors(['email' => AuthService::LOCKED]);
    }
}
