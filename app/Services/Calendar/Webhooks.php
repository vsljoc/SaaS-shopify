<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Jobs\DeliverCalendarWebhook;
use App\Mail\CalendarWebhookDisabledMail;
use App\Models\Calendar\Booking;
use App\Models\User;
use App\Services\Ai\AiPlans;
use App\Services\ToolSwitches;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Outgoing booking webhooks. An event row is written in the same transaction as the booking change and a
 * worker sends it, signed with the endpoint's secret. Only public internet addresses are ever contacted.
 */
final class Webhooks
{
    public const FEATURE = 'calendar.api';

    public const EVENTS = [
        'booking.created' => 'A meeting was booked',
        'booking.confirmed' => 'A meeting waiting for approval was approved',
        'booking.rescheduled' => 'A meeting was moved',
        'booking.reassigned' => 'A meeting was given to another host',
        'booking.cancelled' => 'A meeting or a seat was cancelled or declined',
        'booking.completed' => 'A meeting took place',
        'booking.no_show' => 'The guest did not come',
        'booking.paid' => 'A guest paid for a meeting',
    ];

    /** Booking history actions and the webhook event each one sends. */
    private const ACTIONS = [
        'booked' => 'booking.created', 'approved' => 'booking.confirmed', 'declined' => 'booking.cancelled',
        'cancelled' => 'booking.cancelled', 'lapsed' => 'booking.cancelled', 'reassigned' => 'booking.reassigned', 'rescheduled' => 'booking.rescheduled',
        'completed' => 'booking.completed', 'no_show' => 'booking.no_show', 'paid' => 'booking.paid',
    ];

    /** Minutes to wait before each new try: 1 min, 5 min, 30 min, 2 h, 12 h. Then the endpoint is switched off. */
    public const RETRIES = [1, 5, 30, 120, 720];

    public const MAX_ENDPOINTS = 10;

    /** Tests replace this to avoid real DNS. Returns every address the host resolves to. */
    public static $resolver = null;

    public function __construct(private readonly AiPlans $plans) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public function enabled(string $workspace): bool
    {
        return app(ToolSwitches::class)->on('calendar.api') && $this->plans->limit($workspace, self::FEATURE) > 0;
    }

    // ---- Recording ----------------------------------------------------------------------------

    /** Call inside the transaction that changed the booking. */
    public function record(Booking $booking, string $action, array $details = []): void
    {
        $event = self::ACTIONS[$action] ?? null;
        if (! $event) {
            return;
        }
        $endpoints = $this->db()->table('cal_webhook_endpoints')->where(['workspace_id' => $booking->workspace_id, 'active' => true])->get()
            ->filter(fn ($e) => in_array($event, json_decode($e->events, true) ?: [], true));
        if ($endpoints->isEmpty() || ! $this->enabled($booking->workspace_id)) {
            return;
        }
        $payload = ['type' => $event, 'created_at' => now()->toIso8601ZuluString(), 'data' => ['booking' => self::booking($booking->fresh(['eventType', 'host', 'attendees']))] + array_filter([
            'previous_start' => $details['from'] ?? null,
            'seat_only' => ($details['seat_only'] ?? false) ?: null,
            'reason' => $details['reason'] ?? null,
        ], fn ($v) => $v !== null)];
        foreach ($endpoints as $endpoint) {
            $id = $this->db()->table('cal_outgoing_events')->insertGetId([
                'uid' => $uid = (string) Str::uuid(), 'workspace_id' => $booking->workspace_id, 'endpoint_id' => $endpoint->id, 'event' => $event,
                'payload' => json_encode(['id' => $uid] + $payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'next_attempt_at' => now(), 'created_at' => now(),
            ]);
            DeliverCalendarWebhook::dispatch($id)->afterCommit();
        }
    }

    /** What integrations get about a booking. Never the visitors' manage or join keys. */
    public static function booking(Booking $b): array
    {
        return [
            'id' => $b->uid,
            'status' => $b->status,
            'title' => $b->title,
            'event_type' => $b->eventType ? ['id' => $b->eventType->id, 'slug' => $b->eventType->slug, 'title' => $b->eventType->title] : null,
            'host' => $b->host ? ['id' => $b->host->id, 'name' => $b->host->name, 'email' => $b->host->email] : null,
            'starts_at' => $b->starts_at->toIso8601ZuluString(),
            'ends_at' => $b->ends_at->toIso8601ZuluString(),
            'location' => $b->location,
            'booking_page_id' => $b->booking_page_id,
            'cancelled_by' => $b->cancelled_by,
            'cancel_reason' => $b->cancel_reason,
            'attendees' => $b->attendees->map(fn ($a) => [
                'name' => $a->name, 'email' => $a->email, 'phone' => $a->phone, 'timezone' => $a->timezone,
                'status' => $a->status, 'seat' => $a->seat, 'answers' => $a->answers ?: (object) [],
            ])->values()->all(),
            'payments' => $b->payments->map(fn ($p) => [
                'amount' => $p->amount_minor, 'currency' => $p->currency, 'status' => $p->status, 'provider' => $p->provider,
                'paid_at' => $p->paid_at?->toIso8601ZuluString(), 'refunded_at' => $p->refunded_at?->toIso8601ZuluString(),
            ])->values()->all(),
            'created_at' => $b->created_at?->toIso8601ZuluString(),
            'updated_at' => $b->updated_at?->toIso8601ZuluString(),
        ];
    }

    // ---- Endpoints ----------------------------------------------------------------------------

    /** @return array{id:int, secret:string} The secret is shown once. */
    public function addEndpoint(object $workspace, User $user, string $url, array $events): array
    {
        $url = $this->checkUrl($url);
        $events = array_values(array_intersect(array_keys(self::EVENTS), $events));
        if (! $events) {
            throw ValidationException::withMessages(['events' => 'Choose at least one event.']);
        }
        if ($this->db()->table('cal_webhook_endpoints')->where('workspace_id', $workspace->id)->count() >= self::MAX_ENDPOINTS) {
            throw ValidationException::withMessages(['url' => 'A workspace can have up to '.self::MAX_ENDPOINTS.' webhook addresses.']);
        }
        $secret = 'whsec_'.Str::random(40);
        $id = $this->db()->table('cal_webhook_endpoints')->insertGetId([
            'workspace_id' => $workspace->id, 'url' => $url, 'secret' => Crypt::encryptString($secret), 'events' => json_encode($events),
            'active' => true, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'secret' => $secret];
    }

    public function newSecret(object $endpoint): string
    {
        $secret = 'whsec_'.Str::random(40);
        $this->db()->table('cal_webhook_endpoints')->where('id', $endpoint->id)->update(['secret' => Crypt::encryptString($secret), 'updated_at' => now()]);

        return $secret;
    }

    public function setActive(object $endpoint, bool $on): void
    {
        $this->db()->table('cal_webhook_endpoints')->where('id', $endpoint->id)->update($on
            ? ['active' => true, 'disabled_at' => null, 'disabled_reason' => null, 'updated_at' => now()]
            : ['active' => false, 'disabled_at' => now(), 'disabled_reason' => 'Switched off by a team member.', 'updated_at' => now()]);
    }

    /** A test delivery the owner can watch arrive. */
    public function ping(object $endpoint): void
    {
        $uid = (string) Str::uuid();
        $id = $this->db()->table('cal_outgoing_events')->insertGetId([
            'uid' => $uid, 'workspace_id' => $endpoint->workspace_id, 'endpoint_id' => $endpoint->id, 'event' => 'ping',
            'payload' => json_encode(['id' => $uid, 'type' => 'ping', 'created_at' => now()->toIso8601ZuluString(), 'data' => ['message' => 'Test event from your booking calendar.']], JSON_UNESCAPED_SLASHES),
            'next_attempt_at' => now(), 'created_at' => now(),
        ]);
        DeliverCalendarWebhook::dispatch($id);
    }

    // ---- Delivery -----------------------------------------------------------------------------

    public static function sign(string $secret, int $time, string $body): string
    {
        return 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, $secret);
    }

    public function deliver(int $id): void
    {
        $event = $this->db()->table('cal_outgoing_events')->where('id', $id)->first();
        if (! $event || $event->delivered_at || $event->gave_up_at) {
            return;
        }
        $endpoint = $this->db()->table('cal_webhook_endpoints')->where('id', $event->endpoint_id)->first();
        if (! $endpoint || (! $endpoint->active && $event->event !== 'ping')) {
            $this->db()->table('cal_outgoing_events')->where('id', $id)->update(['gave_up_at' => now(), 'next_attempt_at' => null, 'last_error' => 'The webhook address is switched off.']);

            return;
        }
        // Claim this try so two workers never send it twice at once.
        $claimed = $this->db()->table('cal_outgoing_events')->where('id', $id)->where('attempts', $event->attempts)->whereNull('delivered_at')
            ->update(['attempts' => $event->attempts + 1, 'next_attempt_at' => now()->addMinutes(15)]);
        if (! $claimed) {
            return;
        }
        $attempt = $event->attempts + 1;
        $status = null;
        $error = null;
        try {
            [$host, $ip, $port] = $this->target($endpoint->url);
            $time = now()->getTimestamp();
            $response = Http::timeout(10)->connectTimeout(5)->withoutRedirecting()
                ->withOptions(['curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.$ip]]])
                ->withHeaders([
                    'User-Agent' => 'StudioCalendar-Webhooks/1', 'X-Signature' => self::sign(Crypt::decryptString($endpoint->secret), $time, $event->payload),
                    'X-Webhook-Event' => $event->event, 'X-Webhook-Id' => $event->uid,
                ])->withBody($event->payload, 'application/json')->post($endpoint->url);
            $status = $response->status();
            if (! $response->successful()) {
                $error = $response->redirect() ? 'Redirects are not followed. Use the final address.' : 'The address answered '.$status.'.';
            }
        } catch (ValidationException $e) {
            $error = $e->validator->errors()->first();
        } catch (\Throwable $e) {
            $error = 'Could not connect: '.Str::limit($e->getMessage(), 200);
        }

        if ($error === null) {
            $this->db()->table('cal_outgoing_events')->where('id', $id)->update(['delivered_at' => now(), 'next_attempt_at' => null, 'last_status' => $status, 'last_error' => null]);
            $this->db()->table('cal_webhook_endpoints')->where('id', $endpoint->id)->update(['last_success_at' => now()]);

            return;
        }
        $wait = self::RETRIES[$attempt - 1] ?? null;
        if ($wait !== null && $event->event !== 'ping') {
            $this->db()->table('cal_outgoing_events')->where('id', $id)->update(['next_attempt_at' => now()->addMinutes($wait), 'last_status' => $status, 'last_error' => $error]);

            return;
        }
        $this->db()->table('cal_outgoing_events')->where('id', $id)->update(['gave_up_at' => now(), 'next_attempt_at' => null, 'last_status' => $status, 'last_error' => $error]);
        if ($event->event !== 'ping') {
            $this->switchOff($endpoint, $error);
        }
    }

    private function switchOff(object $endpoint, string $error): void
    {
        $off = $this->db()->table('cal_webhook_endpoints')->where('id', $endpoint->id)->where('active', true)
            ->update(['active' => false, 'disabled_at' => now(), 'disabled_reason' => Str::limit('Stopped after repeated failures: '.$error, 290), 'updated_at' => now()]);
        if (! $off) {
            return;
        }
        $workspace = $this->db()->table('workspaces')->where('id', $endpoint->workspace_id)->first();
        $owner = $workspace ? User::on(config('tenancy.database.central_connection'))->find($workspace->owner_id) : null;
        if ($owner) {
            Mail::to($owner->email)->queue(new CalendarWebhookDisabledMail($endpoint->url, $error, route('calendar.developers', ['workspace' => $workspace->id])));
        }
    }

    // ---- Address safety -----------------------------------------------------------------------

    /** HTTPS, no credentials in the address, and a host name (not a bare IP). */
    public function checkUrl(string $url): string
    {
        $url = trim($url);
        $p = parse_url($url);
        $local = app()->environment('local', 'testing') && config('calendar_webhooks.allow_private');
        $ok = $p && isset($p['host']) && (($p['scheme'] ?? '') === 'https' || ($local && ($p['scheme'] ?? '') === 'http'));
        if (! $ok || isset($p['user']) || isset($p['pass']) || isset($p['fragment']) || strlen($url) > 500
            || (! $local && (filter_var(trim($p['host'] ?? '', '[]'), FILTER_VALIDATE_IP) || ! str_contains($p['host'] ?? '', '.')))) {
            throw ValidationException::withMessages(['url' => 'Use a full https:// address on a public host name, such as https://example.com/hooks/bookings.']);
        }

        return $url;
    }

    /**
     * Resolves the host now and refuses private, local and reserved addresses. The request is pinned to that address.
     *
     * @return array{0: string, 1: string, 2: int} host, address and port
     */
    public function target(string $url): array
    {
        $this->checkUrl($url);
        $p = parse_url($url);
        $host = strtolower($p['host']);
        $port = (int) ($p['port'] ?? (($p['scheme'] ?? '') === 'http' ? 80 : 443));
        $ips = self::$resolver ? (self::$resolver)($host) : $this->resolve($host);
        if (! $ips) {
            throw ValidationException::withMessages(['url' => 'The host name could not be found.']);
        }
        foreach ($ips as $ip) {
            if (! (app()->environment('local', 'testing') && config('calendar_webhooks.allow_private')) && self::isPrivate($ip)) {
                throw ValidationException::withMessages(['url' => 'This address points to a private or internal network, which is not allowed.']);
            }
        }

        return [$host, str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0], $port];
    }

    private function resolve(string $host): array
    {
        $ips = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) {
            $ips[] = $r['ip'] ?? $r['ipv6'] ?? null;
        }

        return array_values(array_filter($ips));
    }

    public static function isPrivate(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return true;
        }
        $mapped = preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m) ? $m[1] : null;
        if ($mapped) {
            return self::isPrivate($mapped);
        }
        // Ranges PHP's filter does not cover: carrier-grade NAT, benchmarking, IPv6 unique-local and link-local.
        foreach (['100.64.0.0/10', '198.18.0.0/15', '192.0.0.0/24', 'fc00::/7', 'fe80::/10', '64:ff9b::/96'] as $cidr) {
            if (\Symfony\Component\HttpFoundation\IpUtils::checkIp($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }
}
