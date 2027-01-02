<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\PlatformSettingsRepository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Our app at Google: one client ID and secret for signing in with Google, Google Calendar and Google Meet. The platform
 * owner enters it under Platform → Google; until then the server's settings file is used. The secret is stored
 * encrypted and is never shown again.
 */
final class GoogleApp
{
    public const SETTING = 'google_app';

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    /** @return array{id: ?string, secret: ?string} */
    public function keys(): array
    {
        $s = $this->read();
        if (! empty($s['client_id']) && ! empty($s['secret'])) {
            return ['id' => (string) $s['client_id'], 'secret' => rescue(static fn (): string => Crypt::decryptString((string) $s['secret']))];
        }

        return ['id' => config('calendar_sync.google.client_id') ?: null, 'secret' => config('calendar_sync.google.client_secret') ?: null];
    }

    public function ready(): bool
    {
        $keys = $this->keys();

        return $keys['id'] !== null && $keys['secret'] !== null;
    }

    /** Is "Continue with Google" on the login and signup pages? */
    public function signIn(): bool
    {
        return ! empty($this->read()['sign_in']) && $this->ready();
    }

    /** Without the secret. @return array{client_id: string, has_secret: bool, sign_in: bool, ready: bool, from_file: bool} */
    public function shown(): array
    {
        $s = $this->read();
        $own = ! empty($s['client_id']) && ! empty($s['secret']);

        return ['client_id' => (string) ($s['client_id'] ?? ''), 'has_secret' => ! empty($s['secret']), 'sign_in' => (bool) ($s['sign_in'] ?? false), 'ready' => $this->ready(), 'from_file' => ! $own && $this->ready()];
    }

    /** @return ?string what is wrong; then nothing is saved */
    public function save(string $clientId, string $secret, bool $signIn, int $by): ?string
    {
        $old = $this->read();
        // A saved secret belongs to its client ID.
        $kept = ($old['client_id'] ?? '') === $clientId ? ($old['secret'] ?? null) : null;
        $sealed = $secret !== '' ? Crypt::encryptString($secret) : $kept;
        if ($clientId !== '' && $sealed === null) {
            return 'Enter the client secret that belongs to this client ID.';
        }
        $new = ['client_id' => $clientId, 'secret' => $clientId === '' ? null : $sealed, 'sign_in' => $signIn];
        if ($signIn && $clientId === '' && ! (config('calendar_sync.google.client_id') && config('calendar_sync.google.client_secret'))) {
            return 'Enter the client ID and secret before you switch "Continue with Google" on.';
        }
        $this->settings->write(self::SETTING, $new, $by);
        // Workers that make Meet links may still hold the old keys.
        rescue(static fn () => Artisan::call('queue:restart'));

        return null;
    }

    /** Does Google know this ID with this secret? A made-up code tells: with the right secret only the code is wrong. */
    public function refused(string $id, string $secret): ?string
    {
        // An empty field means the saved secret.
        $secret = $secret !== '' ? $secret : ($this->shown()['client_id'] === $id ? (string) $this->keys()['secret'] : '');
        if ($secret === '') {
            return null;
        }
        $error = rescue(static fn () => Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'authorization_code', 'code' => 'check', 'redirect_uri' => route('auth.google.callback'), 'client_id' => $id, 'client_secret' => $secret,
        ])->json('error'), null, false);

        // Google not answering is no reason to refuse the keys.
        return $error === 'invalid_client' ? 'Google does not accept this secret for this client ID. Copy the client secret again; it usually starts with GOCSPX-. A new one can need a few minutes.' : null;
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        return rescue(fn (): array => $this->settings->read(self::SETTING), [], false);
    }
}
