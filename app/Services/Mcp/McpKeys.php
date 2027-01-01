<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanLimits;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Keys of the AI connector. A key belongs to one person and never reaches further than that person does on the
 * screens. The full key is shown once; only its SHA-256 is stored. Every key has its own rights, can be limited to
 * some sites, always ends, and stops when the person changes their password. An app connected by sign-in (McpSignIn)
 * is a row here too, with short-lived tokens in place of a key.
 */
final class McpKeys
{
    /** Rights in the order of the form. Orders, stock and money can only be read: there is no right to change them. */
    public const SCOPES = [
        'sites:read' => ['Look at your sites', 'Pages, design and pictures, also what is not published yet.'],
        'sites:write' => ['Make and edit sites', 'New sites and changes to drafts. Visitors see nothing until you publish.'],
        'sites:publish' => ['Publish', 'Put drafts live. Leave this off to publish yourself after a look at the preview.'],
        'templates:read' => ['Look at templates', 'The gallery and your own templates.'],
        'templates:write' => ['Make your own templates', 'Copy a template or a site and change it. Only you can see them.'],
        'orders:read' => ['Read orders', 'Numbers, products, amounts and status, without who ordered.'],
        'orders:customers' => ['Read customer details', 'Also names, phone numbers, email and addresses of the people who ordered.'],
        'inventory:read' => ['Read inventory', 'Stock of your products and what changed it.'],
        'wallet:read' => ['Read wallet', 'Balance and history. Never payout details.'],
        self::PLATFORM => ['Design the platform\'s own pages and gallery templates', 'Super admins only. Drafts only: nothing goes live until you publish or release it yourself.'],
    ];

    /** Reaches the platform's own website and the workspaces of gallery templates, and can never publish there. */
    public const PLATFORM = 'platform:design';

    /** Ticked on a new key: enough to make a site, nothing about customers or money. */
    public const SUGGESTED = ['sites:read', 'sites:write', 'templates:read', 'templates:write'];

    /** Rights that only add to another one. */
    public const NEEDS = [self::PLATFORM => 'sites:write', 'sites:write' => 'sites:read', 'sites:publish' => 'sites:read', 'templates:write' => 'templates:read', 'orders:customers' => 'orders:read'];

    public const DAYS = [7 => '7 days', 30 => '30 days', 90 => '90 days', 365 => '1 year'];

    public const PER_MINUTE = 120;

    public const MAX_KEYS = 10;

    public const LIMIT = 'mcp.connect';

    /** How long the list of used tools is kept. */
    public const ACTIVITY_DAYS = 90;

    public function __construct(private readonly PlanLimits $limits) {}

    public function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /**
     * @param  list<string>  $scopes
     * @param  list<string>|null  $siteIds  null = every site
     * @return string the full key, to show once
     */
    public function create(User $user, string $name, array $scopes, ?array $siteIds, int $days): string
    {
        [$scopes, $siteIds] = $this->check($user, $scopes, $siteIds, $days);

        return $this->db()->transaction(function () use ($user, $name, $scopes, $siteIds, $days): string {
            // The row lock makes the limit hold when two forms are sent at once.
            $this->db()->table('users')->where('id', $user->getKey())->lockForUpdate()->first();
            if ($this->working($user, apps: false) >= self::MAX_KEYS) {
                throw ValidationException::withMessages(['name' => 'You can have up to '.self::MAX_KEYS.' keys. Remove one you no longer use.']);
            }
            $prefix = 'mcp_'.Str::lower(Str::random(10));
            $key = $prefix.'_'.Str::random(43);
            $this->db()->table('mcp_keys')->insert([
                'user_id' => $user->getKey(), 'name' => $name, 'prefix' => $prefix, 'key_hash' => hash('sha256', $key),
                'password_stamp' => self::stamp($user), 'scopes' => json_encode($scopes), 'site_ids' => $siteIds === null ? null : json_encode($siteIds),
                'expires_at' => now()->addDays($days), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $key;
        });
    }

    /** Keys, or connected apps, of this person that have not ended. */
    public function working(User $user, bool $apps): int
    {
        return $this->db()->table('mcp_keys')->where('user_id', $user->getKey())->whereNull('revoked_at')->where('expires_at', '>', now())
            ->when($apps, fn ($q) => $q->whereNotNull('client_id'), fn ($q) => $q->whereNull('client_id'))->count();
    }

    /**
     * The rules of both forms: known rights with what they need, only this person's own sites, and an end.
     *
     * @param  list<string>  $scopes
     * @param  list<string>|null  $siteIds
     * @return array{0: list<string>, 1: list<string>|null}
     */
    public function check(User $user, array $scopes, ?array $siteIds, int $days): array
    {
        if (($why = $this->refusal($user)) !== null) {
            throw ValidationException::withMessages(['plan' => $why]);
        }
        $scopes = array_values(array_intersect(self::offeredTo($user), $scopes));
        if ($scopes === []) {
            throw ValidationException::withMessages(['scopes' => 'Choose at least one thing it may do.']);
        }
        foreach (self::NEEDS as $scope => $needs) {
            if (in_array($scope, $scopes, true) && ! in_array($needs, $scopes, true)) {
                throw ValidationException::withMessages(['scopes' => '"'.self::SCOPES[$scope][0].'" also needs "'.self::SCOPES[$needs][0].'".']);
            }
        }
        if (! isset(self::DAYS[$days])) {
            throw ValidationException::withMessages(['days' => 'Choose how long it works.']);
        }
        if ($siteIds !== null) {
            $siteIds = array_values(array_unique($siteIds));
            $own = array_map('strval', Tenant::query()->whereIn('id', array_filter($siteIds, Str::isUuid(...)))->get()
                ->filter(static fn (Tenant $site): bool => McpSession::reaches($user, $site))->modelKeys());
            if ($siteIds === [] || array_diff($siteIds, $own) !== []) {
                throw ValidationException::withMessages(['sites' => 'Choose one or more of your sites, or all of them.']);
            }
        }

        return [$scopes, $siteIds];
    }

    /** The rights this person can give at all. @return list<string> */
    public static function offeredTo(User $user): array
    {
        return array_values(array_filter(array_keys(self::SCOPES), static fn (string $scope): bool => $scope !== self::PLATFORM || self::designsPlatform($user)));
    }

    /** Asked again at every use: a person can stop being a super admin. */
    public static function designsPlatform(User $user): bool
    {
        return $user->isSuperAdmin() && $user->hasVerifiedEmail();
    }

    /** Why this person's plans do not let them connect an app, or null. Asked again at every use, as a plan can end. */
    public function refusal(User $user): ?string
    {
        return $this->limits->personRefusal($user, self::LIMIT);
    }

    /** The same for <x-needs>. @return list<array> */
    public function missing(User $user): array
    {
        return $this->limits->missingFor($user, self::LIMIT);
    }

    /** The session of a presented key or token, or null when it is unknown, removed, over, or older than the password. */
    public function open(string $presented): ?McpSession
    {
        if (preg_match('/\A(mcp_[a-z0-9]{10})_[A-Za-z0-9]{43}\z/', $presented, $m) === 1) {
            $row = $this->db()->table('mcp_keys')->where('prefix', $m[1])->first();

            return $row && hash_equals((string) $row->key_hash, hash('sha256', $presented)) ? $this->session($row) : null;
        }
        if (preg_match('/\Amca_[A-Za-z0-9]{43}\z/', $presented) === 1) {
            $row = $this->db()->table('mcp_keys')->join('mcp_tokens', 'mcp_tokens.key_id', '=', 'mcp_keys.id')
                ->where('mcp_tokens.token_hash', hash('sha256', $presented))->where('mcp_tokens.kind', 'access')->where('mcp_tokens.expires_at', '>', now())->first('mcp_keys.*');

            return $row ? $this->session($row) : null;
        }

        return null;
    }

    /** Of a row of mcp_keys, while that key or connection still counts. */
    public function session(object $row): ?McpSession
    {
        if ($row->revoked_at !== null || now()->gte($row->expires_at)) {
            return null;
        }
        $user = User::on(config('tenancy.database.central_connection'))->find($row->user_id);
        if (! $user || $user->getAttribute('suspended_at') !== null || ! $user->hasVerifiedEmail() || ! hash_equals($row->password_stamp, self::stamp($user))) {
            return null;
        }

        return new McpSession($user, (int) $row->id, json_decode($row->scopes, true) ?: [], $row->site_ids === null ? null : (json_decode($row->site_ids, true) ?: []));
    }

    public function used(int $keyId, ?string $ip): void
    {
        $this->db()->table('mcp_keys')->where('id', $keyId)
            ->where(fn ($q) => $q->whereNull('last_used_at')->orWhere('last_used_at', '<', now()->subMinute())->orWhere('last_used_ip', '<>', $ip))
            ->update(['last_used_at' => now(), 'last_used_ip' => $ip]);
    }

    /** Only a key of this person. */
    public function revoke(User $user, int $id): bool
    {
        return $this->db()->table('mcp_keys')->where(['id' => $id, 'user_id' => $user->getKey()])->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]) === 1;
    }

    /** Keys that still work or ended by themselves; removed ones are gone from the list. */
    public function list(User $user): Collection
    {
        $stamp = self::stamp($user);

        return $this->db()->table('mcp_keys')->where('user_id', $user->getKey())->whereNull('revoked_at')->orderByDesc('id')
            ->get(['id', 'name', 'prefix', 'client_id', 'password_stamp', 'scopes', 'site_ids', 'expires_at', 'last_used_at', 'last_used_ip', 'created_at'])
            ->map(static function (object $k) use ($stamp): object {
                $k->scopes = json_decode($k->scopes, true) ?: [];
                $k->site_ids = $k->site_ids === null ? null : (json_decode($k->site_ids, true) ?: []);
                $k->stopped = match (true) {
                    now()->gte($k->expires_at) => 'Ended',
                    ! hash_equals($k->password_stamp, $stamp) => 'Stopped: password changed',
                    default => null,
                };
                unset($k->password_stamp);

                return $k;
            });
    }

    public function record(McpSession $session, string $tool, ?string $siteId, bool $ok, ?string $ip): void
    {
        $this->db()->table('mcp_activity')->insert([
            'user_id' => $session->user->getKey(), 'key_id' => $session->keyId, 'tool' => $tool,
            'site_id' => $siteId, 'ok' => $ok, 'ip' => $ip, 'created_at' => now(),
        ]);
    }

    public function activity(User $user, int $limit = 30): Collection
    {
        return $this->db()->table('mcp_activity')->join('mcp_keys', 'mcp_keys.id', '=', 'mcp_activity.key_id')
            ->where('mcp_activity.user_id', $user->getKey())->orderByDesc('mcp_activity.id')->limit($limit)
            ->get(['mcp_activity.tool', 'mcp_activity.site_id', 'mcp_activity.ok', 'mcp_activity.ip', 'mcp_activity.created_at', 'mcp_keys.name as key_name']);
    }

    public function prune(): int
    {
        return $this->db()->table('mcp_activity')->where('created_at', '<', now()->subDays(self::ACTIVITY_DAYS))->delete();
    }

    /** Says nothing about the password, but is another value after every change of it. */
    public static function stamp(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), 'mcp-key|'.$user->getKey());
    }
}
