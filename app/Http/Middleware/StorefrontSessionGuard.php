<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a shopper out of sessions that started before their password changed (on another device,
 * or before a reset): the session keeps a fingerprint of the password hash from sign-in and it
 * must still match (design/notes/ACCOUNT.md).
 */
class StorefrontSessionGuard
{
    public const KEY = 'storefront_fingerprint';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }
        $guard = Auth::guard('storefront');
        $customer = $guard->user();
        if ($customer !== null) {
            $stored = $request->session()->get(self::KEY);
            $current = $customer->sessionFingerprint();
            if ($stored === null) {
                $request->session()->put(self::KEY, $current);
            } elseif (! hash_equals((string) $stored, $current) || $customer->deleted_at !== null) {
                $guard->logout();
                $request->session()->forget(self::KEY);
                $request->session()->regenerate();

                return redirect()->route('storefront.login')->with('status', 'Your password was changed, so you were signed out. Sign in with the new password.');
            }
        }

        return $next($request);
    }
}
