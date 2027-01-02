<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Repositories\PlatformSettingsRepository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

/**
 * The mail server the platform sends with. The platform owner can enter one under Platform → Mail; until then, and when
 * it is switched off, the one in the server's settings file (MAIL_*) is used. The password is stored encrypted and is
 * never shown again.
 */
class MailServer
{
    public const SETTING = 'mail_server';

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    /** Without the password. @return array{on: bool, host: string, port: int, security: string, username: string, from_address: string, from_name: string, has_password: bool} */
    public function shown(): array
    {
        $s = $this->settings->read(self::SETTING);

        return ['on' => (bool) ($s['on'] ?? false), 'host' => (string) ($s['host'] ?? ''), 'port' => (int) ($s['port'] ?? 587), 'security' => (string) ($s['security'] ?? 'tls'), 'username' => (string) ($s['username'] ?? ''),
            'from_address' => (string) ($s['from_address'] ?? ''), 'from_name' => (string) ($s['from_name'] ?? config('platform.name')), 'has_password' => ! empty($s['password'])];
    }

    /** What is in force now, for the screen. @return array{from: string, own: bool} */
    public function inForce(): array
    {
        $s = $this->shown();

        return ['from' => $s['on'] ? $s['from_address'] : (string) config('mail.from.address'), 'own' => $s['on']];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return ?string what the mail server answered when it did not let us in; then nothing is saved
     */
    public function save(array $data, int $by): ?string
    {
        $old = $this->settings->read(self::SETTING);
        $new = array_intersect_key($data, array_flip(['host', 'port', 'security', 'username', 'from_address', 'from_name']));
        $new['on'] = (bool) $data['on'];
        // A saved password belongs to its server: it is never sent to another one.
        $same = ($old['host'] ?? null) === $new['host'] && ($old['username'] ?? null) === $new['username'];
        $new['password'] = ($data['password'] ?? '') !== '' ? Crypt::encryptString((string) $data['password']) : ($same ? ($old['password'] ?? null) : null);
        if ($new['on'] && ! $new['password']) {
            return 'Enter the password of this mail account.';
        }
        if ($new['on'] && ($why = $this->trouble($this->transport($new)))) {
            return $why;
        }
        $this->settings->write(self::SETTING, $new, $by);
        $this->apply();
        Mail::purge('smtp');
        // The worker that sends queued mail read the old settings when it started.
        rescue(fn () => Artisan::call('queue:restart'));

        return null;
    }

    /** Puts the saved server in force. Runs when the first mail of a request or worker is made. */
    public function apply(): void
    {
        $set = rescue(function (): ?array {
            $s = $this->settings->read(self::SETTING);

            return empty($s['on']) ? null : ['mail.default' => 'smtp', 'mail.mailers.smtp' => $this->transport($s), 'mail.from' => ['address' => $s['from_address'], 'name' => $s['from_name']]];
        });
        // What the settings file says is kept, for when this is switched off again in a worker that runs on.
        $file = config('mail.settings_file');
        if ($set !== null && $file === null) {
            config(['mail.settings_file' => ['mail.default' => config('mail.default'), 'mail.mailers.smtp' => config('mail.mailers.smtp'), 'mail.from' => config('mail.from')]]);
        }
        config($set ?? $file ?? []);
    }

    /** Signs in to the mail server without sending anything. Null when that works. @param array<string, mixed> $transport */
    protected function trouble(array $transport): ?string
    {
        try {
            $smtp = Mail::build($transport)->getSymfonyTransport();
            if ($smtp instanceof SmtpTransport) {
                $smtp->start();
                $smtp->stop();
            }

            return null;
        } catch (TransportExceptionInterface $refused) {
            report($refused);

            return 'The mail server did not let us in. Check the address, port, user name and password. Nothing was saved.';
        }
    }

    /** @param array<string, mixed> $s @return array<string, mixed> */
    private function transport(array $s): array
    {
        return ['transport' => 'smtp', 'scheme' => $s['security'] === 'ssl' ? 'smtps' : 'smtp', 'host' => $s['host'], 'port' => (int) $s['port'], 'username' => $s['username'],
            'password' => Crypt::decryptString($s['password']), 'require_tls' => true, 'timeout' => 10, 'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null];
    }
}
