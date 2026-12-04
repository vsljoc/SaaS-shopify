<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class SitePresentationRepository
{
    public function read(Tenant $site): array
    {
        return $this->within($site, fn (): array => $this->readCurrentTenant());
    }

    public function readCurrentTenant(): array
    {
        $value = DB::connection('tenant')->table('site_settings')
            ->where('key', 'presentation')->value('value');
        return is_string($value) ? (json_decode($value, true) ?: []) : (is_array($value) ? $value : []);
    }

    public function saveDraft(Tenant $site, array $draft): void
    {
        $this->within($site, function () use ($draft): void {
            $db = DB::connection('tenant');
            $db->transaction(function () use ($db, $draft): void {
                $current = $this->current($db);
                $current['draft'] = $draft;
                $current['draft_saved_at'] = now()->toIso8601String();
                $db->table('site_settings')->updateOrInsert(
                    ['key' => 'presentation'], ['value' => json_encode($current, JSON_THROW_ON_ERROR)]
                );
            });
        });
    }

    public function publish(Tenant $site): array
    {
        return $this->within($site, function (): array {
            $db = DB::connection('tenant');
            return $db->transaction(function () use ($db): array {
                $current = $this->current($db);
                $snapshot = $current['draft'] ?? [];
                $current['published'] = $snapshot;
                $current['published_at'] = now()->toIso8601String();
                $db->table('site_settings')->updateOrInsert(
                    ['key' => 'presentation'], ['value' => json_encode($current, JSON_THROW_ON_ERROR)]
                );
                return $snapshot;
            });
        });
    }

    private function current($db): array
    {
        $value = $db->table('site_settings')->where('key', 'presentation')->lockForUpdate()->value('value');
        return is_string($value) ? (json_decode($value, true) ?: []) : (is_array($value) ? $value : []);
    }

    private function within(Tenant $site, callable $callback): mixed
    {
        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
