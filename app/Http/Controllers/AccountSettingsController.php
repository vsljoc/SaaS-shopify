<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AccountSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('common.settings', ['user' => $request->user()]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());
        return back()->with('status', 'Profile updated.');
    }

    public function password(UpdatePasswordRequest $request): RedirectResponse
    {
        $request->user()->forceFill(['password' => Hash::make($request->validated('password'))])->save();
        $request->session()->regenerate();
        return back()->with('status', 'Password changed. You are still signed in on this device.');
    }
}
