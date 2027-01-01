<?php

declare(strict_types=1);

namespace App\Payments;

/** Paytm's signature: a salted SHA-256 of the values, encrypted with the merchant key (AES-128-CBC). */
final class PaytmChecksum
{
    private const IV = '@@@@&&&&####$$$$';

    /** @param array<string, mixed>|string $params */
    public static function sign(array|string $params, string $key, ?string $salt = null): string
    {
        $salt ??= substr(bin2hex(random_bytes(2)), 0, 4);

        return (string) openssl_encrypt(hash('sha256', self::text($params).'|'.$salt).$salt, 'AES-128-CBC', html_entity_decode($key), 0, self::IV);
    }

    /** @param array<string, mixed>|string $params */
    public static function verify(array|string $params, string $key, string $checksum): bool
    {
        $plain = openssl_decrypt($checksum, 'AES-128-CBC', html_entity_decode($key), 0, self::IV);
        if (! is_string($plain) || strlen($plain) !== 68) {
            return false;
        }

        return hash_equals(hash('sha256', self::text($params).'|'.substr($plain, -4)), substr($plain, 0, 64));
    }

    private static function text(array|string $params): string
    {
        if (is_string($params)) {
            return $params;
        }
        unset($params['CHECKSUMHASH']);
        ksort($params);

        return implode('|', array_map(static fn (mixed $v): string => $v === null || strtolower((string) $v) === 'null' ? '' : (string) $v, $params));
    }
}
