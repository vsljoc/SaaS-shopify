<?php

declare(strict_types=1);

namespace App\Site\Leads;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The hidden "_t" value of a site form: the time the page was rendered, encrypted. A message sent
 * sooner than MIN_SECONDS after that, or with a token that does not decrypt, is treated as a bot.
 */
final class FormToken
{
    public const FIELD = '_t';
    public const MIN_SECONDS = 3;

    public static function issue(): string
    {
        return Crypt::encryptString('lead:'.now()->getTimestamp());
    }

    /** Seconds since the form was rendered, or null for a missing or forged token. */
    public static function age(mixed $token): ?int
    {
        if (! is_string($token) || $token === '' || strlen($token) > 1000) {
            return null;
        }
        try {
            $value = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        return preg_match('/^lead:(\d{9,11})$/', $value, $m) ? max(0, now()->getTimestamp() - (int) $m[1]) : null;
    }
}
