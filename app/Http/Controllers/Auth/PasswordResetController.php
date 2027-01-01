<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccountPasswords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** "Forgot your password?" for platform accounts: a link by email, then a new password. */
class PasswordResetController extends Controller
{
    public function __construct(private readonly AccountPasswords $passwords) {}

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $this->tidyEmail($request);
        $email = $request->validate(['email' => ['required', 'string', 'email', 'max:255']], ['email.*' => 'Enter the email address of your account.'])['email'];
        $this->passwords->sendLink($email);

        // The same answer whether or not the address has an account.
        return redirect()->route('password.request')->withInput(['email' => $email])
            ->with('status', 'If '.$email.' has an account, a link to choose a new password is on its way. It works for '.AccountPasswords::minutes().' minutes.');
    }

    public function edit(Request $request, string $token): Response
    {
        $email = $request->query('email');

        // The address of this page holds the token: no other site may learn it.
        return response()->view('auth.reset-password', ['token' => $token, 'email' => is_string($email) ? $email : ''])
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $request): RedirectResponse
    {
        $this->tidyEmail($request);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', AccountPasswords::rule()],
        ], [
            'email.*' => 'Enter the email address of your account.',
            'password.required' => 'Choose a new password.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);
        $this->passwords->reset($data['email'], $data['token'], $data['password']);

        return redirect()->route('login')->withInput(['email' => $data['email']])->with('status', 'Your password was changed. Log in with the new one.');
    }

    private function tidyEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
    }
}
