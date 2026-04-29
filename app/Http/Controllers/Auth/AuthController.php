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

class AuthController extends Controller
{
    protected AuthService $authService;
    public function __construct(AuthService $authService)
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

    public function dashboard(): View
    {
        $user = auth()->user();

        return match ($user->role) {
            'super_admin' => view('auth.super_admin_dashboard'),
            'admin'       => view('auth.admin_dashboard'),
            default       => view('auth.dashboard'), // This is for 'guest'
        };
    }

    public function normalUserLogin(AuthRequest $request): RedirectResponse
    {
        $this->authService->normalUserLoginService($request->validated());

        // Redirect based on role
        return $this->redirectBasedOnRole(auth()->user());
    }
    public function normalUserRegister(AuthRequest $request): RedirectResponse
    {
        $this->authService->normalUserRegisterService($request->validated());

        return redirect()->intended('dashboard');
    }


    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('auth/login'); // Or redirect to '/' if you prefer
    }

    protected function redirectBasedOnRole($user): RedirectResponse
    {
        return redirect()->intended('/dashboard');
    }
}
