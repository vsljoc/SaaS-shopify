<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\PlatformWebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;

class PlatformWebhookRepository
{
    public function record(string $provider, string $eventId, string $type, string $rawBody): string
    {
        $digest = hash('sha256', $rawBody);
        try {
            PlatformWebhookEvent::create([
                'provider' => $provider,
                'provider_event_id' => $eventId,
                'event_type' => $type,
                'payload_sha256' => $digest,
                'encrypted_payload' => Crypt::encryptString($rawBody),
                'status' => 'received',
                'received_at' => now(),
            ]);

            return 'received';
        } catch (UniqueConstraintViolationException) {
            $existing = PlatformWebhookEvent::query()->where('provider', $provider)
                ->where('provider_event_id', $eventId)->first();

            return $existing && hash_equals($existing->payload_sha256, $digest)
                ? 'duplicate' : 'conflict';
        }
    }
}
