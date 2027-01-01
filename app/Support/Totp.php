<?php

declare(strict_types=1);

namespace App\Support;

/** The six numbers an authenticator app shows (RFC 6238: SHA-1, 30 seconds), as every such app knows them. */
final class Totp
{
    private const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** 160 random bits, written the way people type them into an app. */
    public static function secret(): string
    {
        return implode('', array_map(static fn (): string => self::LETTERS[random_int(0, 31)], range(1, 32)));
    }

    public static function at(string $secret, int $slot): string
    {
        $hash = hash_hmac('sha1', pack('J', $slot), self::bytes($secret), true);
        $from = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $from, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** The slot the code belongs to, one before or after now for clocks that are a little off; null when it is wrong or used. */
    public static function slot(string $secret, string $code, ?int $after = null, ?int $now = null): ?int
    {
        $slot = intdiv($now ?? now()->getTimestamp(), 30);
        foreach ([$slot, $slot - 1, $slot + 1] as $try) {
            if (($after === null || $try > $after) && hash_equals(self::at($secret, $try), $code)) {
                return $try;
            }
        }

        return null;
    }

    public static function link(string $secret, string $issuer, string $account): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?secret='.$secret.'&issuer='.rawurlencode($issuer);
    }

    private static function bytes(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $letter) {
            $bits .= str_pad(decbin((int) strpos(self::LETTERS, $letter)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(static fn (string $byte): string => strlen($byte) === 8 ? chr((int) bindec($byte)) : '', str_split($bits, 8)));
    }
}
