<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class ProductionMailConfiguration
{
    public static function assertReady(): void
    {
        if (config('mail.default') !== 'smtp') {
            throw new RuntimeException('Production email requires the SMTP mailer.');
        }

        $smtp = config('mail.mailers.smtp');
        $host = strtolower(trim((string) ($smtp['host'] ?? '')));
        if (self::placeholderHost($host)
            || ! is_numeric($smtp['port'] ?? null) || (int) $smtp['port'] < 1
            || ! self::provided($smtp['username'] ?? null)
            || ! self::provided($smtp['password'] ?? null)
            || ! empty($smtp['url'])
            || ! in_array($smtp['scheme'] ?? null, ['smtp', 'smtps'], true)
            || ($smtp['require_tls'] ?? false) !== true) {
            throw new RuntimeException('Production SMTP host, port, credentials, scheme or required TLS is not configured.');
        }

        $from = (string) config('mail.from.address');
        $senderHost = substr(strrchr(strtolower($from), '@') ?: '', 1);
        if (! filter_var($from, FILTER_VALIDATE_EMAIL) || self::placeholderHost($senderHost)) {
            throw new RuntimeException('Production mail sender address is not configured.');
        }

        $url = (string) config('app.url');
        $urlHost = parse_url($url, PHP_URL_HOST);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https'
            || ! is_string($urlHost) || self::placeholderHost(strtolower($urlHost))) {
            throw new RuntimeException('Production APP_URL must be a public HTTPS address for signed email links.');
        }
    }

    private static function provided(mixed $value): bool
    {
        $text = strtolower(trim((string) $value));

        return ! in_array($text, ['', 'null', 'changeme', 'your-password', 'your-username'], true);
    }

    private static function placeholderHost(string $host): bool
    {
        return in_array($host, ['', 'localhost', '127.0.0.1', 'example.com'], true)
            || str_ends_with($host, '.example')
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.invalid')
            || str_ends_with($host, '.example.com');
    }
}
