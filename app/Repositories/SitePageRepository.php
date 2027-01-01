<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Models\Tenant\SiteRevision;
use App\Site\PageSlugs;
use App\Support\CanonicalJson;
use App\Support\TenantScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Page-builder pages, their revisions and publishing, in the site's tenant schema. Writes run in
 * one tenant transaction with the rows they change locked (the SitePresentationRepository
 * pattern), so two editors saving at once never interleave a read and a write.
 */
class SitePageRepository
{
    public const MAX_PAGES = 100;

    public function __construct(
        private readonly SiteThemeRepository $themes,
        private readonly SiteMediaRepository $media,
        private readonly SiteCustomCodeRepository $customCode,
    ) {}

    /** Pages and the theme document in one tenant visit (the editor's state). */
    public function snapshot(Tenant $site): array
    {
        return TenantScope::run($site, fn (): array => [
            'pages' => $this->ordered()->get(),
            'theme' => $this->themes->readCurrentTenant(),
        ]);
    }

    /** @return list<int> */
    public function ids(Tenant $site): array
    {
        return TenantScope::run($site, fn (): array => $this->idsForCurrentTenant());
    }

    /** @return list<int> */
    public function idsForCurrentTenant(): array
    {
        return array_map('intval', SitePage::query()->pluck('id')->all());
    }

    public function find(Tenant $site, int $pageId): SitePage
    {
        return TenantScope::run($site, fn (): SitePage => SitePage::query()->findOrFail($pageId));
    }

    /** The home page (null only for a site that has no pages yet). */
    public function home(Tenant $site): ?SitePage
    {
        return TenantScope::run($site, fn (): ?SitePage => SitePage::query()->where('kind', SitePage::KIND_HOME)->first());
    }

    /**
     * @param  array{title: string, slug: ?string, seo_title?: string, seo_description?: string}  $fields
     * @param  ?int  $copyOf  page whose draft sections (and SEO text) the new page starts with
     */
    public function create(Tenant $site, array $fields, ?int $copyOf = null, array $sections = []): SitePage
    {
        return TenantScope::run($site, function () use ($fields, $copyOf, $sections): SitePage {
            $db = DB::connection('tenant');

            return $db->transaction(function () use ($db, $fields, $copyOf, $sections): SitePage {
                // Serialise page creation per site so the slug check and the count stay true.
                $db->select("select pg_advisory_xact_lock(hashtext(current_schema() || '.site_pages.create'))");
                if (SitePage::query()->count() >= self::MAX_PAGES) {
                    throw ValidationException::withMessages(['title' => 'A site can have up to '.self::MAX_PAGES.' pages.']);
                }
                $source = $copyOf !== null ? SitePage::query()->find($copyOf) : null;
                if ($copyOf !== null && ! $source) {
                    throw ValidationException::withMessages(['copy_of' => 'Choose a page of this site to copy.']);
                }
                $slug = $fields['slug'] ?? null;
                if ($slug === null) {
                    $base = PageSlugs::fromTitle($fields['title']);
                    $slug = PageSlugs::isReserved($base) ? PageSlugs::withSuffix($base, 2) : $base;
                    for ($n = 2; SitePage::query()->where('slug', $slug)->exists() || PageSlugs::isReserved($slug); $n++) {
                        $slug = PageSlugs::withSuffix($base, $n);
                    }
                } elseif (SitePage::query()->where('slug', $slug)->exists()) {
                    throw ValidationException::withMessages(['slug' => 'Another page already uses this address.']);
                }

                try {
                    return SitePage::query()->create([
                        'title' => $fields['title'],
                        'slug' => $slug,
                        'kind' => SitePage::KIND_PAGE,
                        'visible' => true,
                        'draft' => $source ? $source->draft : $sections,
                        'seo_title' => $fields['seo_title'] ?? ($source ? $source->seo_title : ''),
                        'seo_description' => $fields['seo_description'] ?? ($source ? $source->seo_description : ''),
                        'sort_order' => (int) SitePage::query()->max('sort_order') + 1,
                        'draft_saved_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['slug' => 'Another page already uses this address.']);
                }
            });
        });
    }

    /**
     * Saves the draft sections and the page fields that were sent. Pictures must exist in the
     * site's media library ($mediaIds: field path => media id).
     *
     * @param  array{title?: string, slug?: string, visible?: bool, seo_title?: string, seo_description?: string}  $fields
     * @param  array<string, int>  $mediaIds
     */
    public function saveDraft(Tenant $site, int $pageId, array $fields, ?array $sections, array $mediaIds = []): SitePage
    {
        return TenantScope::run($site, function () use ($pageId, $fields, $sections, $mediaIds): SitePage {
            $db = DB::connection('tenant');

            return $db->transaction(function () use ($pageId, $fields, $sections, $mediaIds): SitePage {
                $page = SitePage::query()->lockForUpdate()->findOrFail($pageId);
                $this->media->assertExistForCurrentTenant($mediaIds);
                if ($page->isHome()) {
                    // The home page always lives at / and is always shown.
                    unset($fields['slug'], $fields['visible']);
                }
                if (isset($fields['slug']) && $fields['slug'] !== $page->slug
                    && SitePage::query()->where('slug', $fields['slug'])->whereKeyNot($page->id)->exists()) {
                    throw ValidationException::withMessages(['slug' => 'Another page already uses this address.']);
                }
                $page->fill(array_intersect_key($fields, array_flip(['title', 'slug', 'visible', 'seo_title', 'seo_description'])));
                if ($sections !== null) {
                    $page->draft = $sections;
                }
                $page->draft_saved_at = now();
                $was = $page->getOriginal('slug');
                try {
                    $page->save();
                    if ($was !== $page->slug && $page->published !== null && DB::connection('tenant')->getSchemaBuilder()->hasTable('site_redirects')) {
                        // Links people have to the old address keep working.
                        $moved = DB::connection('tenant')->table('site_redirects');
                        (clone $moved)->where('from_path', '/'.$page->slug)->delete();
                        $moved->updateOrInsert(['from_path' => '/'.$was], ['to_url' => '/'.$page->slug, 'created_at' => now(), 'updated_at' => now()]);
                    }
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['slug' => 'Another page already uses this address.']);
                }

                return $page;
            });
        });
    }

    public function delete(Tenant $site, int $pageId): void
    {
        TenantScope::run($site, function () use ($pageId): void {
            DB::connection('tenant')->transaction(function () use ($pageId): void {
                $page = SitePage::query()->lockForUpdate()->findOrFail($pageId);
                if ($page->isHome()) {
                    throw ValidationException::withMessages(['page' => 'The home page cannot be deleted.']);
                }
                $page->delete();
            });
        });
    }

    /**
     * Publishes the theme and every page whose draft differs from its live copy, writing one
     * revision per published document and keeping the newest SiteRevision::KEEP of each.
     *
     * @return array{published_at: string, theme: bool, pages: list<int>}
     */
    public function publishAll(Tenant $site, ?int $publishedBy): array
    {
        return TenantScope::run($site, function () use ($publishedBy): array {
            $db = DB::connection('tenant');

            return $db->transaction(function () use ($db, $publishedBy): array {
                $now = now();
                $theme = $this->themes->lockedCurrent($db);
                $pages = SitePage::query()->lockForUpdate()->orderBy('id')->get();

                $themeChanged = false;
                if (is_array($theme['draft'] ?? null)
                    && (! is_array($theme['published'] ?? null) || ! CanonicalJson::same($theme['draft'], $theme['published']))) {
                    $theme['published'] = $theme['draft'];
                    $theme['published_at'] = $now->toIso8601String();
                    $this->themes->write($db, $theme);
                    $this->addRevision(null, $theme['published'], $publishedBy);
                    $themeChanged = true;
                }

                $published = [];
                foreach ($pages as $page) {
                    if ($page->status() === 'live') {
                        continue;
                    }
                    $page->published = $page->draft;
                    $page->published_at = $now;
                    $page->save();
                    $this->addRevision($page->id, $page->draft, $publishedBy);
                    $published[] = $page->id;
                }

                $customCodeChanged = $this->customCode->publishCurrentTenant();

                return ['published_at' => $now->toIso8601String(), 'theme' => $themeChanged, 'pages' => $published, 'custom_code' => $customCodeChanged];
            });
        });
    }

    /** Newest first. $pageId null = theme revisions. */
    public function revisions(Tenant $site, ?int $pageId): Collection
    {
        return TenantScope::run($site, function () use ($pageId): Collection {
            if ($pageId !== null) {
                SitePage::query()->findOrFail($pageId);
            }

            return SiteRevision::query()
                ->when($pageId === null, fn ($q) => $q->whereNull('page_id'), fn ($q) => $q->where('page_id', $pageId))
                ->orderByDesc('id')->limit(SiteRevision::KEEP)
                ->get(['id', 'page_id', 'published_by', 'created_at']);
        });
    }

    public function revision(Tenant $site, int $revisionId): SiteRevision
    {
        return TenantScope::run($site, fn (): SiteRevision => SiteRevision::query()->findOrFail($revisionId));
    }

    // Public site (inside the request's tenant context) -------------------------------------

    public function publishedBySlugForCurrentTenant(string $slug): ?SitePage
    {
        return SitePage::query()->where('slug', $slug)->whereNotNull('published')
            ->where(fn ($q) => $q->where('visible', true)->orWhere('kind', SitePage::KIND_HOME))
            ->first();
    }

    /** Page id => slug for pages visitors can open (published and visible). @return array<int, string> */
    public function publishedSlugMapForCurrentTenant(): array
    {
        return SitePage::query()->whereNotNull('published')
            ->where(fn ($q) => $q->where('visible', true)->orWhere('kind', SitePage::KIND_HOME))
            ->pluck('slug', 'id')->map(fn ($slug) => (string) $slug)->all();
    }

    /** Published sections of every page visitors can open, home first. @return list<array{id: int, sections: array<int, array>}> */
    public function publishedSectionsForCurrentTenant(): array
    {
        return SitePage::query()->whereNotNull('published')
            ->where(fn ($q) => $q->where('visible', true)->orWhere('kind', SitePage::KIND_HOME))
            ->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (SitePage $p): array => ['id' => (int) $p->id, 'sections' => $p->published ?? []])->all();
    }

    /** Page id => slug for every page (draft previews link to all of them). @return array<int, string> */
    public function slugMapForCurrentTenant(): array
    {
        return SitePage::query()->pluck('slug', 'id')->map(fn ($slug) => (string) $slug)->all();
    }

    public function hasPagesForCurrentTenant(): bool
    {
        return SitePage::query()->exists();
    }

    /** True when the site has the page-builder tables (sites:migrate has run on its schema). */
    public function tablesExistForCurrentTenant(): bool
    {
        return DB::connection('tenant')->getSchemaBuilder()->hasTable('site_pages');
    }

    private function ordered(): \Illuminate\Database\Eloquent\Builder
    {
        return SitePage::query()->orderByRaw("case when kind = 'home' then 0 else 1 end")->orderBy('sort_order')->orderBy('id');
    }

    private function addRevision(?int $pageId, array $document, ?int $publishedBy): void
    {
        SiteRevision::query()->create(['page_id' => $pageId, 'document' => $document, 'published_by' => $publishedBy]);
        $keep = SiteRevision::query()
            ->when($pageId === null, fn ($q) => $q->whereNull('page_id'), fn ($q) => $q->where('page_id', $pageId))
            ->orderByDesc('id')->limit(SiteRevision::KEEP)->pluck('id');
        SiteRevision::query()
            ->when($pageId === null, fn ($q) => $q->whereNull('page_id'), fn ($q) => $q->where('page_id', $pageId))
            ->whereNotIn('id', $keep)->delete();
    }
}
