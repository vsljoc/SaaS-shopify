<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
// use Illuminate\Support\Facades\View;
use Illuminate\View\View;
use App\Http\Requests\Auth\AuthRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Auth\Events\Verified;
use Modules\Tanent\Services\TenantServiceInterface;
use App\Services\SiteOverviewService;

class AuthController extends Controller
{
    protected AuthService $authService;
    public function __construct(AuthService $authService, private TenantServiceInterface $tenants)
    {
        $this->authService = $authService;
    }
    public function normalUserRegisterShow(): View
    {
        return view('auth.register');
    }

    public function normalUserLoginShow(): View
    {
        return view('auth.login');
    }

    public function normalUserLogin(AuthRequest $request): RedirectResponse
    {
        $this->authService->normalUserLoginService($request->validated(), $request);
        return redirect()->intended($request->user()->hasVerifiedEmail() ? '/dashboard' : '/email/verify');
    }
    public function normalUserRegister(AuthRequest $request): RedirectResponse
    {
        $this->authService->normalUserRegisterService($request->validated(), $request);
        return redirect()->route('verification.notice');
    }

    public function verificationNotice(): View
    {
        return view('auth.verify-email');
    }

    public function verifyEmail(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->route('dashboard');
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return back()->with('status', 'Verification link sent.');
    }

    public function verifyLocal(Request $request): RedirectResponse
    {
        abort_unless(app()->environment('local') && config('mail.default') === 'log', 404);
        if ($request->user()->markEmailAsVerified()) {
            event(new Verified($request->user()));
        }
        return redirect()->route('dashboard')->with('status', 'Email verified for local testing.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('auth/login');
    }

    public function dashboard(): View|RedirectResponse
    {
        if (! request()->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }
        $sites = $this->tenants->listOwned(request()->user());

        return view('common.dashboard', [
            'sites' => $sites,
            'overview' => app(SiteOverviewService::class)->forSites($sites),
        ]);
    }
}
