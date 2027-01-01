<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteProject;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SiteProjectRepository
{
    public function all(Tenant $site): Collection
    {
        return $this->within($site, fn (): Collection => SiteProject::query()->orderByDesc('id')->get());
    }

    /** Inside the current tenant: every project for the editor's project picker, newest first. */
    public function pickerForCurrentTenant(int $limit = 200): array
    {
        return SiteProject::query()->orderByDesc('id')->limit($limit)->get(['id', 'title', 'status'])
            ->map(static fn (SiteProject $p): array => ['id' => (int) $p->id, 'title' => (string) $p->title, 'status' => (string) $p->status])
            ->all();
    }

    /** A project's web address comes from its title, so two can't have the same. Runs inside the site. */
    public function titleRefusal(string $title): ?string
    {
        $slug = Str::slug($title);

        return $slug === '' || strlen($slug) > 100 || SiteProject::query()->where('slug', $slug)->exists()
            ? 'You already have a project with this title, or the title has no letters or numbers. Choose a different title.' : null;
    }

    public function create(Tenant $site, array $data): SiteProject
    {
        return $this->within($site, function () use ($data): SiteProject {
            $slug = Str::slug($data['title']);
            if (($refusal = $this->titleRefusal($data['title'])) !== null) {
                throw ValidationException::withMessages(['title' => $refusal]);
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

    /** @return string its title */
    public function delete(Tenant $site, int $projectId): string
    {
        return $this->within($site, function () use ($site, $projectId): string {
            $project = SiteProject::query()->findOrFail($projectId);
            $project->delete();
            // Only a picture this form stored for this site, and only when no other project shows it.
            $picture = (string) $project->image_path;
            if (str_starts_with($picture, 'sites/'.$site->id.'/projects/') && ! SiteProject::query()->where('image_path', $picture)->exists()) {
                Storage::disk('public')->delete($picture);
            }

            return (string) $project->title;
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

    public function publishedCountForCurrentTenant(): int
    {
        return SiteProject::query()->where('status', 'published')->count();
    }

    /** Other published projects, newest first (the "more case studies" list). */
    public function publishedExceptForCurrentTenant(int $exceptId, int $limit = 2): Collection
    {
        return SiteProject::query()->where('status', 'published')->whereKeyNot($exceptId)
            ->orderByDesc('id')->limit($limit)->get();
    }

    /** The project after this one in the home page order (newest first), wrapping to the newest. */
    public function nextPublishedForCurrentTenant(SiteProject $project): ?SiteProject
    {
        $published = SiteProject::query()->where('status', 'published');

        return (clone $published)->where('id', '<', $project->id)->orderByDesc('id')->first()
            ?? (clone $published)->whereKeyNot($project->id)->orderByDesc('id')->first();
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
