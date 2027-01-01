<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Services\AccountPasswords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountSettingsController extends Controller
{
    public function edit(Request $request, \App\Services\TwoStepSignIn $steps): View
    {
        $user = $request->user();

        return view('common.settings', ['user' => $user, 'twoStepOn' => $steps->on($user), 'twoStepLeft' => $steps->codesLeft($user), 'twoStepSecret' => Auth\TwoStepController::setup($request)]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());
        return back()->with('status', 'Profile updated.');
    }

    public function password(UpdatePasswordRequest $request, AccountPasswords $passwords): RedirectResponse
    {
        $request->session()->regenerate(true);
        $passwords->change($request->user(), $request->validated('password'), $request->session()->getId());
        return back()->with('status', 'Password changed. You are still signed in on this device and signed out on the others.');
    }
}
