<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\GoogleApp;
use App\Services\GoogleSignIn;
use App\Services\SalesCart;
use App\Services\TwoStepSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** "Continue with Google" on login, signup and the public checkout. */
final class GoogleSignInController extends Controller
{
    private const SESSION = 'google_sign_in';

    public function __construct(private readonly GoogleApp $app, private readonly GoogleSignIn $google) {}

    public function start(Request $r): RedirectResponse
    {
        abort_unless($this->app->signIn(), 404);
        $state = Str::random(48);
        $r->session()->put(self::SESSION, ['state' => $state, 'buying' => $r->query('from') === 'checkout', 'expires' => now()->addMinutes(10)->getTimestamp()]);

        return redirect()->away($this->google->url($state, route('auth.google.callback')));
    }

    public function callback(Request $r, TwoStepSignIn $steps, SalesCart $cart): RedirectResponse
    {
        abort_unless($this->app->signIn(), 404);
        $pending = $r->session()->pull(self::SESSION);
        $ours = is_array($pending) && $pending['expires'] >= now()->getTimestamp() && is_string($r->query('state')) && hash_equals($pending['state'], $r->query('state'));
        if (! $ours) {
            return redirect()->route('login')->withErrors(['google' => 'That took a little long. Choose "Continue with Google" again.']);
        }
        if (! is_string($r->query('code'))) {
            return redirect()->route('login')->withErrors(['google' => 'You did not finish signing in at Google. Try again, or use your password.']);
        }
        try {
            $user = $this->google->account($this->google->who($r->query('code'), route('auth.google.callback')));
        } catch (ValidationException $no) {
            return redirect()->route('login')->withErrors($no->errors());
        }
        $r->session()->regenerate();
        if ($steps->on($user)) {
            $r->session()->put(TwoStepSignIn::PENDING, ['id' => $user->getKey(), 'at' => now()->getTimestamp(), 'stamp' => hash('sha256', $user->getAuthPassword())]);

            return redirect()->route('auth.two-step');
        }
        Auth::login($user);
        $cart->keep($r, $user);
        $buying = $pending['buying'] || $user->wasRecentlyCreated ? $cart->resume($r, $user) : null;

        return $buying !== null ? redirect()->to($buying) : redirect()->intended(route('dashboard'));
    }
}
