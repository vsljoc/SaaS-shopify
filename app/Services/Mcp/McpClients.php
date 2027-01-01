<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Apps that can be connected by sign-in. An app either publishes its details on its own website and uses that address
 * as its id (Client ID Metadata Document, what Claude does), or registers itself here first (RFC 7591).
 * There are no app passwords: every app proves itself with PKCE.
 */
final class McpClients
{
    private const MAX_REDIRECTS = 10;

    private const MAX_BYTES = 65536;

    /** Websites of apps one person can make us look at in an hour. */
    private const FETCHES = 30;

    /** Registered apps that nobody connected are forgotten after this many days. */
    private const UNUSED_DAYS = 7;

    public function __construct(private readonly PublicFetch $fetch) {}

    private function db(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** Only for a signed-in person, as it can fetch an address from the request. */
    public function find(User $user, string $id): McpClient
    {
        if (Str::isUuid($id)) {
            $row = $this->db()->table('mcp_clients')->where('id', $id)->first();

            return $row ? new McpClient($row->id, $row->name, json_decode($row->redirect_uris, true) ?: [])
                : throw new SignInProblem('invalid_client', 'This app is not known here. Remove the connection in the app and add it again.');
        }

        return $this->published($user, $id);
    }

    /** @return array<string, mixed> the answer of RFC 7591 */
    public function register(array $input): array
    {
        $redirects = $input['redirect_uris'] ?? null;
        if (! is_array($redirects) || ! array_is_list($redirects) || $redirects === [] || count($redirects) > self::MAX_REDIRECTS
            || array_filter($redirects, McpClient::allowed(...)) !== $redirects) {
            throw new SignInProblem('invalid_redirect_uri', 'Send 1 to '.self::MAX_REDIRECTS.' addresses in "redirect_uris": https, or http on localhost.');
        }
        $id = (string) Str::uuid();
        $name = $this->name($input['client_name'] ?? null) ?? 'An app without a name';
        $this->db()->table('mcp_clients')->insert(['id' => $id, 'name' => $name, 'redirect_uris' => json_encode(array_values(array_unique($redirects))), 'created_at' => now()]);

        return ['client_id' => $id, 'client_id_issued_at' => now()->getTimestamp(), 'client_name' => $name, 'redirect_uris' => array_values(array_unique($redirects)),
            'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'token_endpoint_auth_method' => 'none'];
    }

    /** Somebody connected it, so it is kept. Apps that publish their details have no row here, and PostgreSQL refuses their address as an id. */
    public function connected(McpClient $client): void
    {
        if (! Str::isUuid($client->id)) {
            return;
        }
        $this->db()->table('mcp_clients')->where('id', $client->id)->whereNull('connected_at')->update(['connected_at' => now()]);
    }

    public function prune(): int
    {
        return $this->db()->table('mcp_clients')->whereNull('connected_at')->where('created_at', '<', now()->subDays(self::UNUSED_DAYS))->delete();
    }

    private function published(User $user, string $id): McpClient
    {
        $p = parse_url($id);
        if (strlen($id) > 300 || ! is_array($p) || ($p['scheme'] ?? '') !== 'https' || strlen($p['path'] ?? '') < 2 || isset($p['fragment']) || preg_match('~/\.{1,2}(/|\z)~', $p['path']) === 1) {
            throw new SignInProblem('invalid_client', 'This app is not known here. Remove the connection in the app and add it again.');
        }
        $cache = 'mcp-client:'.hash('sha256', $id);
        $details = Cache::get($cache);
        if (! is_array($details)) {
            $limiter = 'mcp-client-fetch:'.$user->getKey();
            if (RateLimiter::tooManyAttempts($limiter, self::FETCHES)) {
                throw new SignInProblem('temporarily_unavailable', 'Too many apps in a short time. Try again in an hour.');
            }
            RateLimiter::hit($limiter, 3600);
            [$details, $seconds] = $this->read($id);
            Cache::put($cache, $details, $seconds);
        }

        return new McpClient($id, $details['name'], $details['redirects'], (string) $p['host']);
    }

    /** @return array{0: array{name: string, redirects: list<string>}, 1: int} its details and how long they may be kept */
    private function read(string $url): array
    {
        $wrong = new SignInProblem('invalid_client', 'The details of this app could not be read from its website, so it cannot be connected now.');
        try {
            $response = $this->fetch->get($url, 'application/json', self::MAX_BYTES, 6);
        } catch (ValidationException|ConnectionException) {
            throw $wrong;
        }
        $data = $response->status() === 200 && strlen($response->body()) <= self::MAX_BYTES ? json_decode($response->body(), true) : null;
        $redirects = is_array($data) && is_array($data['redirect_uris'] ?? null) ? array_values(array_filter($data['redirect_uris'], McpClient::allowed(...))) : [];
        $name = is_array($data) ? $this->name($data['client_name'] ?? null) : null;
        // We know apps by their return address and the code challenge, never by a password or signature. An app may prefer
        // one and still work without, as ChatGPT does.
        $ways = is_array($data['token_endpoint_auth_methods_supported'] ?? null) ? $data['token_endpoint_auth_methods_supported'] : [];
        $public = in_array('none', [$data['token_endpoint_auth_method'] ?? 'none', ...array_values($ways)], true);
        // The document has to name itself, or any website could speak for another.
        if (($data['client_id'] ?? null) !== $url || $redirects === [] || $name === null || ! $public) {
            throw $wrong;
        }
        $age = preg_match('/max-age=(\d{1,8})/i', (string) $response->header('Cache-Control'), $m) ? (int) $m[1] : 3600;

        return [['name' => $name, 'redirects' => array_slice($redirects, 0, self::MAX_REDIRECTS)], max(300, min(86400, $age))];
    }

    /** One plain line: no line breaks, control or direction characters that could disguise it. */
    private function name(mixed $name): ?string
    {
        $name = is_string($name) && mb_check_encoding($name, 'UTF-8') ? trim((string) preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', $name)) : '';

        return $name === '' ? null : mb_substr($name, 0, 60);
    }
}
