<?php

declare(strict_types=1);

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

/** Platform-wide documents (central platform_settings), e.g. the Studio shipping rate card. */
class PlatformSettingsRepository
{
    public function read(string $key): array
    {
        $value = DB::connection(config('tenancy.database.central_connection'))->table('platform_settings')->where('key', $key)->value('value');
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? $decoded : [];
    }

    public function write(string $key, array $value, ?int $actorId): void
    {
        $now = now();
        DB::connection(config('tenancy.database.central_connection'))->table('platform_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_by' => $actorId, 'updated_at' => $now, 'created_at' => $now],
        );
    }
}
