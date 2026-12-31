<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteThemeRepository;
use App\Site\PageSlugs;
use App\Site\PresetInstaller;
use App\Site\Sections\SectionView;
use App\Site\SitePresets;
use App\Site\TemplateAssets;
use App\Site\TemplateRegistry;
use App\Support\SiteAccess;
use App\Support\TenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Puts a template on a site that already exists (design/notes/BUILDER.md, "Apply a template"),
 * from the editor's Theme panel. Three ways:
 *
 *   replace  the whole site like the template: its pages and sections become the drafts (the home
 *            page, pages with the same address, and new pages for the rest) and its header, footer,
 *            menus and style become the theme draft. Other pages stay as they are.
 *   add      the template's pages (all but home) are added as new draft pages; nothing else changes.
 *   look     only the template's look (template_key in the theme draft), as before.
 *
 * Only drafts change: visitors see nothing until the owner publishes. Products, projects, Leads,
 * titles and addresses of existing pages are never touched. The template's pictures are copied into
 * the media library. Before replace or add, every page draft and the theme draft are kept in
 * site_settings "template_undo", so undo() puts them back (and removes pages the template added
 * that were never published). One undo is kept: applying again replaces it.
 */
final class SiteTemplateApplyService
{
    public const UNDO_KEY = 'template_undo';
    public const MODES = ['replace', 'add', 'look'];

    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly SitePresets $presets,
        private readonly TemplateAssets $assets,
        private readonly PresetInstaller $installer,
        private readonly SiteThemeRepository $themes,
        private readonly UserTemplateService $own,
    ) {}

    /**
     * @return array{mode: string, template: string, created: list<int>, replaced: list<int>, home: ?int}
     */
    public function apply(User $actor, Tenant $site, string $key, string $mode): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $kind = (string) $site->site_type;
        $template = $this->templates->get($key, $kind);
        if ($template === null) {
            throw ValidationException::withMessages(['template_key' => 'Choose a template for this kind of site.']);
        }
        if (! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['mode' => 'Choose how to use the template.']);
        }
        if ($mode === 'look') {
            return $this->look($site, $template['key']);
        }

        return $this->install($actor, $site, $template, $this->presets->buildOrFallback($template['key'], $kind, $this->options($site)), $mode);
    }

    /**
     * The same with a template the actor made (UserTemplateService); nobody else's can be named here. Its look is
     * its gallery template with the colours and fonts the actor gave it.
     */
    public function applyOwn(User $actor, Tenant $site, string $templateId, string $mode): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $own = $this->own->find($actor, $templateId);
        if ($own->kind !== (string) $site->site_type) {
            throw ValidationException::withMessages(['template_key' => 'Choose a template for this kind of site.']);
        }
        if (! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['mode' => 'Choose how to use the template.']);
        }
        $template = ['key' => $this->own->manifest($own)['key'], 'name' => $own->name];
        $preset = $this->own->build($own, $this->options($site));
        if ($mode === 'look') {
            return $this->look($site, $template['key'], array_intersect_key($preset['theme'], ['accent_token' => 1, 'style' => 1]) + ['style' => []], $own->name);
        }

        return $this->install($actor, $site, $template, $preset, $mode);
    }

    /** The site's name and its owner's address, in place of the sample ones. */
    private function options(Tenant $site): array
    {
        $owner = $site->owner_id ? User::on(config('tenancy.database.central_connection'))->find($site->owner_id) : null;

        return ['brand' => (string) $site->store_name, 'email' => SectionView::email(is_string($owner?->email) ? $owner->email : null)];
    }

    private function install(User $actor, Tenant $site, array $template, array $preset, string $mode): array
    {
        // Pictures are copied first, outside the tenant context; a failure below removes them again.
        $copied = $this->assets->copyToSite($site, $preset['assets'] ?? []);
        try {
            return TenantScope::run($site, fn (): array => DB::connection('tenant')->transaction(
                fn (): array => $this->write($actor, $template, $preset, $mode, $copied['rows']),
            ));
        } catch (Throwable $failure) {
            $this->assets->deleteFiles($copied['files']);
            throw $failure;
        }
    }

    /**
     * Puts back the drafts kept by the last replace or add.
     *
     * @return array{restored: list<int>, removed: list<int>, kept: list<int>, home: ?int}
     */
    public function undo(User $actor, Tenant $site): array
    {
        SiteAccess::authorizeManage($actor, $site);

        return TenantScope::run($site, fn (): array => DB::connection('tenant')->transaction(function (): array {
            $db = DB::connection('tenant');
            $backup = SiteThemeRepository::decode($db->table('site_settings')->where('key', self::UNDO_KEY)->lockForUpdate()->value('value'));
            if (! is_array($backup['pages'] ?? null)) {
                throw ValidationException::withMessages(['undo' => 'There is no template change to undo.']);
            }
            $now = now();
            $restored = $removed = $kept = [];
            foreach ($backup['created'] ?? [] as $id) {
                $page = SitePage::query()->lockForUpdate()->find((int) $id);
                if ($page === null) {
                    continue;
                }
                // A page that went live since stays: removing it would take it off the live site.
                if ($page->published !== null) {
                    $kept[] = $page->id;
                    continue;
                }
                $db->table('site_revisions')->where('page_id', $page->id)->delete();
                $page->delete();
                $removed[] = (int) $id;
            }
            foreach ($backup['pages'] as $saved) {
                $page = SitePage::query()->lockForUpdate()->find((int) ($saved['id'] ?? 0));
                if ($page === null) {
                    continue;
                }
                $page->forceFill(['draft' => is_array($saved['draft'] ?? null) ? $saved['draft'] : [], 'draft_saved_at' => $now])->save();
                $restored[] = $page->id;
            }
            if (array_key_exists('theme', $backup)) {
                $document = $this->themes->lockedCurrent($db);
                $document['draft'] = $backup['theme'];
                $document['draft_saved_at'] = $now->toIso8601String();
                $this->themes->write($db, $document);
            }
            $db->table('site_settings')->where('key', self::UNDO_KEY)->delete();

            return ['restored' => $restored, 'removed' => $removed, 'kept' => $kept, 'home' => SitePage::query()->where('kind', SitePage::KIND_HOME)->value('id')];
        }));
    }

    /** What the editor can offer to undo (current tenant), or null. @return array{template: string, mode: string, at: string}|null */
    public function undoInfoForCurrentTenant(): ?array
    {
        $db = DB::connection('tenant');
        if (! $db->getSchemaBuilder()->hasTable('site_settings')) {
            return null;
        }
        $backup = SiteThemeRepository::decode($db->table('site_settings')->where('key', self::UNDO_KEY)->value('value'));

        return is_array($backup['pages'] ?? null)
            ? ['template' => (string) ($backup['template_name'] ?? ''), 'mode' => (string) ($backup['mode'] ?? ''), 'at' => (string) ($backup['at'] ?? '')]
            : null;
    }

    /** Inside the tenant transaction. */
    private function write(User $actor, array $template, array $preset, string $mode, array $mediaRows): array
    {
        $db = DB::connection('tenant');
        $now = now();
        $theme = $this->themes->lockedCurrent($db);
        $pages = SitePage::query()->lockForUpdate()->orderBy('sort_order')->orderBy('id')->get();
        $home = $pages->firstWhere('kind', SitePage::KIND_HOME);

        $presetPages = array_values($preset['pages']);
        $others = array_values(array_filter($presetPages, static fn (array $p): bool => $p['kind'] !== 'home'));
        $bySlug = $pages->keyBy('slug');
        $needed = $mode === 'add'
            ? count($others)
            : count(array_filter($others, static fn (array $p): bool => ! $bySlug->has((string) $p['slug'])));
        if ($pages->count() + $needed > SitePageRepository::MAX_PAGES) {
            throw ValidationException::withMessages(['template_key' => 'This would go past '.SitePageRepository::MAX_PAGES.' pages. Delete some pages first.']);
        }

        // Kept for undo: every page draft and the theme draft as they are now.
        $backup = [
            'template_key' => $template['key'], 'template_name' => $template['name'], 'mode' => $mode,
            'at' => $now->toIso8601String(), 'by' => $actor->getKey(),
            'previous_template' => $theme['draft']['template_key'] ?? null,
            'pages' => $pages->map(static fn (SitePage $p): array => ['id' => $p->id, 'draft' => $p->draft])->values()->all(),
            'created' => [],
        ];
        if ($mode === 'replace') {
            $backup['theme'] = $theme['draft'] ?? null;
        }

        $preset = $this->installer->withMediaRows($db, $preset, $mediaRows, $actor->getKey());
        $presetPages = array_values($preset['pages']);

        // Preset page id => site page id: home is the site's home; other pages reuse a page with the
        // same address (replace) or become new pages.
        $map = [];
        $created = $replaced = [];
        $order = (int) $pages->max('sort_order');
        $taken = $pages->pluck('slug')->map(fn ($s) => (string) $s)->all();
        foreach ($presetPages as $page) {
            if ($page['kind'] === 'home') {
                if ($home) {
                    $map[(int) $page['id']] = $home->id;
                }
                continue;
            }
            $slug = (string) $page['slug'];
            if ($mode === 'replace' && $bySlug->has($slug) && $bySlug[$slug]->kind !== SitePage::KIND_HOME) {
                $map[(int) $page['id']] = $bySlug[$slug]->id;
                continue;
            }
            $base = $slug;
            for ($n = 2; in_array($slug, $taken, true) || PageSlugs::isReserved($slug); $n++) {
                $slug = PageSlugs::withSuffix($base, $n);
            }
            $taken[] = $slug;
            $created[] = $map[(int) $page['id']] = (int) $db->table('site_pages')->insertGetId([
                'title' => mb_substr((string) $page['title'], 0, 120), 'slug' => $slug, 'kind' => SitePage::KIND_PAGE,
                'visible' => true, 'draft' => '[]',
                'seo_title' => (string) ($page['seo_title'] ?? ''), 'seo_description' => (string) ($page['seo_description'] ?? ''),
                'sort_order' => ++$order, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $backup['created'] = $created;

        foreach ($presetPages as $page) {
            $id = $map[(int) $page['id']] ?? null;
            if ($id === null || ($mode === 'add' && $page['kind'] === 'home')) {
                continue;
            }
            $db->table('site_pages')->where('id', $id)->update([
                'draft' => json_encode($this->installer->remapSections($page['sections'], $map), JSON_THROW_ON_ERROR),
                'draft_saved_at' => $now, 'updated_at' => $now,
            ]);
            if (! in_array($id, $created, true)) {
                $replaced[] = $id;
            }
        }

        if ($mode === 'replace') {
            $draft = $this->installer->remapTheme($preset['theme'], $map);
            // The site's own search-engine text stays; the rest is the template's.
            if (is_array($theme['draft']['seo'] ?? null)) {
                $draft['seo'] = $theme['draft']['seo'];
            }
            $theme['draft'] = $draft;
            $theme['draft_saved_at'] = $now->toIso8601String();
            $this->themes->write($db, $theme);
        }

        $db->table('site_settings')->updateOrInsert(['key' => self::UNDO_KEY], ['value' => json_encode($backup, JSON_THROW_ON_ERROR)]);

        return ['mode' => $mode, 'template' => $template['name'], 'created' => $created, 'replaced' => $replaced, 'home' => $home?->id];
    }

    /** @param array $extra other parts of the theme draft that belong to the look */
    private function look(Tenant $site, string $key, array $extra = [], ?string $name = null): array
    {
        return TenantScope::run($site, fn (): array => DB::connection('tenant')->transaction(function () use ($key, $extra, $name): array {
            $db = DB::connection('tenant');
            $theme = $this->themes->lockedCurrent($db);
            $draft = is_array($theme['draft'] ?? null) ? $theme['draft'] : [];
            $draft = ['template_key' => $key] + $extra + $draft;
            $theme['draft'] = $draft;
            $theme['draft_saved_at'] = now()->toIso8601String();
            $this->themes->write($db, $theme);

            return ['mode' => 'look', 'template' => $name ?? $this->templates->find($key)['name'] ?? $key, 'created' => [], 'replaced' => [], 'home' => null];
        }));
    }
}
