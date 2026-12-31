<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connecting an AI app by signing in (OAuth 2.1 with PKCE, as the MCP authorization standard asks). The person
 * approves on our own page and picks the rights and sites; the app gets a one-time code and trades it for tokens.
 *
 * What comes out is an ordinary row in mcp_keys, so a connection has the same limits as a key: it acts as one person,
 * has its own rights and sites, always ends, can be removed, and stops with a new password.
 */
final class McpSignIn
{
    public const CODE_SECONDS = 300;

    public const ACCESS_SECONDS = 3600;

    /** What the tokens for /mcp start with. */
    public const ACCESS = 'mca_';

    /** An app that lost the answer may use its refresh token again for this long; after that it counts as stolen. */
    private const GRACE_SECONDS = 60;

    public const MAX_APPS = 20;

    public function __construct(private readonly McpKeys $keys, private readonly McpClients $clients) {}

    /**
     * Checks what an app asks for. Until its return address is known to be its own, nothing may be sent there.
     *
     * @return array{client: McpClient, redirect_uri: string, state: ?string, challenge: string, scopes: list<string>}
     */
    public function request(User $user, array $q, string $issuer, string $resource): array
    {
        $text = static fn (string $key): ?string => is_string($q[$key] ?? null) && $q[$key] !== '' ? $q[$key] : null;
        $client = $this->clients->find($user, $text('client_id') ?? throw new SignInProblem('invalid_request', 'The app did not say which app it is.'));
        $redirect = $text('redirect_uri');
        if ($redirect === null || ! $client->returnsTo($redirect)) {
            throw new SignInProblem('invalid_request', 'The app asked to be sent back to an address that is not its own, so this was stopped.');
        }
        $state = $text('state');
        $fail = static fn (string $error, string $message): SignInProblem => new SignInProblem($error, $message, self::back($redirect, ['error' => $error, 'state' => $state, 'iss' => $issuer]));
        if ($state !== null && strlen($state) > 2000) {
            throw $fail('invalid_request', 'The app sent more than it may.');
        }
        if ($text('response_type') !== 'code') {
            throw $fail('unsupported_response_type', 'This app uses a way to sign in that is not supported here.');
        }
        $challenge = $text('code_challenge');
        if ($text('code_challenge_method') !== 'S256' || $challenge === null || preg_match('/\A[A-Za-z0-9_-]{43}\z/', $challenge) !== 1) {
            throw $fail('invalid_request', 'This app does not protect its sign-in (PKCE), so it cannot be connected.');
        }
        if (isset($q['resource']) && ! self::isHere($q['resource'], $resource)) {
            throw $fail('invalid_target', 'This app wants to connect to another address than this one.');
        }

        return ['client' => $client, 'redirect_uri' => $redirect, 'state' => $state, 'challenge' => $challenge, 'scopes' => self::offered($text('scope'))];
    }

    /**
     * The person said yes. $scopes are the rights they left ticked, never more than the app asked for.
     *
     * @param  array  $request  from request()
     * @param  list<string>  $scopes
     * @param  list<string>|null  $siteIds
     * @return string the code for the app
     */
    public function approve(User $user, array $request, array $scopes, ?array $siteIds, int $days): string
    {
        [$scopes, $siteIds] = $this->keys->check($user, array_values(array_intersect($request['scopes'], $scopes)), $siteIds, $days);
        if ($this->keys->working($user, apps: true) >= self::MAX_APPS) {
            throw ValidationException::withMessages(['scopes' => 'You can have up to '.self::MAX_APPS.' connected apps. Remove one on the "Connect AI" page first.']);
        }
        $code = 'mcc_'.Str::random(43);
        $this->db()->table('mcp_codes')->insert([
            'code_hash' => hash('sha256', $code), 'user_id' => $user->getKey(), 'client_id' => $request['client']->id, 'client_name' => $request['client']->name,
            'redirect_uri' => $request['redirect_uri'], 'challenge' => $request['challenge'], 'password_stamp' => McpKeys::stamp($user),
            'scopes' => json_encode($scopes), 'site_ids' => $siteIds === null ? null : json_encode($siteIds), 'days' => $days,
            'expires_at' => now()->addSeconds(self::CODE_SECONDS), 'created_at' => now(),
        ]);
        $this->clients->connected($request['client']);

        return $code;
    }

    /** What the app gets for its code or refresh token. @return array<string, mixed> the answer of RFC 6749 */
    public function token(array $form, string $resource): array
    {
        $text = static fn (string $key): string => is_string($form[$key] ?? null) ? $form[$key] : '';
        if (isset($form['resource']) && ! self::isHere($form['resource'], $resource)) {
            throw new SignInProblem('invalid_target', 'These tokens are for '.$resource.' only.');
        }
        // Refusals are thrown after the transaction: what a refusal writes (removing the connection) must stay.
        $answer = $this->db()->transaction(fn (): ?array => match ($text('grant_type')) {
            'authorization_code' => $this->fromCode($text('code'), $text('client_id'), $text('redirect_uri'), $text('code_verifier')),
            'refresh_token' => $this->fromRefresh($text('refresh_token'), $text('client_id')),
            default => throw new SignInProblem('unsupported_grant_type', 'Use authorization_code or refresh_token.'),
        });

        return $answer ?? throw new SignInProblem('invalid_grant', 'This code or token is wrong, used or over. Connect again.');
    }

    /** RFC 7009: the app signs itself out. Says nothing about whether the token was known. */
    public function forget(string $token): void
    {
        $keyId = $this->db()->table('mcp_tokens')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->value('key_id');
        if ($keyId !== null) {
            $this->remove((int) $keyId);
        }
    }

    public function prune(): int
    {
        $old = now()->subDay();

        return $this->db()->table('mcp_codes')->where('expires_at', '<', $old)->delete()
            // Long used ones only served to notice a copy.
            + $this->db()->table('mcp_tokens')->where(fn ($q) => $q->where('expires_at', '<', $old)->orWhere('used_at', '<', now()->subDays(30)))->delete()
            + $this->clients->prune();
    }

    /** Address of the app with the answer added to what is already in it. */
    public static function back(string $redirect, array $answer): string
    {
        return $redirect.(str_contains($redirect, '?') ? '&' : '?').http_build_query(array_filter($answer, static fn (?string $value): bool => $value !== null), '', '&', PHP_QUERY_RFC3986);
    }

    private function db(): \Illuminate\Database\Connection
    {
        return $this->keys->db();
    }

    private function fromCode(string $code, string $client, string $redirect, string $verifier): ?array
    {
        $row = $this->db()->table('mcp_codes')->where('code_hash', hash('sha256', $code))->lockForUpdate()->first();
        if (! $row) {
            return null;
        }
        if ($row->key_id !== null) {
            // Used a second time: one of the two was not the app, so what the first use gave out ends too.
            $this->remove((int) $row->key_id);

            return null;
        }
        $user = User::on(config('tenancy.database.central_connection'))->find($row->user_id);
        $right = now()->lt($row->expires_at) && hash_equals($row->client_id, $client) && ($redirect === '' || hash_equals($row->redirect_uri, $redirect))
            && preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/', $verifier) === 1
            && hash_equals($row->challenge, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))
            && $user && $user->hasVerifiedEmail() && hash_equals($row->password_stamp, McpKeys::stamp($user));
        if (! $right) {
            $this->db()->table('mcp_codes')->where('id', $row->id)->delete();

            return null;
        }
        $ends = now()->addDays((int) $row->days);
        $keyId = (int) $this->db()->table('mcp_keys')->insertGetId([
            'user_id' => $row->user_id, 'name' => $row->client_name, 'client_id' => $row->client_id, 'password_stamp' => $row->password_stamp,
            'scopes' => $row->scopes, 'site_ids' => $row->site_ids, 'expires_at' => $ends, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->db()->table('mcp_codes')->where('id', $row->id)->update(['key_id' => $keyId]);

        return $this->issue($keyId, (string) $ends, $row->scopes);
    }

    private function fromRefresh(string $token, string $client): ?array
    {
        $row = $this->db()->table('mcp_tokens')->where('token_hash', hash('sha256', $token))->where('kind', 'refresh')->lockForUpdate()->first();
        $key = $row ? $this->db()->table('mcp_keys')->where('id', $row->key_id)->first() : null;
        if (! $key || ! hash_equals((string) $key->client_id, $client) || ! $this->keys->session($key)) {
            return null;
        }
        if ($row->used_at !== null && now()->subSeconds(self::GRACE_SECONDS)->gt($row->used_at)) {
            $this->remove((int) $key->id);

            return null;
        }
        if ($row->used_at === null) {
            $this->db()->table('mcp_tokens')->where('id', $row->id)->update(['used_at' => now()]);
        }

        return $this->issue((int) $key->id, (string) $key->expires_at, $key->scopes);
    }

    private function issue(int $keyId, string $ends, string $scopes): array
    {
        $access = self::ACCESS.Str::random(43);
        $refresh = 'mcr_'.Str::random(43);
        $seconds = (int) max(1, min(self::ACCESS_SECONDS, now()->diffInSeconds($ends)));
        $row = static fn (string $kind, string $token, mixed $until): array => ['key_id' => $keyId, 'kind' => $kind, 'token_hash' => hash('sha256', $token), 'expires_at' => $until, 'created_at' => now()];
        $this->db()->table('mcp_tokens')->insert([$row('access', $access, now()->addSeconds($seconds)), $row('refresh', $refresh, $ends)]);

        return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => $seconds, 'refresh_token' => $refresh, 'scope' => implode(' ', json_decode($scopes, true) ?: [])];
    }

    private function remove(int $keyId): void
    {
        $this->db()->table('mcp_keys')->where('id', $keyId)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /** Rights to show: what the app asks for with what those need, or all when it does not say. @return list<string> */
    private static function offered(?string $scope): array
    {
        $asked = array_values(array_intersect(array_keys(McpKeys::SCOPES), explode(' ', $scope ?? '')));
        if ($asked === []) {
            return array_keys(McpKeys::SCOPES);
        }
        foreach ($asked as $one) {
            if (isset(McpKeys::NEEDS[$one])) {
                $asked[] = McpKeys::NEEDS[$one];
            }
        }

        return array_values(array_intersect(array_keys(McpKeys::SCOPES), $asked));
    }

    private static function isHere(mixed $resource, string $here): bool
    {
        return is_string($resource) && hash_equals(strtolower($here), strtolower(rtrim($resource, '/')));
    }
}
