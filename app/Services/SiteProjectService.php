<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteProject;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SiteProjectRepository;
use Illuminate\Database\Eloquent\Collection;

class SiteProjectService
{
    public function __construct(private readonly SiteProjectRepository $projects) {}

    public function all(User $actor, Tenant $site): Collection
    {
        $this->authorize($actor, $site);
        return $this->projects->all($site);
    }

    public function create(User $actor, Tenant $site, array $data): SiteProject
    {
        $this->authorize($actor, $site);
        return $this->projects->create($site, $data);
    }

    public function find(User $actor, Tenant $site, int $projectId): SiteProject
    {
        $this->authorize($actor, $site);
        return $this->projects->find($site, $projectId);
    }

    public function update(User $actor, Tenant $site, int $projectId, array $data): SiteProject
    {
        $this->authorize($actor, $site);
        return $this->projects->update($site, $projectId, $data);
    }

    /** @return string its title */
    public function delete(User $actor, Tenant $site, int $projectId): string
    {
        $this->authorize($actor, $site);
        return $this->projects->delete($site, $projectId);
    }

    /** For pages that show no project data yet (the empty create form). */
    public function ensureCanManage(User $actor, Tenant $site): void
    {
        $this->authorize($actor, $site);
    }

    private function authorize(User $actor, Tenant $site): void
    {
        abort_unless($site->site_type === 'dynamic_website' && $actor->can('manage', $site), 404);
    }
}
