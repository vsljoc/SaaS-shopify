<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Workspace API keys for the booking API. The full key is shown once; only its SHA-256 is stored,
 * with a short public prefix to find it. Each key has its own rights and request limit.
 */
final class ApiKeys
{
    public const SCOPES = [
        'event_types:read' => 'See meeting types and free times',
        'bookings:read' => 'See bookings',
        'bookings:write' => 'Book, move and cancel meetings',
        'analytics:read' => 'See booking numbers',
    ];

    public const PER_MINUTE = 120;

    public const MAX_KEYS = 20;

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** @return string the full key, to show once */
    public function create(object $workspace, User $user, string $name, array $scopes): string
    {
        $scopes = array_values(array_intersect(array_keys(self::SCOPES), $scopes));
        if (! $scopes) {
            throw ValidationException::withMessages(['scopes' => 'Choose at least one right for this key.']);
        }
        if ($this->db()->table('cal_api_keys')->where('workspace_id', $workspace->id)->whereNull('revoked_at')->count() >= self::MAX_KEYS) {
            throw ValidationException::withMessages(['name' => 'A workspace can have up to '.self::MAX_KEYS.' active keys. Revoke one you no longer use.']);
        }
        $prefix = 'cal_'.Str::lower(Str::random(10));
        $key = $prefix.'_'.Str::random(40);
        $this->db()->table('cal_api_keys')->insert([
            'workspace_id' => $workspace->id, 'created_by' => $user->id, 'name' => $name, 'prefix' => $prefix,
            'key_hash' => hash('sha256', $key), 'scopes' => json_encode($scopes), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $key;
    }

    /** The key row for a presented key, or null. Constant-time compare of the hash. */
    public function find(string $presented): ?object
    {
        if (! preg_match('/^(cal_[a-z0-9]{10})_[A-Za-z0-9]{40}$/', $presented, $m)) {
            return null;
        }
        $row = $this->db()->table('cal_api_keys')->where('prefix', $m[1])->whereNull('revoked_at')->first();

        return $row && hash_equals($row->key_hash, hash('sha256', $presented)) ? $row : null;
    }

    public function revoke(object $workspace, int $id): void
    {
        $this->db()->table('cal_api_keys')->where(['id' => $id, 'workspace_id' => $workspace->id])->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }
}
