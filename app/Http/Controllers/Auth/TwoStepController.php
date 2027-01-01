<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoStepSignIn;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** The second step while signing in, and turning it on and off in Account settings. */
final class TwoStepController extends Controller
{
    private const SETUP = 'two_step_setup';

    public function __construct(private readonly TwoStepSignIn $steps) {}

    public function show(Request $request): View|RedirectResponse
    {
        return $this->waiting($request) === null ? redirect()->route('login') : view('auth.two-step');
    }

    public function signIn(Request $request): RedirectResponse
    {
        $user = $this->waiting($request);
        if ($user === null) {
            return redirect()->route('login')->with('status', 'That took a little long. Log in again.');
        }
        $code = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.*' => 'Type the code from your app.'])['code'];
        $this->steps->check($user, $code);
        $request->session()->forget(TwoStepSignIn::PENDING);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended($user->hasVerifiedEmail() ? '/dashboard' : '/email/verify');
    }

    public function begin(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($this->steps->on($user), 409);
        $this->password($request);
        $request->session()->put(self::SETUP, ['secret' => encrypt(Totp::secret()), 'at' => now()->getTimestamp()]);

        return $this->back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        $secret = self::setup($request);
        if ($secret === null || $this->steps->on($user)) {
            return $this->back();
        }
        $code = $request->validateWithBag('twoStep', ['code' => ['required', 'string', 'max:20']], ['code.*' => 'Type the code your app shows.'])['code'];
        $codes = $this->bag(fn (): array => $this->steps->turnOn($user, $secret, $code));
        $request->session()->forget(self::SETUP);

        return $this->back()->with('two_step_codes', $codes)->with('status', 'Two-step sign-in is on.');
    }

    public function codes(Request $request): RedirectResponse
    {
        abort_unless($this->steps->on($request->user()), 409);
        $this->password($request);

        return $this->back()->with('two_step_codes', $this->steps->newCodes($request->user()))->with('status', 'The old recovery codes stopped working.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($this->steps->on($user)) {
            $this->password($request);
            $this->steps->turnOff($user);
        }
        $request->session()->forget(self::SETUP);

        return $this->back()->with('status', 'Two-step sign-in is off.');
    }

    /** The secret somebody is adding to their app right now. */
    public static function setup(Request $request): ?string
    {
        $setup = $request->session()->get(self::SETUP);

        return is_array($setup) && now()->getTimestamp() - (int) $setup['at'] < 1800 ? (string) decrypt($setup['secret']) : null;
    }

    private function password(Request $request): void
    {
        $password = $request->validateWithBag('twoStep', ['password' => ['required', 'string', 'max:200']], ['password.*' => 'Type your password.'])['password'];
        $this->bag(fn () => $this->steps->needPassword($request->user(), $password));
    }

    private function bag(callable $do): mixed
    {
        try {
            return $do();
        } catch (\Illuminate\Validation\ValidationException $problem) {
            throw $problem->errorBag('twoStep');
        }
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('settings.edit').'#two-step');
    }

    /** Who gave the right password a moment ago. A password changed since then ends it. */
    private function waiting(Request $request): ?User
    {
        $pending = $request->session()->get(TwoStepSignIn::PENDING);
        if (! is_array($pending) || now()->getTimestamp() - (int) $pending['at'] > 600) {
            return null;
        }
        $user = User::query()->find($pending['id']);

        return $user !== null && $user->getAttribute('suspended_at') === null && hash_equals((string) $pending['stamp'], hash('sha256', $user->getAuthPassword())) ? $user : null;
    }
}
