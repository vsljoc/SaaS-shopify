<?php

declare(strict_types=1);

namespace App\Services\Push;

use Firebase\JWT\JWT;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Browser push notifications (Web Push) without a third-party library: payloads are encrypted for the browser
 * as RFC 8291 says (ECDH P-256, HKDF-SHA-256, AES-128-GCM) and signed with VAPID (RFC 8292, ES256).
 * The server only ever posts to the browser makers' own push services.
 */
final class WebPush
{
    private const SETTING = 'web_push_vapid';

    private const RECORD_SIZE = 4096;

    /** SubjectPublicKeyInfo header for an uncompressed P-256 point. */
    private const P256_SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** Push services we will post to. Anything else could point the server at a private address. */
    private const HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];

    private const HOST_SUFFIXES = ['.push.services.mozilla.com', '.notify.windows.com', '.push.apple.com'];

    private ?array $keys = null;

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    // ---- Keys ---------------------------------------------------------------------------------

    /** The server's VAPID key pair, made once and kept encrypted. */
    private function keys(): array
    {
        if ($this->keys) {
            return $this->keys;
        }
        $row = $this->db()->table('platform_settings')->where('key', self::SETTING)->value('value');
        if (! $row) {
            [$pem, $public] = self::newKey();
            $this->db()->table('platform_settings')->insertOrIgnore(['key' => self::SETTING, 'created_at' => now(), 'updated_at' => now(),
                'value' => json_encode(['private' => Crypt::encryptString($pem), 'public' => self::b64($public)])]);
            $row = $this->db()->table('platform_settings')->where('key', self::SETTING)->value('value');
        }
        $data = json_decode((string) $row, true);

        return $this->keys = ['private' => Crypt::decryptString($data['private']), 'public' => $data['public']];
    }

    /** Public key for the browser's subscribe() call. */
    public function publicKey(): string
    {
        return $this->keys()['public'];
    }

    /** @return array{0:string,1:string} PEM private key and raw 65-byte public point */
    private static function newKey(): array
    {
        $key = self::ecKey();
        openssl_pkey_export($key, $pem, null, self::opensslConfig());

        return [$pem, self::point($key)];
    }

    /** A fresh P-256 key. Windows PHP builds need their openssl.cnf named explicitly. */
    private static function ecKey(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'] + self::opensslConfig());
        if (! $key) {
            throw new \RuntimeException('Could not create a push key: OpenSSL is not configured.');
        }

        return $key;
    }

    private static function opensslConfig(): array
    {
        if (getenv('OPENSSL_CONF')) {
            return [];
        }
        $file = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';

        return PHP_OS_FAMILY === 'Windows' && is_file($file) ? ['config' => $file] : [];
    }

    private static function point(\OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    // ---- Subscriptions ------------------------------------------------------------------------

    /** Browsers one user can get alerts on. */
    public const MAX_PER_USER = 10;

    public static function allowedEndpoint(string $endpoint): bool
    {
        $p = parse_url($endpoint);
        if (! $p || ($p['scheme'] ?? '') !== 'https' || isset($p['port']) || isset($p['user']) || empty($p['host'])) {
            return false;
        }
        $host = strtolower($p['host']);
        if (in_array($host, self::HOSTS, true)) {
            return true;
        }
        foreach (self::HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    public function subscribe(int $userId, array $input, ?string $device): void
    {
        $data = validator($input, [
            'endpoint' => ['required', 'string', 'max:1000', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'keys.auth' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
        ])->validate();
        $p256dh = self::unb64($data['keys']['p256dh']);
        if (! self::allowedEndpoint($data['endpoint']) || strlen($p256dh) !== 65 || $p256dh[0] !== "\x04" || strlen(self::unb64($data['keys']['auth'])) !== 16) {
            throw ValidationException::withMessages(['endpoint' => 'This browser\'s push service is not supported.']);
        }
        $hash = hash('sha256', $data['endpoint']);
        $values = ['user_id' => $userId, 'endpoint' => $data['endpoint'], 'p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth'],
            'device' => $device ? mb_substr($device, 0, 120) : null, 'failures' => 0, 'updated_at' => now()];
        // One browser belongs to whoever signed in on it last.
        if ($this->db()->table('web_push_subscriptions')->where('endpoint_hash', $hash)->exists()) {
            $this->db()->table('web_push_subscriptions')->where('endpoint_hash', $hash)->update($values);
        } else {
            $this->db()->table('web_push_subscriptions')->insert($values + ['endpoint_hash' => $hash, 'created_at' => now()]);
        }
        // Each alert goes to every browser of the user, so keep only the most recent few.
        $keep = $this->db()->table('web_push_subscriptions')->where('user_id', $userId)->orderByDesc('updated_at')->orderByDesc('id')->limit(self::MAX_PER_USER)->pluck('id');
        $this->db()->table('web_push_subscriptions')->where('user_id', $userId)->whereNotIn('id', $keep)->delete();
    }

    public function unsubscribe(int $userId, string $endpoint): void
    {
        $this->db()->table('web_push_subscriptions')->where(['user_id' => $userId, 'endpoint_hash' => hash('sha256', $endpoint)])->delete();
    }

    // ---- Sending ------------------------------------------------------------------------------

    /** Sends to every browser of the user. Returns how many accepted it. */
    public function send(int $userId, array $message): int
    {
        $payload = json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $sent = 0;
        foreach ($this->db()->table('web_push_subscriptions')->where('user_id', $userId)->get() as $sub) {
            if (! self::allowedEndpoint($sub->endpoint)) {
                $this->db()->table('web_push_subscriptions')->where('id', $sub->id)->delete();

                continue;
            }
            try {
                $response = Http::withOptions(['allow_redirects' => false])->timeout(10)->withHeaders([
                    'Authorization' => $this->vapid($sub->endpoint), 'TTL' => '86400', 'Urgency' => 'high', 'Content-Encoding' => 'aes128gcm',
                ])->withBody($this->encrypt($payload, $sub->p256dh, $sub->auth), 'application/octet-stream')->post($sub->endpoint);
                $status = $response->status();
            } catch (\Throwable $e) {
                report($e);
                $status = 0;
            }
            if ($status >= 200 && $status < 300) {
                $sent++;
                $this->db()->table('web_push_subscriptions')->where('id', $sub->id)->update(['failures' => 0, 'last_sent_at' => now()]);
            } elseif (in_array($status, [404, 410], true) || (int) $sub->failures >= 9) {
                // The browser unsubscribed, or the subscription keeps failing.
                $this->db()->table('web_push_subscriptions')->where('id', $sub->id)->delete();
            } else {
                $this->db()->table('web_push_subscriptions')->where('id', $sub->id)->increment('failures');
            }
        }

        return $sent;
    }

    private function vapid(string $endpoint): string
    {
        $p = parse_url($endpoint);
        $from = (string) config('mail.from.address');
        $subject = filter_var($from, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$from : (string) config('app.url');
        $jwt = JWT::encode(['aud' => $p['scheme'].'://'.$p['host'], 'exp' => time() + 12 * 3600, 'sub' => $subject], $this->keys()['private'], 'ES256');

        return 'vapid t='.$jwt.', k='.$this->keys()['public'];
    }

    /**
     * RFC 8291 message encryption into one aes128gcm record (RFC 8188).
     * $salt and $senderPem exist for tests against the RFC's example values.
     */
    public function encrypt(string $payload, string $p256dh, string $auth, ?string $salt = null, ?string $senderPem = null): string
    {
        $uaPublic = self::unb64($p256dh);
        $authSecret = self::unb64($auth);
        $sender = $senderPem ? openssl_pkey_get_private($senderPem) : self::ecKey();
        $asPublic = self::point($sender);
        $uaKey = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::P256_SPKI).$uaPublic), 64, "\n")."-----END PUBLIC KEY-----\n");
        if (! $uaKey) {
            throw new \InvalidArgumentException('Invalid browser key.');
        }
        $ecdh = openssl_pkey_derive($uaKey, $sender, 32);
        $salt ??= random_bytes(16);

        $prkKey = hash_hmac('sha256', $ecdh, $authSecret, true);
        $ikm = hash_hmac('sha256', "WebPush: info\0".$uaPublic.$asPublic."\x01", $prkKey, true);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

        // A single, last record: the payload then the 0x02 delimiter.
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
        if (strlen($payload) + 18 > self::RECORD_SIZE - 86) {
            throw new \InvalidArgumentException('Push message too long.');
        }

        return $salt.pack('N', self::RECORD_SIZE).chr(65).$asPublic.$cipher.$tag;
    }

    public static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }
}
