<?php

declare(strict_types=1);

namespace App\Billing;

final class PlatformWebhookSignatures
{
    public static function razorpay(string $rawBody, string $signature, string $secret): bool
    {
        return $secret !== '' && preg_match('/\A[a-f0-9]{64}\z/i', $signature) === 1
            && hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower($signature));
    }

    public static function stripe(string $rawBody, string $header, string $secret, ?int $now = null): bool
    {
        if ($secret === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && preg_match('/\A[0-9]{10,11}\z/', $value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && preg_match('/\A[a-f0-9]{64}\z/i', $value)) {
                $signatures[] = strtolower($value);
            }
        }

        if ($timestamp === null || abs(($now ?? time()) - $timestamp) > 300 || $signatures === []) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
