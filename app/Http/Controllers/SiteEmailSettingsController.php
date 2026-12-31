<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SiteEmailSetting;
use App\Models\Tenant;
use App\Services\SiteMailService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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
        $custom = $request->input('mailer') === 'custom';
        $saved = SiteEmailSetting::query()->where('tenant_id', $site->id)->first()?->encrypted_smtp_password;
        // The port says which kind of connection it is, so the form asks once.
        $request->mergeIfMissing(['smtp_scheme' => match ((string) $request->input('smtp_port')) { '465' => 'smtps', '587' => 'smtp', default => null }]);
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'], 'mailer' => ['required', 'in:platform,custom'],
            'from_name' => ['nullable', 'string', 'max:120'], 'from_address' => ['nullable', 'required_if:mailer,custom', 'email', 'max:255'],
            'smtp_host' => ['nullable', 'required_if:mailer,custom', 'string', 'max:255', 'regex:/\A[a-z0-9][a-z0-9.-]*\.[a-z]{2,}\z/i', ...($custom ? [$this->publicHost(...)] : [])],
            'smtp_port' => ['nullable', 'required_if:mailer,custom', 'integer', 'in:465,587'], 'smtp_scheme' => ['nullable', 'required_if:mailer,custom', 'in:smtp,smtps'],
            'smtp_username' => ['nullable', 'required_if:mailer,custom', 'string', 'max:255'],
            'smtp_password' => ['nullable', Rule::requiredIf($custom && ! $saved), 'string', 'max:500'],
        ], [
            'from_address.required_if' => 'Your own server needs a sender address.', 'smtp_host.required_if' => 'Enter the address of your mail server.',
            'smtp_host.regex' => 'Write the server name only, like smtp.example.com.', 'smtp_port.required_if' => 'Choose the port your provider names.',
            'smtp_username.required_if' => 'Enter the user name of the mailbox.', 'smtp_password.required' => 'Enter the password of the mailbox.',
        ]);
        $settings = $this->mail->settings($site);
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

    /** Mail is only sent to servers on the public internet, never into our own network. */
    private function publicHost(string $attribute, mixed $host, Closure $fail): void
    {
        $ip = gethostbyname(strtolower((string) $host));
        if ($ip === strtolower((string) $host) || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $fail('No public mail server answers to this name. Check it at your email provider.');
        }
    }
}
