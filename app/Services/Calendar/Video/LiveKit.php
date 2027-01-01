<?php

declare(strict_types=1);

namespace App\Services\Calendar\Video;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The LiveKit video server: passes for browsers, room actions, and webhook checks.
 * The secret never leaves this class; browsers only ever get a pass for one room.
 */
class LiveKit
{
    public function __construct(
        private readonly ?string $url,
        private readonly ?string $apiUrl,
        private readonly ?string $key,
        private readonly ?string $secret,
        private readonly string $prefix = 'cal',
    ) {}

    public static function fromConfig(): self
    {
        $url = config('livekit.url');
        $api = config('livekit.api_url') ?: ($url ? preg_replace('#^ws(s?)://#', 'http$1://', (string) $url) : null);

        return new self($url ?: null, $api ?: null, config('livekit.key') ?: null, config('livekit.secret') ?: null, (string) config('livekit.room_prefix', 'cal'));
    }

    /** Video can be offered only when the server and its key are configured. */
    public function enabled(): bool
    {
        return $this->url !== null && $this->apiUrl !== null && $this->key !== null && $this->secret !== null;
    }

    /** What the browser connects to. Public, unlike the secret. */
    public function url(): ?string
    {
        return $this->url;
    }

    /** A room name nobody can guess, and that cannot clash with another app on a shared server. */
    public function newRoomName(): string
    {
        return $this->prefix.'-'.bin2hex(random_bytes(12));
    }

    /** The pass a browser uses to enter one room. Only a host's pass may manage the room. */
    public function joinToken(string $room, string $identity, string $name, bool $isHost, int $ttl): string
    {
        $grant = ['room' => $room, 'roomJoin' => true, 'canPublish' => true, 'canSubscribe' => true, 'canPublishData' => true];
        if ($isHost) {
            $grant['roomAdmin'] = true;
        }

        return $this->sign($identity, $grant, max(60, $ttl), $name);
    }

    /** Close the room and disconnect everyone. True when it is closed (or was already). */
    public function endRoom(string $room): bool
    {
        [$status] = $this->call('DeleteRoom', ['room' => $room], ['roomCreate' => true]);

        return $status === 200 || $status === 404;
    }

    /** People in the room now; null means LiveKit did not answer, not "empty". */
    public function participantCount(string $room): ?int
    {
        [$status, $data] = $this->call('ListParticipants', ['room' => $room], ['roomAdmin' => true, 'room' => $room]);
        if ($status === 404) {
            return 0;
        }

        return $status === 200 ? count($data['participants'] ?? []) : null;
    }

    /**
     * How many people are in each of these rooms now; null means LiveKit did not answer. Rooms nobody is in may be missing.
     *
     * @param  list<string>  $rooms
     * @return array<string, int>|null
     */
    public function peopleIn(array $rooms): ?array
    {
        [$status, $data] = $this->call('ListRooms', ['names' => $rooms], ['roomList' => true]);
        if ($status !== 200) {
            return null;
        }
        $people = [];
        foreach ($data['rooms'] ?? [] as $room) {
            $people[(string) ($room['name'] ?? '')] = (int) ($room['num_participants'] ?? $room['numParticipants'] ?? 0);
        }

        return $people;
    }

    public function removeParticipant(string $room, string $identity): bool
    {
        [$status] = $this->call('RemoveParticipant', ['room' => $room, 'identity' => $identity], ['roomAdmin' => true, 'room' => $room]);

        return $status === 200 || $status === 404;
    }

    public function muteParticipant(string $room, string $identity, string $trackSid): bool
    {
        [$status] = $this->call('MutePublishedTrack', ['room' => $room, 'identity' => $identity, 'track_sid' => $trackSid, 'muted' => true], ['roomAdmin' => true, 'room' => $room]);

        return $status === 200;
    }

    /**
     * Check a webhook and return its event, or null to refuse it. $rawBody must be the exact bytes received.
     * Every participant holds a pass signed with the same secret, so the signature alone proves nothing:
     * a real webhook also carries the hash of this exact body, and is issued by our key.
     */
    public function verifyWebhook(string $rawBody, string $authorization): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $token = trim((string) preg_replace('/^Bearer\s+/i', '', $authorization));
        if ($token === '') {
            return null;
        }
        try {
            $claims = (array) JWT::decode($token, new Key((string) $this->secret, 'HS256'));
        } catch (Throwable) {
            return null;
        }
        $expected = base64_encode(hash('sha256', $rawBody, true));
        if (($claims['iss'] ?? '') !== $this->key || ! hash_equals($expected, (string) ($claims['sha256'] ?? ''))) {
            return null;
        }
        $event = json_decode($rawBody, true);

        return is_array($event) ? $event : null;
    }

    private function sign(string $identity, array $grant, int $ttl, string $name = ''): string
    {
        // The app clock, so the pass expiry matches the join window computed from it.
        $now = \Illuminate\Support\Carbon::now()->getTimestamp();

        return JWT::encode([
            'iss' => $this->key, 'sub' => $identity, 'name' => $name,
            'nbf' => $now - 10, 'exp' => $now + $ttl, 'video' => $grant,
        ], (string) $this->secret, 'HS256');
    }

    /** @return array{0:int,1:array} HTTP status (0 when unreachable) and decoded body */
    protected function call(string $method, array $body, array $grant): array
    {
        if (! $this->enabled()) {
            return [0, []];
        }
        try {
            $response = Http::timeout(10)->withToken($this->sign('calendar-server', $grant, 60))
                ->acceptJson()->post(rtrim((string) $this->apiUrl, '/').'/twirp/livekit.RoomService/'.$method, (object) $body);
        } catch (Throwable) {
            return [0, []];
        }

        return [$response->status(), (array) ($response->json() ?? [])];
    }
}
