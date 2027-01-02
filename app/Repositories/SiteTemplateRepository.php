<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SiteTemplate;
use App\Models\SiteTemplateVersion;
use App\Models\Tenant;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Central reads and writes for site templates and their released versions. */
class SiteTemplateRepository
{
    public function connection(): ConnectionInterface
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** @return Collection<int, SiteTemplate> every template, gallery order, without presets */
    public function all(): Collection
    {
        return SiteTemplate::query()->orderBy('kind')->orderBy('sort_order')->orderBy('name')->get(SiteTemplate::LIST_COLUMNS);
    }

    /** Search the central database before pagination; no in-memory catalogue scan. */
    public function publishedPage(?string $kind, ?string $category, string $search, int $perPage = 12): LengthAwarePaginator
    {
        $query = SiteTemplate::query()->where('status', 'published')
            ->with('templateCategory:id,name,slug');
        if ($kind !== null) {
            $query->where('kind', $kind);
        }
        if ($category !== null && $category !== '') {
            $query->whereHas('templateCategory', fn ($q) => $q->where('slug', $category));
        }
        // Every word must be found somewhere. The style is left out: most templates share one, so a word such as
        // "business" would match nearly all of them.
        foreach (preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->where(function ($q) use ($word): void {
                foreach (['name', 'description', 'color_tags'] as $column) {
                    $q->orWhereRaw("position(? in lower({$column})) > 0", [$word]);
                }
                $q->orWhereRaw('position(? in lower(coalesce(palette::text, \'\'))) > 0', [$word])
                    ->orWhereHas('templateCategory', fn ($c) => $c->whereRaw('position(? in lower(name)) > 0', [$word]));
            });
        }

        return $query->orderBy('sort_order')->orderBy('name')
            ->paginate($perPage, SiteTemplate::LIST_COLUMNS)->withQueryString();
    }

    public function findByKey(string $key): ?SiteTemplate
    {
        return SiteTemplate::query()->where('key', $key)->first(SiteTemplate::LIST_COLUMNS);
    }

    /** Inside a central transaction: the row locked for a release or a change of version. */
    public function lockByKey(string $key): ?SiteTemplate
    {
        return SiteTemplate::query()->where('key', $key)->lockForUpdate()->first();
    }

    public function keyExists(string $key): bool
    {
        return SiteTemplate::query()->where('key', $key)->exists();
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> those a template has, whatever its status
     */
    public function existingKeys(array $keys): array
    {
        return SiteTemplate::query()->whereIn('key', $keys)->pluck('key')->all();
    }

    public function create(array $attributes): SiteTemplate
    {
        return SiteTemplate::query()->create($attributes);
    }

    /** @return Collection<int, SiteTemplateVersion> newest first, with who released them */
    public function versions(SiteTemplate $template): Collection
    {
        return SiteTemplateVersion::query()->where('template_id', $template->id)
            ->with('releaser:id,name')->orderByDesc('version')->get(['id', 'template_id', 'version', 'note', 'released_by', 'created_at']);
    }

    public function findVersion(SiteTemplate $template, int $version): ?SiteTemplateVersion
    {
        return SiteTemplateVersion::query()->where('template_id', $template->id)->where('version', $version)->first();
    }

    public function storeVersion(SiteTemplate $template, int $version, array $preset, string $note, ?int $actorId): void
    {
        SiteTemplateVersion::query()->create([
            'template_id' => $template->id, 'version' => $version, 'preset' => $preset,
            'note' => $note, 'released_by' => $actorId,
        ]);
    }

    /** @return Collection<string, Tenant> workspace sites by id */
    public function workspaces(array $ids): Collection
    {
        $ids = array_values(array_filter($ids, 'is_string'));

        return $ids === [] ? collect() : Tenant::query()->whereIn('id', $ids)
            ->get(['id', 'store_name', 'slug', 'platform_host', 'site_type', 'status', 'created_at'])->keyBy('id');
    }

    /**
     * How many sites (workspaces left out) started from each template.
     *
     * @return array<string, int> template key => count
     */
    public function siteCounts(): array
    {
        return Tenant::query()
            ->selectRaw("data::jsonb->>'template_key' as template_key, count(*) as total")
            ->whereNotIn('id', SiteTemplate::query()->whereNotNull('workspace_tenant_id')->select('workspace_tenant_id'))
            ->whereRaw("data::jsonb->>'template_key' is not null")
            ->groupByRaw("data::jsonb->>'template_key'")
            ->pluck('total', 'template_key')->map(static fn ($n): int => (int) $n)->all();
    }
}
