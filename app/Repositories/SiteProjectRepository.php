<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProject;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SiteProjectRepository
{
    public function all(Tenant $site): Collection
    {
        return $this->within($site, fn (): Collection => SiteProject::query()->orderByDesc('id')->get());
    }

    public function create(Tenant $site, array $data): SiteProject
    {
        return $this->within($site, function () use ($data): SiteProject {
            $slug = Str::slug($data['title']);
            if ($slug === '' || strlen($slug) > 100 || SiteProject::query()->where('slug', $slug)->exists()) {
                throw ValidationException::withMessages(['title' => 'Choose a unique project title.']);
            }
            return SiteProject::create([
                'slug' => $slug, 'title' => $data['title'], 'summary' => $data['summary'],
                'body' => $data['body'], 'status' => $data['status'], 'image_path' => $data['image_path'] ?? null,
            ]);
        });
    }

    public function find(Tenant $site, int $projectId): SiteProject
    {
        return $this->within($site, fn (): SiteProject => SiteProject::query()->findOrFail($projectId));
    }

    public function update(Tenant $site, int $projectId, array $data): SiteProject
    {
        return $this->within($site, function () use ($projectId, $data): SiteProject {
            $project = SiteProject::query()->findOrFail($projectId);
            $project->update([
                'title' => $data['title'], 'summary' => $data['summary'],
                'body' => $data['body'], 'status' => $data['status'],
                'image_path' => $data['image_path'] ?? $project->image_path,
            ]);
            return $project;
        });
    }

    public function publishedForCurrentTenant(int $limit = 6): Collection
    {
        return SiteProject::query()->where('status', 'published')->orderByDesc('id')->limit($limit)->get();
    }

    public function publishedBySlugForCurrentTenant(string $slug): SiteProject
    {
        return SiteProject::query()->where('status', 'published')->where('slug', $slug)->firstOrFail();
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
