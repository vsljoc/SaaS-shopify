<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteEmailSetting;
use App\Models\Tenant;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

final class SiteMailService
{
    public function settings(Tenant $site): SiteEmailSetting
    {
        return SiteEmailSetting::query()->firstOrCreate(['tenant_id' => $site->id],
            ['enabled' => true, 'mailer' => 'platform']);
    }

    public function send(Tenant $site, string $to, Mailable $message, bool $essential = false): bool
    {
        $settings = $this->settings($site);
        if (! $settings->enabled && ! $essential) {
            return false;
        }
        if ($settings->mailer === 'custom') {
            if (! $settings->smtp_host || ! $settings->smtp_port || ! $settings->from_address
                || ! $settings->smtp_username || ! $settings->encrypted_smtp_password) {
                return false;
            }
            $mailer = Mail::build([
                'transport' => 'smtp', 'host' => $settings->smtp_host, 'port' => $settings->smtp_port,
                'scheme' => $settings->smtp_scheme, 'username' => $settings->smtp_username,
                'password' => $settings->encrypted_smtp_password, 'timeout' => 10,
            ]);
            $message->from($settings->from_address, $settings->from_name ?: $site->store_name);
        } else {
            $mailer = Mail::mailer();
        }
        $mailer->to($to)->send($message);
        return true;
    }
}
