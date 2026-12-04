<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Repositories\SitePageRepository;
use App\Repositories\SitePresentationRepository;
use App\Site\PresentationConverter;
use App\Site\PresetInstaller;
use App\Support\TenantScope;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Moves a site from the old single-page `presentation` to page-builder pages (console use).
 * Idempotent: a site that already has pages is skipped unless forced, imported pictures are
 * reused, and the old presentation row is never changed (it stays for rollback).
 */
class SiteConversionService
{
    public function __construct(
        private readonly SitePresentationRepository $presentations,
        private readonly SitePageRepository $pages,
        private readonly PresentationConverter $converter,
        private readonly PresetInstaller $installer,
        private readonly SiteMediaService $media,
    ) {}

    /**
     * A file that cannot be imported (e.g. an SVG placed by the demo seeder) but is one of the
     * bundled sample pictures in public/images/demo becomes that sample ("demo:name").
     */
    public static function demoArt(string $path): ?string
    {
        $name = pathinfo($path, PATHINFO_FILENAME);

        return preg_match('/^[a-z0-9-]{1,60}$/', $name) && is_file(public_path('images/demo/'.$name.'.svg')) ? 'demo:'.$name : null;
    }

    /**
     * @return array{status: 'converted'|'skipped'|'missing-tables', published: bool, pages: int}
     */
    public function convert(Tenant $site, bool $force = false): array
    {
        if (tenancy()->initialized) {
            throw new LogicException('Convert sites outside any tenant context.');
        }
        [$hasTables, $hasPages, $presentation] = TenantScope::run($site, fn (): array => $this->pages->tablesExistForCurrentTenant()
            ? [true, $this->pages->hasPagesForCurrentTenant(), $this->presentations->readCurrentTenant()]
            : [false, false, []]);
        if (! $hasTables) {
            return ['status' => 'missing-tables', 'published' => false, 'pages' => 0];
        }
        if ($hasPages && ! $force) {
            return ['status' => 'skipped', 'published' => false, 'pages' => 0];
        }

        // Pictures are copied on the central disk before the tenant context starts.
        $converted = $this->converter->convert($site, $presentation, fn (string $path): int|string|null => $this->media->importFromPublicDisk($site, $path) ?? self::demoArt($path));

        TenantScope::run($site, function () use ($converted, $force): void {
            $db = DB::connection('tenant');
            $db->transaction(function () use ($db, $converted, $force): void {
                $db->select("select pg_advisory_xact_lock(hashtext(current_schema() || '.site_pages.create'))");
                if ($db->table('site_pages')->exists()) {
                    if (! $force) {
                        throw new LogicException('Pages appeared while converting; run again.');
                    }
                    $db->table('site_revisions')->delete();
                    $db->table('site_pages')->delete();
                }
                $db->table('site_settings')->where('key', 'theme')->delete();
                $this->installer->install($db, $converted);
            });
        });

        return [
            'status' => 'converted',
            'published' => $converted['published_theme'] !== null,
            'pages' => count($converted['pages']),
        ];
    }
}
