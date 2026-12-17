<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant\SiteCustomCode;
use App\Models\Tenant\SitePage;
use App\Models\Tenant;
use App\Support\TenantScope;

class SiteCustomCodeRepository
{
    public static function key(?int $pageId): string
    {
        return $pageId === null ? 'site' : 'page:'.$pageId;
    }

    public function draft(Tenant $site, ?int $pageId): array
    {
        return TenantScope::run($site, function () use ($pageId): array {
            $row = SiteCustomCode::query()->where('scope_key', self::key($pageId))->first();
            return ['html' => $row?->draft_html ?? '', 'css' => $row?->draft_css ?? '', 'js' => $row?->draft_js ?? ''];
        });
    }

    public function save(Tenant $site, ?int $pageId, array $code): void
    {
        TenantScope::run($site, function () use ($pageId, $code): void {
            if ($pageId !== null) {
                SitePage::query()->findOrFail($pageId);
            }
            SiteCustomCode::query()->updateOrCreate(
                ['scope_key' => self::key($pageId)],
                ['page_id' => $pageId, 'draft_html' => $code['html'], 'draft_css' => $code['css'], 'draft_js' => $code['js']],
            );
        });
    }

    /** Called inside the page/theme publication transaction. */
    public function publishCurrentTenant(): bool
    {
        $changed = false;
        foreach (SiteCustomCode::query()->lockForUpdate()->get() as $row) {
            foreach (['html', 'css', 'js'] as $kind) {
                if ($row->{'draft_'.$kind} !== $row->{'published_'.$kind}) {
                    $row->{'published_'.$kind} = $row->{'draft_'.$kind};
                    $changed = true;
                }
            }
            if ($row->isDirty()) {
                $row->save();
            }
        }
        return $changed;
    }

    public function published(Tenant $site, ?int $pageId): array
    {
        return TenantScope::run($site, function () use ($pageId): array {
            $keys = $pageId === null ? ['site'] : ['site', self::key($pageId)];
            $rows = SiteCustomCode::query()->whereIn('scope_key', $keys)->get()->keyBy('scope_key');
            $out = ['html' => '', 'css' => '', 'js' => ''];
            foreach ($keys as $key) {
                foreach (array_keys($out) as $kind) {
                    $part = (string) ($rows[$key]?->{'published_'.$kind} ?? '');
                    if ($part !== '') {
                        $out[$kind] .= ($out[$kind] === '' ? '' : "\n").$part;
                    }
                }
            }
            return $out;
        });
    }
}
