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

    public function normalUserRegister(AuthRequest $request): RedirectResponse
    {
        $this->authService->normalUserRegisterService($request->validated());

        return redirect()->intended('dashboard');
    }
}
