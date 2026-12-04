<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use App\Support\TenantScope;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * The theme document in the tenant `site_settings` row with key `theme`:
 * {draft: Theme, draft_saved_at: iso, published: Theme|null, published_at: iso|null}.
 */
class SiteThemeRepository
{
    public const KEY = 'theme';

    public function read(Tenant $site): array
    {
        return TenantScope::run($site, fn (): array => $this->readCurrentTenant());
    }

    public function readCurrentTenant(): array
    {
        return self::decode(DB::connection('tenant')->table('site_settings')->where('key', self::KEY)->value('value'));
    }

    /**
     * @param  array<string, int>  $mediaIds  pictures the theme uses (field path => media id); each must exist
     */
    public function saveDraft(Tenant $site, array $theme, array $mediaIds = []): string
    {
        return TenantScope::run($site, function () use ($theme, $mediaIds): string {
            $db = DB::connection('tenant');

            return $db->transaction(function () use ($db, $theme, $mediaIds): string {
                $current = $this->lockedCurrent($db);
                app(SiteMediaRepository::class)->assertExistForCurrentTenant($mediaIds);
                $current['draft'] = $theme;
                $current['draft_saved_at'] = now()->toIso8601String();
                $this->write($db, $current);

                return $current['draft_saved_at'];
            });
        });
    }

    /** Whether visitors can see the site (the theme has been published). */
    public function isLive(Tenant $site): bool
    {
        return TenantScope::run($site, fn (): bool => $this->publishStateForCurrentTenant()['published']);
    }

    /**
     * Live and draft state of the site for the dashboard and the admin shell. Current tenant only.
     *
     * @return array{published: bool, published_at: ?string, has_draft: bool, template: ?string}
     */
    public function publishStateForCurrentTenant(): array
    {
        $theme = $this->readCurrentTenant();
        $live = is_array($theme['published'] ?? null);

        return [
            'published' => $live,
            'published_at' => $live ? ($theme['published_at'] ?? null) : null,
            'has_draft' => is_array($theme['draft'] ?? null),
            'template' => $theme['published']['template_key'] ?? $theme['draft']['template_key'] ?? null,
        ];
    }

    /** The document locked for update, inside the caller's tenant transaction. */
    public function lockedCurrent(ConnectionInterface $db): array
    {
        return self::decode($db->table('site_settings')->where('key', self::KEY)->lockForUpdate()->value('value'));
    }

    public function write(ConnectionInterface $db, array $document): void
    {
        $document += ['draft' => null, 'draft_saved_at' => null, 'published' => null, 'published_at' => null];
        $db->table('site_settings')->updateOrInsert(['key' => self::KEY], ['value' => json_encode($document, JSON_THROW_ON_ERROR)]);
    }

    public static function decode(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? $decoded : [];
    }
}
