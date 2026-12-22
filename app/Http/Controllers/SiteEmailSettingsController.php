<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SiteMailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class SiteEmailSettingsController extends Controller
{
    public function __construct(private readonly SiteMailService $mail) {}

    public function edit(string $tenantId): View
    {
        $site = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $site);
        return view('sites.email-settings', ['site' => $site, 'settings' => $this->mail->settings($site)]);
    }

    public function update(Request $request, string $tenantId): RedirectResponse
    {
        $site = Tenant::findOrFail($tenantId);
        Gate::authorize('manage', $site);
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'], 'mailer' => ['required', 'in:platform,custom'],
            'from_name' => ['nullable', 'string', 'max:120'], 'from_address' => ['nullable', 'email', 'max:255'],
            'smtp_host' => ['nullable', 'string', 'max:255', 'regex:/\A[a-z0-9][a-z0-9.-]*\.[a-z]{2,}\z/i'],
            'smtp_port' => ['nullable', 'integer', 'in:465,587'], 'smtp_scheme' => ['nullable', 'in:smtp,smtps'],
            'smtp_username' => ['nullable', 'string', 'max:255'], 'smtp_password' => ['nullable', 'string', 'max:500'],
        ]);
        $settings = $this->mail->settings($site);
        if ($data['mailer'] === 'custom') {
            $host = strtolower((string) ($data['smtp_host'] ?? ''));
            $ip = gethostbyname($host);
            if ($host === '' || $ip === $host || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
                || empty($data['from_address']) || empty($data['smtp_username'])
                || (empty($data['smtp_password']) && ! $settings->encrypted_smtp_password)
                || empty($data['smtp_port']) || empty($data['smtp_scheme'])) {
                throw ValidationException::withMessages(['smtp_host' => 'Enter complete public SMTP settings.']);
            }
        }
        $settings->fill([
            'enabled' => $request->boolean('enabled'), 'mailer' => $data['mailer'],
            'from_name' => $data['from_name'] ?? null, 'from_address' => $data['from_address'] ?? null,
            'smtp_host' => $data['smtp_host'] ?? null, 'smtp_port' => $data['smtp_port'] ?? null,
            'smtp_scheme' => $data['smtp_scheme'] ?? null, 'smtp_username' => $data['smtp_username'] ?? null,
        ]);
        if (! empty($data['smtp_password'])) {
            $settings->encrypted_smtp_password = $data['smtp_password'];
        }
        $settings->save();
        return back()->with('status', 'Email settings saved.');
    }
}
