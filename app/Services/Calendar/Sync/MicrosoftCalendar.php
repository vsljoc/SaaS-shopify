<?php

declare(strict_types=1);

namespace App\Services\Calendar\Sync;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Microsoft Graph: the person's default Outlook calendar (work, school or personal account). */
final class MicrosoftCalendar implements CalendarProvider
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private const SCOPES = 'offline_access Calendars.ReadWrite User.Read';

    public function __construct(private readonly ?string $clientId, private readonly ?string $clientSecret, private readonly string $tenant = 'common') {}

    public static function fromConfig(): self
    {
        return new self(config('calendar_sync.microsoft.client_id') ?: null, config('calendar_sync.microsoft.client_secret') ?: null,
            (string) (config('calendar_sync.microsoft.tenant') ?: 'common'));
    }

    public function enabled(): bool
    {
        return $this->clientId !== null && $this->clientSecret !== null;
    }

    private function login(string $path): string
    {
        return 'https://login.microsoftonline.com/'.rawurlencode($this->tenant).'/oauth2/v2.0/'.$path;
    }

    public function authUrl(string $state, string $redirectUri): string
    {
        return $this->login('authorize').'?'.http_build_query([
            'client_id' => $this->clientId, 'response_type' => 'code', 'redirect_uri' => $redirectUri, 'response_mode' => 'query',
            'scope' => self::SCOPES, 'state' => $state, 'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(string $code, string $redirectUri): array
    {
        $token = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri]);
        $email = null;
        try {
            $me = Http::timeout(10)->withToken($token['access'])->get(self::GRAPH.'/me', ['$select' => 'mail,userPrincipalName']);
            $email = $me->successful() ? ($me->json('mail') ?: $me->json('userPrincipalName') ?: null) : null;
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
            $r = Http::asForm()->timeout(15)->post($this->login('token'), $form + ['client_id' => $this->clientId, 'client_secret' => $this->clientSecret, 'scope' => self::SCOPES]);
        } catch (Throwable) {
            throw new ProviderFailed('Microsoft could not be reached.');
        }
        if (in_array($r->json('error'), ['invalid_grant', 'interaction_required', 'unauthorized_client'], true)) {
            throw new AuthRevoked('Microsoft no longer accepts this connection.');
        }
        if (! $r->successful() || ! $r->json('access_token')) {
            throw new ProviderFailed('Microsoft refused the sign-in ('.$r->status().').');
        }

        // Microsoft hands out a new refresh token each time; the old one may stop working.
        return ['access' => (string) $r->json('access_token'), 'refresh' => $r->json('refresh_token') ?: null, 'expires_in' => (int) ($r->json('expires_in') ?? 3600)];
    }

    public function changes(string $access, ?string $token, int $from, int $to, string $zone): array
    {
        if ($token !== null && ! str_starts_with($token, self::GRAPH.'/')) {
            // Only ever send our token to Microsoft itself.
            throw new SyncTokenExpired('Unexpected change link.');
        }
        $url = $token ?? self::GRAPH.'/me/calendarView/delta?'.http_build_query([
            'startDateTime' => gmdate('Y-m-d\TH:i:s\Z', $from), 'endDateTime' => gmdate('Y-m-d\TH:i:s\Z', $to),
        ], '', '&', PHP_QUERY_RFC3986);
        $events = [];
        for ($i = 0; $i < 60; $i++) {
            if (! str_starts_with($url, self::GRAPH.'/')) {
                throw new ProviderFailed('Microsoft returned an unexpected link.');
            }
            $r = $this->call('get', $url, $access, [], ['Prefer' => 'outlook.timezone="UTC", odata.maxpagesize=200']);
            if ($r->status() === 410 || in_array($r->json('error.code'), ['SyncStateNotFound', 'syncStateNotFound', 'resyncRequired'], true)) {
                throw new SyncTokenExpired('Microsoft asked for a full reload.');
            }
            $this->fail($r);
            foreach ((array) $r->json('value', []) as $item) {
                $events[] = $this->event($item, $zone);
            }
            if ($next = $r->json('@odata.nextLink')) {
                $url = (string) $next;

                continue;
            }

            return ['events' => $events, 'token' => $r->json('@odata.deltaLink') ?: null];
        }
        throw new ProviderFailed('Microsoft returned too many pages.');
    }

    private function event(array $item, string $zone): array
    {
        $id = (string) ($item['id'] ?? '');
        $free = in_array($item['showAs'] ?? 'busy', ['free', 'workingElsewhere'], true);
        $declined = ($item['responseStatus']['response'] ?? '') === 'declined';
        if (array_key_exists('@removed', $item) || ($item['isCancelled'] ?? false) || $free || $declined) {
            return ['id' => $id, 'removed' => true, 'start' => null, 'end' => null];
        }
        $allDay = (bool) ($item['isAllDay'] ?? false);
        [$start, $end] = [self::when($item['start'] ?? [], $allDay, $zone), self::when($item['end'] ?? [], $allDay, $zone)];

        return ['id' => $id, 'removed' => $start === null || $end === null || $end <= $start, 'start' => $start, 'end' => $end];
    }

    /** Times come in UTC (asked for in the Prefer header); an all-day event is a date in the host's zone. */
    private static function when(array $at, bool $allDay, string $zone): ?int
    {
        if (empty($at['dateTime'])) {
            return null;
        }
        try {
            return $allDay
                ? CarbonImmutable::parse(substr((string) $at['dateTime'], 0, 10), $zone)->startOfDay()->getTimestamp()
                : CarbonImmutable::parse((string) $at['dateTime'], (string) ($at['timeZone'] ?? 'UTC'))->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }

    public function upsertEvent(string $access, ?string $externalId, string $stableKey, array $event): string
    {
        $body = [
            'subject' => $event['title'], 'body' => ['contentType' => 'text', 'content' => $event['description']],
            'start' => ['dateTime' => gmdate('Y-m-d\TH:i:s', $event['start']), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => gmdate('Y-m-d\TH:i:s', $event['end']), 'timeZone' => 'UTC'],
            'location' => ['displayName' => $event['location']], 'showAs' => 'busy', 'isReminderOn' => true,
        ];
        if ($externalId !== null) {
            $r = $this->call('patch', self::GRAPH.'/me/events/'.rawurlencode($externalId), $access, $body);
            if ($r->status() !== 404) {
                $this->fail($r);

                return (string) $r->json('id', $externalId);
            }
        }
        // transactionId is the same on every try: Outlook keeps one event however many times we ask.
        $r = $this->call('post', self::GRAPH.'/me/events', $access, $body + ['transactionId' => substr(hash('sha256', $stableKey), 0, 40)]);
        $this->fail($r);

        return (string) $r->json('id');
    }

    public function deleteEvent(string $access, string $externalId): void
    {
        $r = $this->call('delete', self::GRAPH.'/me/events/'.rawurlencode($externalId), $access);
        if ($r->status() !== 404) {
            $this->fail($r);
        }
    }

    public function revoke(string $token): void
    {
        // Microsoft has no simple revoke call; deleting our tokens ends the link from our side.
    }

    private function call(string $method, string $url, string $access, array $data = [], array $headers = []): Response
    {
        try {
            $req = Http::timeout(20)->withToken($access)->acceptJson()->withHeaders($headers);

            return $method === 'get' ? $req->get($url, $data) : $req->{$method}($url, $data);
        } catch (Throwable) {
            throw new ProviderFailed('Microsoft could not be reached.');
        }
    }

    private function fail(Response $r): void
    {
        if ($r->status() === 401) {
            throw new AuthRevoked('Microsoft no longer accepts this connection.');
        }
        if ($r->failed()) {
            throw new ProviderFailed('Microsoft answered '.$r->status().'.');
        }
    }
}
