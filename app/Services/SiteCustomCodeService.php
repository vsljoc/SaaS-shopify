<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Repositories\SiteCustomCodeRepository;
use App\Support\SiteAccess;
use App\Support\TenantScope;

class SiteCustomCodeService
{
    public function __construct(private readonly SiteCustomCodeRepository $codes) {}

    public function editor(User $actor, Tenant $site, ?int $pageId): array
    {
        SiteAccess::authorizeManage($actor, $site);
        return [
            'pages' => TenantScope::run($site, fn () => SitePage::query()->orderBy('sort_order')->get(['id', 'title', 'slug'])),
            'code' => $this->codes->draft($site, $pageId),
        ];
    }

    public function save(User $actor, Tenant $site, ?int $pageId, array $code): void
    {
        SiteAccess::authorizeManage($actor, $site);
        $this->codes->save($site, $pageId, $code);
    }
}
