<?php

declare(strict_types=1);

namespace App\Services\Calendar\Sync;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Google Calendar API v3, the person's primary calendar. */
final class GoogleCalendar implements CalendarProvider
{
    private const API = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    // Read and write events, and the account's address to show which calendar is linked. Nothing else.
    private const SCOPES = 'https://www.googleapis.com/auth/calendar.events openid email';

    public function __construct(private readonly ?string $clientId, private readonly ?string $clientSecret) {}

    public static function fromConfig(): self
    {
        $keys = app(\App\Services\GoogleApp::class)->keys();

        return new self($keys['id'], $keys['secret']);
    }

    public function enabled(): bool
    {
        return $this->clientId !== null && $this->clientSecret !== null;
    }

    public function authUrl(string $state, string $redirectUri): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->clientId, 'redirect_uri' => $redirectUri, 'response_type' => 'code', 'scope' => self::SCOPES,
            // A refresh token every time, so a reconnect always repairs the link.
            'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true', 'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(string $code, string $redirectUri): array
    {
        $token = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri]);
        $email = null;
        try {
            $me = Http::timeout(10)->withToken($token['access'])->get('https://openidconnect.googleapis.com/v1/userinfo');
            $email = $me->successful() ? ($me->json('email') ?: null) : null;
        } catch (Throwable) {
        }

        return $token + ['email' => $email];
    }

    public function refresh(string $refreshToken): array
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
    }

    private function token(array $form): array
    {
        try {
            $r = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', $form + ['client_id' => $this->clientId, 'client_secret' => $this->clientSecret]);
        } catch (Throwable) {
            throw new ProviderFailed('Google could not be reached.');
        }
        if (in_array($r->json('error'), ['invalid_grant', 'unauthorized_client'], true)) {
            throw new AuthRevoked('Google no longer accepts this connection.');
        }
        if (! $r->successful() || ! $r->json('access_token')) {
            throw new ProviderFailed('Google refused the sign-in ('.$r->status().').');
        }

        return ['access' => (string) $r->json('access_token'), 'refresh' => $r->json('refresh_token') ?: null, 'expires_in' => (int) ($r->json('expires_in') ?? 3600),
            // People can untick the calendar at Google and still say yes to the rest.
            'partial' => is_string($r->json('scope')) && ! str_contains($r->json('scope'), 'auth/calendar.events')];
    }

    public function changes(string $access, ?string $token, int $from, int $to, string $zone): array
    {
        $query = ['singleEvents' => 'true', 'showDeleted' => 'true', 'maxResults' => 2500];
        // The change token cannot be combined with a time range; the range set at the full load still applies.
        $query += $token !== null ? ['syncToken' => $token] : ['timeMin' => gmdate('Y-m-d\TH:i:s\Z', $from), 'timeMax' => gmdate('Y-m-d\TH:i:s\Z', $to)];
        $events = [];
        $page = null;
        for ($i = 0; $i < 40; $i++) {
            $r = $this->call('get', self::API, $access, $query + ($page ? ['pageToken' => $page] : []));
            if ($r->status() === 410) {
                throw new SyncTokenExpired('Google asked for a full reload.');
            }
            $this->fail($r);
            foreach ((array) $r->json('items', []) as $item) {
                $events[] = $this->event($item, $zone);
            }
            $page = $r->json('nextPageToken');
            if (! $page) {
                return ['events' => $events, 'token' => $r->json('nextSyncToken') ?: null];
            }
        }
        throw new ProviderFailed('Google returned too many pages.');
    }

    private function event(array $item, string $zone): array
    {
        $id = (string) ($item['id'] ?? '');
        $declined = collect($item['attendees'] ?? [])->contains(fn ($a) => ($a['self'] ?? false) && ($a['responseStatus'] ?? '') === 'declined');
        if (($item['status'] ?? '') === 'cancelled' || ($item['transparency'] ?? 'opaque') === 'transparent' || $declined) {
            return ['id' => $id, 'removed' => true, 'start' => null, 'end' => null];
        }
        [$start, $end] = [self::when($item['start'] ?? [], $zone), self::when($item['end'] ?? [], $zone)];

        return ['id' => $id, 'removed' => $start === null || $end === null || $end <= $start, 'start' => $start, 'end' => $end];
    }

    /** dateTime for timed events; date (end exclusive) for all-day ones, read in the host's zone. */
    private static function when(array $at, string $zone): ?int
    {
        try {
            if (! empty($at['dateTime'])) {
                return CarbonImmutable::parse($at['dateTime'])->getTimestamp();
            }
            if (! empty($at['date'])) {
                return CarbonImmutable::parse($at['date'], $zone)->startOfDay()->getTimestamp();
            }
        } catch (Throwable) {
        }

        return null;
    }

    public function upsertEvent(string $access, ?string $externalId, string $stableKey, array $event): string
    {
        $body = [
            'summary' => $event['title'], 'description' => $event['description'], 'location' => $event['location'],
            'start' => ['dateTime' => gmdate('Y-m-d\TH:i:s\Z', $event['start'])], 'end' => ['dateTime' => gmdate('Y-m-d\TH:i:s\Z', $event['end'])],
            // "confirmed" also brings back an event someone deleted by hand.
            'status' => 'confirmed', 'transparency' => 'opaque', 'reminders' => ['useDefault' => true],
            'extendedProperties' => ['private' => ['bookingKey' => $stableKey]],
        ];
        // Our own id, the same on every try: a second create after a lost answer gets 409 instead of a copy.
        $id = $externalId ?? 'bk'.substr(hash('sha256', $stableKey), 0, 40);
        if ($externalId === null) {
            $r = $this->call('post', self::API.'?sendUpdates=none', $access, $body + ['id' => $id]);
            if ($r->successful()) {
                return (string) $r->json('id', $id);
            }
            if ($r->status() !== 409) {
                $this->fail($r);
            }
        }
        $r = $this->call('patch', self::API.'/'.rawurlencode($id).'?sendUpdates=none', $access, $body);
        if (in_array($r->status(), [404, 410], true) && $externalId !== null) {
            // Gone from their calendar for good: make it again.
            return $this->upsertEvent($access, null, $stableKey, $event);
        }
        $this->fail($r);

        return (string) $r->json('id', $id);
    }

    /**
     * The Meet link of an event we made, added when it has none. The same request again gives the same link, so a retry
     * never makes a second one. Null while Google is still making it.
     */
    public function meetLink(string $access, string $externalId, string $stableKey): ?string
    {
        $r = $this->call('patch', self::API.'/'.rawurlencode($externalId).'?conferenceDataVersion=1&sendUpdates=none', $access, [
            'conferenceData' => ['createRequest' => ['requestId' => substr(hash('sha256', 'meet:'.$stableKey), 0, 40), 'conferenceSolutionKey' => ['type' => 'hangoutsMeet']]],
        ]);
        $this->fail($r);
        $link = $r->json('hangoutLink');

        return is_string($link) && str_starts_with($link, 'https://meet.google.com/') ? $link : null;
    }

    public function deleteEvent(string $access, string $externalId): void
    {
        $r = $this->call('delete', self::API.'/'.rawurlencode($externalId).'?sendUpdates=none', $access);
        if (! in_array($r->status(), [404, 410], true)) {
            $this->fail($r);
        }
    }

    public function revoke(string $token): void
    {
        try {
            Http::asForm()->timeout(5)->post('https://oauth2.googleapis.com/revoke', ['token' => $token]);
        } catch (Throwable) {
        }
    }

    private function call(string $method, string $url, string $access, array $data = []): Response
    {
        try {
            $req = Http::timeout(20)->withToken($access)->acceptJson();

            return $method === 'get' ? $req->get($url, $data) : $req->{$method}($url, $data);
        } catch (Throwable) {
            throw new ProviderFailed('Google could not be reached.');
        }
    }

    private function fail(Response $r): void
    {
        if ($r->status() === 401) {
            throw new AuthRevoked('Google no longer accepts this connection.');
        }
        if ($r->failed()) {
            throw new ProviderFailed('Google answered '.$r->status().'.');
        }
    }
}
