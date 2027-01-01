<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\Channel;
use App\Services\Inventory\Connectors\ConnectorFailed;
use App\Services\Inventory\Connectors\Ebay;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * eBay tells every app when one of its users closes their account, and wants what we know about them deleted. An app
 * gets no keys that work before this address answers. We keep nothing about buyers, so only sellers matter here.
 */
final class EbayNotices
{
    public const TOPIC = 'MARKETPLACE_ACCOUNT_DELETION';

    /** So many unknown keys a minute may be asked for at eBay: anybody can send a made-up one. */
    private const LOOKUPS = 30;

    public function __construct(private readonly Ebay $ebay, private readonly Channels $channels) {}

    /** The platform owner enters it at eBay next to the address; both sides then know the same secret. */
    public function token(): string
    {
        return hash_hmac('sha256', 'ebay account deletion', (string) config('app.key'));
    }

    /** eBay checks the address with a code, before it uses it and from time to time. */
    public function answer(string $code, string $address): string
    {
        return hash('sha256', $code.$this->token().$address);
    }

    /**
     * Did eBay sign this?
     *
     * @throws ConnectorFailed when eBay cannot be asked for its key right now
     */
    public function genuine(string $body, string $header): bool
    {
        $sign = json_decode((string) base64_decode($header, true), true);
        $id = is_array($sign) ? ($sign['kid'] ?? null) : null;
        $signature = is_array($sign) && is_string($sign['signature'] ?? null) ? base64_decode($sign['signature'], true) : false;
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{8,80}$/', $id) || ! $signature) {
            return false;
        }
        $known = Cache::get('ebay.notice-key.'.$id);
        if ($known === null) {
            if (! RateLimiter::attempt('ebay-notice-keys', self::LOOKUPS, static fn (): bool => true)) {
                throw ConnectorFailed::later('Too many unknown keys at once.');
            }
            $known = $this->ebay->noticeKey($id);
            Cache::put('ebay.notice-key.'.$id, $known, now()->addMinutes($known === [] ? 5 : 60));
        }
        // eBay gives the key without line breaks, which OpenSSL does not read.
        $text = trim((string) preg_replace('/-----(BEGIN|END) PUBLIC KEY-----|\s/', '', (string) ($known['key'] ?? '')));
        $key = $text === '' ? false : openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split($text, 64, "\n").'-----END PUBLIC KEY-----');
        if ($key === false) {
            return false;
        }
        $way = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($known['digest'] ?? 'SHA1'))) === 'SHA256' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;

        // eBay signs the message as its own program writes it, so a proxy that changed only spaces does not matter.
        return openssl_verify($body, $signature, $key, $way) === 1
            || openssl_verify((string) json_encode(json_decode($body), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $signature, $key, $way) === 1;
    }

    /** Forgets a seller who closed their eBay account. Their stock and past sales are their own and stay. @return int how many connections it was about */
    public function forget(string $userId, string $userName): int
    {
        if ($userId === '' && $userName === '') {
            return 0;
        }
        $about = Channel::query()->where('kind', 'ebay')->where(fn ($q) => $q
            ->when($userId !== '', fn ($q) => $q->orWhere('settings->account', $userId))
            // Of a connection that ended only the name is left.
            ->when($userName !== '', fn ($q) => $q->orWhere(fn ($q) => $q->whereNotNull('removed_at')->where('name', $userName))))->get();
        foreach ($about as $channel) {
            $channel->removed_at === null ? $this->channels->disconnect($channel) : null;
            $channel->update(['name' => 'eBay']);
        }

        return $about->count();
    }
}
