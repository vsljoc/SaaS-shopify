<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Models\Tenant\SiteRevision;
use App\Models\User;
use App\Repositories\SiteMediaRepository;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteThemeRepository;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionValidator;
use App\Site\SectionWalker;
use App\Site\ThemeValidator;
use App\Support\SiteAccess;
use App\Support\TenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pages of the page builder: create, edit the draft, delete, publish everything that changed,
 * list and restore published versions. Every method checks TenantPolicy::manage first.
 */
class SitePageService
{
    public function __construct(
        private readonly SitePageRepository $pages,
        private readonly SiteThemeRepository $themes,
        private readonly SectionValidator $sections,
        private readonly ThemeValidator $themeValidator,
        private readonly SectionWalker $walker,
        private readonly SiteMediaRepository $media,
    ) {}

    /** @return array{page: array, sections: list<array>} */
    public function show(User $actor, Tenant $site, int $pageId): array
    {
        SiteAccess::authorizeManage($actor, $site);

        return TenantScope::run($site, function () use ($site, $pageId): array {
            $page = $this->pages->find($site, $pageId);

            return ['page' => $this->summary($site, $page, full: true), 'sections' => $page->draft, 'media' => $this->mediaFor($page->draft)];
        });
    }

    /**
     * Inside the tenant: the pictures the given sections and the draft theme use, keyed by media
     * id ({id: {id, name, url, thumb, alt, width, height, bytes}}), so the editor can show them
     * without paging the library. An object even when empty.
     */
    public function mediaFor(array $sections, ?array $theme = null): object
    {
        $theme ??= $this->themes->readCurrentTenant()['draft'] ?? null;
        $ids = array_values($this->walker->mediaIds($sections));
        if (is_array($theme)) {
            $ids = array_merge($ids, array_values($this->walker->themeMediaIds($theme)));
        }

        return (object) $this->media->summariesForCurrentTenant($ids);
    }

    /**
     * @param  array{title: string, slug?: ?string, from?: string, copy_of?: ?int, booking_page?: ?int}  $input
     */
    public function create(User $actor, Tenant $site, array $input): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $copyOf = ($input['from'] ?? 'blank') === 'copy' ? (int) ($input['copy_of'] ?? 0) : null;
        $page = $this->pages->create($site, [
            'title' => $input['title'],
            'slug' => isset($input['slug']) && $input['slug'] !== '' ? $input['slug'] : null,
        ], $copyOf, ($input['from'] ?? 'blank') === 'booking' ? $this->bookingSections($actor, $site, (int) ($input['booking_page'] ?? 0)) : []);

        return [
            'page' => $this->summary($site, $page, full: true),
            'sections' => $page->draft,
            'media' => TenantScope::run($site, fn (): object => $this->mediaFor($page->draft)),
        ];
    }

    /** A page that is there for one booking page of the calendar: its name and the free times. @return list<array> */
    private function bookingSections(User $actor, Tenant $site, int $bookingPage): array
    {
        $chosen = collect(app(SiteConnections::class)->sectionPages($actor, $site))->firstWhere('id', $bookingPage);
        $tools = app(ToolSwitches::class);
        if (! $chosen || ! $tools->on('calendar') || ! $tools->on('connections')) {
            throw ValidationException::withMessages(['booking_page' => 'Choose one of your booking pages.']);
        }
        $section = app(Registry::class)->make('booking');
        $section['settings'] = ['heading' => mb_substr($chosen['title'], 0, 120), 'page' => $chosen['id'], 'layout' => 'times'] + $section['settings'];

        return $this->sections->page([$section], (string) $site->site_type, $this->pages->ids($site));
    }

    /**
     * Saves the draft sections and any page fields sent (title, slug, visible, seo_title,
     * seo_description). Sections are validated against the section library; pictures must be
     * in the media library; page links must point at pages of this site.
     *
     * @return array{saved_at: string, page: array}
     */
    public function save(User $actor, Tenant $site, int $pageId, array $input): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $sections = null;
        $mediaIds = [];
        if (array_key_exists('sections', $input)) {
            $sections = $this->sections->page($input['sections'], (string) $site->site_type, $this->pages->ids($site));
            $mediaIds = $this->walker->mediaIds($sections);
        }
        $fields = array_intersect_key($input, array_flip(['title', 'slug', 'visible', 'seo_title', 'seo_description']));
        if (($fields['slug'] ?? null) === null) {
            unset($fields['slug']);
        }
        foreach (['seo_title', 'seo_description'] as $key) {
            if (array_key_exists($key, $fields)) {
                $fields[$key] = (string) ($fields[$key] ?? '');
            }
        }
        if (array_key_exists('visible', $fields)) {
            $fields['visible'] = (bool) $fields['visible'];
        }
        $page = $this->pages->saveDraft($site, $pageId, $fields, $sections, $mediaIds);

        return ['saved_at' => $page->draft_saved_at?->toIso8601String() ?? now()->toIso8601String(), 'page' => $this->summary($site, $page, full: true)];
    }

    public function delete(User $actor, Tenant $site, int $pageId): void
    {
        SiteAccess::authorizeManage($actor, $site);
        $this->pages->delete($site, $pageId);
    }

    /**
     * Publishes the theme and every page whose draft differs from the live version.
     *
     * @return array{published_at: string, theme: bool, pages: list<int>}
     */
    public function publish(User $actor, Tenant $site): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $theme = $this->themes->read($site)['draft'] ?? null;
        if (is_array($theme)) {
            try {
                // The template list or section library may have changed since the draft was saved.
                $this->themeValidator->validate($theme, (string) $site->site_type, $this->pages->ids($site));
            } catch (ValidationException $failure) {
                throw ValidationException::withMessages(['theme' => 'Check the header, footer and menus before publishing: '.collect($failure->errors())->flatten()->first()]);
            }
        }

        return $this->pages->publishAll($site, (int) $actor->getKey());
    }

    /** @return list<array{id: int, published_at: ?string, by: ?string}> */
    public function revisions(User $actor, Tenant $site, ?int $pageId): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $revisions = $this->pages->revisions($site, $pageId);
        $names = $this->userNames($revisions->pluck('published_by')->filter()->unique()->values()->all());

        return $revisions->map(static fn (SiteRevision $r): array => [
            'id' => $r->id,
            'published_at' => $r->created_at?->toIso8601String(),
            'by' => $r->published_by !== null ? ($names[$r->published_by] ?? null) : null,
        ])->values()->all();
    }

    /**
     * Copies a published version into the draft of its page (or of the theme).
     *
     * @return array{target: string, page_id: ?int, saved_at: string, sections?: list<array>, theme?: array}
     */
    public function restore(User $actor, Tenant $site, int $revisionId): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $revision = $this->pages->revision($site, $revisionId);
        try {
            if ($revision->page_id === null) {
                $theme = $this->themeValidator->validate($revision->document, (string) $site->site_type, []);
                $savedAt = $this->themes->saveDraft($site, $theme, []);

                return [
                    'target' => 'theme', 'page_id' => null, 'saved_at' => $savedAt, 'theme' => $theme,
                    'media' => TenantScope::run($site, fn (): object => $this->mediaFor([], $theme)),
                ];
            }
            // Links to pages deleted since then are kept; they simply point nowhere.
            $sections = $this->sections->page($revision->document, (string) $site->site_type, []);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['revision' => 'This version no longer fits the current sections and cannot be restored.']);
        }
        $page = $this->pages->saveDraft($site, $revision->page_id, [], $sections, []);

        return [
            'target' => 'page', 'page_id' => $page->id,
            'saved_at' => $page->draft_saved_at?->toIso8601String() ?? now()->toIso8601String(),
            'sections' => $page->draft,
            'media' => TenantScope::run($site, fn (): object => $this->mediaFor($page->draft)),
        ];
    }

    /** What the editor lists for a page. */
    public function summary(Tenant $site, SitePage $page, bool $full = false): array
    {
        $summary = [
            'id' => $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'kind' => $page->kind,
            'visible' => $page->visible,
            'status' => $page->status(),
            'url' => $site->publicUrl($page->slug),
            'preview_url' => route('sites.preview', ['tenantId' => $site->getKey(), 'pageId' => $page->id]),
        ];
        if ($full) {
            $summary += [
                'seo_title' => (string) $page->seo_title,
                'seo_description' => (string) $page->seo_description,
                'draft_saved_at' => $page->draft_saved_at?->toIso8601String(),
                'published_at' => $page->published_at?->toIso8601String(),
            ];
        }

        return $summary;
    }

    /** Central user names by id (read outside any tenant context). @return array<int, string> */
    private function userNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::connection(config('tenancy.database.central_connection'))->table('users')
            ->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }
}
