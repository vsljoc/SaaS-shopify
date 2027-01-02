<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\PlatformSettingsRepository;
use App\Services\AuditLog;
use App\Services\GoogleApp;
use App\Services\ToolSwitches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Platform console → Google: our app at Google, for signing in, calendars and Meet links. */
final class PlatformGoogleController extends Controller
{
    public function __construct(private readonly GoogleApp $app) {}

    public function edit(PlatformSettingsRepository $settings, ToolSwitches $tools): View
    {
        return view('platform.google', ['google' => $this->app->shown(), 'meet' => $tools->on('calendar.meet'), 'changed' => $settings->lastChange(GoogleApp::SETTING),
            'addresses' => ['Signing in' => route('auth.google.callback'), 'Calendar and Meet' => route('calendar.connect.callback', 'google')]]);
    }

    public function update(Request $r, AuditLog $audit): RedirectResponse
    {
        $d = $r->validate([
            'client_id' => ['nullable', 'string', 'max:200', 'regex:/\A[a-z0-9-]+\.apps\.googleusercontent\.com\z/i'], 'client_secret' => ['nullable', 'string', 'max:200', 'regex:/\A\S+\z/'], 'sign_in' => ['required', 'boolean'],
        ], ['client_id.*' => 'Copy the whole client ID. It ends in .apps.googleusercontent.com.', 'client_secret.*' => 'Copy the client secret without spaces.']);
        [$id, $secret, $on] = [(string) ($d['client_id'] ?? ''), (string) ($d['client_secret'] ?? ''), (bool) $d['sign_in']];
        // Switching the button off always works, also with keys that Google refuses.
        $why = $id !== '' && ($secret !== '' || $on) ? $this->app->refused($id, $secret) : null;
        if ($why ??= $this->app->save($id, $secret, $on, (int) $r->user()->id)) {
            return back()->withErrors(['client_secret' => $why])->withInput($r->except('client_secret'));
        }
        $audit->add('platform.google', 'Google settings saved, "Continue with Google" is '.($this->app->signIn() ? 'on' : 'off'), user: $r->user());

        return redirect()->route('platform.google')->with('status', $this->app->signIn() ? 'Saved. People can continue with Google now.' : 'Saved.');
    }
}
