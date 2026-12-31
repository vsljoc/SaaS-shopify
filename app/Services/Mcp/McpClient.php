<?php

declare(strict_types=1);

namespace App\Services\Mcp;

/** An AI app that asks to be connected by sign-in. Its name is what it calls itself, so never proof of who it is. */
final class McpClient
{
    private const LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];

    /** Private schemes of desktop apps that have no web address to return to. */
    private const APP_SCHEMES = ['cursor', 'vscode', 'vscode-insiders'];

    /**
     * @param  list<string>  $redirects  addresses it may be sent back to
     * @param  string|null  $site  host that publishes its details, when they come from its own website
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $redirects,
        public readonly ?string $site = null,
    ) {}

    /** https, this computer, or a known desktop app. */
    public static function allowed(mixed $uri): bool
    {
        if (! is_string($uri) || strlen($uri) > 500 || preg_match('/\A[\x21\x23-\x3b\x3d\x3f-\x5b\x5d\x5f\x61-\x7a\x7e]+\z/', $uri) !== 1) {
            return false;
        }
        $p = parse_url($uri);
        if (! is_array($p) || isset($p['fragment']) || isset($p['user']) || isset($p['pass']) || ($p['host'] ?? '') === '') {
            return false;
        }

        return match ($p['scheme'] ?? '') {
            'https' => true,
            'http' => in_array($p['host'], self::LOOPBACK, true),
            default => in_array($p['scheme'] ?? '', self::APP_SCHEMES, true),
        };
    }

    /** Exactly one of its own addresses; on this computer any port, as such apps take a free one each time (RFC 8252). */
    public function returnsTo(string $uri): bool
    {
        if (! self::allowed($uri)) {
            return false;
        }
        $plain = static fn (string $address): string => self::isLocal($address) ? (string) preg_replace('~\A(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d{1,5}(?=/|\?|\z)~', '$1', $address) : $address;

        return in_array($plain($uri), array_map($plain, $this->redirects), true);
    }

    public static function isLocal(string $uri): bool
    {
        return parse_url($uri, PHP_URL_SCHEME) === 'http';
    }

    /** Where the person is sent, in words for the approval screen. */
    public static function place(string $uri): string
    {
        return match (true) {
            self::isLocal($uri) => 'an app on this computer',
            str_starts_with($uri, 'https://') => (string) parse_url($uri, PHP_URL_HOST),
            default => 'the '.parse_url($uri, PHP_URL_SCHEME).' app on this computer',
        };
    }
}
