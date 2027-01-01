<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteTemplate;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SiteTemplateRepository;
use App\Site\TemplateRegistry;
use App\Support\Contrast;
use App\Support\ImageProcessor;
use App\Support\TenantScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Tanent\Repositories\TenantInterface;
use Throwable;

/**
 * The platform console's template screens (design/notes/TEMPLATES.md §4): list, create (with a
 * workspace site seeded from the template it starts from), details and colours, gallery
 * visibility and the data each screen shows. Releases are TemplateReleaseService's.
 */
class SiteTemplateService
{
    public const KIND_LABELS = ['ecommerce' => 'Online stores', 'dynamic_website' => 'Websites'];

    public function __construct(
        private readonly SiteTemplateRepository $templates,
        private readonly TemplateRegistry $registry,
        private readonly TenantInterface $tenants,
        private readonly ImageProcessor $images,
    ) {}

    /** @return list<array{kind: string, label: string, templates: list<array>}> */
    public function groups(User $actor): array
    {
        $this->authorize($actor);
        $rows = $this->templates->all();
        $workspaces = $this->templates->workspaces($rows->pluck('workspace_tenant_id')->all());
        $counts = $this->templates->siteCounts();
        $groups = [];
        foreach (self::KIND_LABELS as $kind => $label) {
            $groups[] = [
                'kind' => $kind,
                'label' => $label,
                'templates' => $rows->where('kind', $kind)->map(fn (SiteTemplate $t): array => $this->card($t, $workspaces->get((string) $t->workspace_tenant_id), $counts))->values()->all(),
            ];
        }

        return $groups;
    }

    /** @return list<array{key: string, name: string, description: string, thumbnail_url: string, colors: array}> */
    public function styles(): array
    {
        $out = [];
        foreach (TemplateRegistry::styles() as $key => $style) {
            $out[] = [
                'key' => $key, 'name' => $style['name'], 'label' => $style['label'], 'description' => $style['description'],
                'thumbnail_url' => global_asset($style['thumbnail']),
                'colors' => array_intersect_key($style['theme'], array_flip(['canvas', 'ink', 'accent', 'surface'])),
            ];
        }

        return $out;
    }

    /** Templates a new one may start from. @return list<array{key: string, name: string, kind: string}> */
    public function sources(): array
    {
        return $this->templates->all()->filter(static fn (SiteTemplate $t): bool => $t->isReleased() || $t->based_on !== null)
            ->map(static fn (SiteTemplate $t): array => ['key' => $t->key, 'name' => $t->name, 'kind' => $t->kind])->values()->all();
    }

    public function find(User $actor, string $key): SiteTemplate
    {
        $this->authorize($actor);

        return $this->templates->findByKey($key) ?? abort(404);
    }

    /** Everything the template page shows. */
    public function page(User $actor, SiteTemplate $template): array
    {
        $this->authorize($actor);
        $workspace = $template->workspace_tenant_id ? Tenant::query()->find($template->workspace_tenant_id) : null;
        $workspaceData = $workspace ? $this->workspaceData($workspace) : null;
        $manifest = TemplateRegistry::manifest($template);
        $basedOn = $template->based_on ? $this->templates->findByKey($template->based_on) : null;
        $blocked = TemplateReleaseService::blockedReason($workspaceData);

        return [
            'template' => $this->card($template, $workspace, $this->templates->siteCounts()) + [
                'palette' => array_intersect_key($manifest['theme'], array_flip(['canvas', 'ink', 'accent', 'surface'])),
                'palette_custom' => $manifest['palette_custom'],
                'based_on_name' => $basedOn?->name,
                'sort_order' => (int) $template->sort_order,
                'template_category_id' => $template->template_category_id,
                'color_tags' => (string) $template->color_tags,
                'only_in_gallery' => $template->status === 'published' && $this->othersShown($template)->isEmpty(),
            ],
            'workspace' => $workspaceData,
            'release' => [
                'next_version' => $template->version + 1,
                'can_release' => $blocked === null,
                'blocked_reason' => $blocked,
            ],
            'versions' => $this->templates->versions($template)->map(fn ($v): array => [
                'version' => (int) $v->version,
                'note' => (string) $v->note,
                'released_by' => $v->releaser?->name,
                'released_at' => Carbon::parse($v->created_at),
                'current' => (int) $v->version === $template->version,
                'restore_url' => route('platform.templates.versions.restore', ['template' => $template->key, 'version' => $v->version]),
            ])->all(),
            'styles' => $this->styles(),
        ];
    }

    /**
     * Creates a draft template and reserves its workspace site, provisioned (queued) from the
     * template it starts from, or from a blank page.
     *
     * @param  array{name: string, key: string, kind: string, style: string, based_on: ?string, description: ?string}  $data
     */
    public function create(User $actor, array $data): SiteTemplate
    {
        $this->authorize($actor);
        $basedOn = is_string($data['based_on'] ?? null) && $data['based_on'] !== '' ? $data['based_on'] : null;
        if ($basedOn !== null && ! $this->registry->get($basedOn, $data['kind'])) {
            throw ValidationException::withMessages(['based_on' => 'Choose a template of the same kind, or a blank page.']);
        }
        if ($this->templates->keyExists($data['key'])) {
            throw ValidationException::withMessages(['key' => 'Another template already uses this key.']);
        }

        $template = $this->templates->connection()->transaction(fn (): SiteTemplate => $this->templates->create([
            'key' => $data['key'], 'kind' => $data['kind'], 'name' => $data['name'],
            'template_category_id' => $data['template_category_id'] ?? null,
            'color_tags' => trim((string) ($data['color_tags'] ?? '')),
            'description' => (string) ($data['description'] ?? ''), 'style' => $data['style'],
            'status' => 'draft', 'version' => 0, 'based_on' => $basedOn, 'sort_order' => 100,
            'builtin' => false, 'created_by' => $actor->getKey(),
        ]));
        $this->registry->refresh();
        $this->createWorkspace($actor, $template);

        return $template;
    }

    /**
     * Reserves a workspace site for a template that has none (a built-in, or one whose workspace
     * failed). The site starts from the template's current preset.
     */
    public function createWorkspace(User $actor, SiteTemplate $template): Tenant
    {
        $this->authorize($actor);
        $existing = $template->workspace_tenant_id ? Tenant::query()->find($template->workspace_tenant_id) : null;
        if ($existing && $existing->status !== 'provisioning_failed') {
            throw ValidationException::withMessages(['workspace' => 'This template already has a draft site.']);
        }
        $slug = $this->workspaceSlug($template->key);
        $site = $this->tenants->reserve($actor, mb_substr($template->name, 0, 60), $slug, $template->kind, $template->key, templateWorkspace: true);
        $template->forceFill(['workspace_tenant_id' => $site->id])->save();
        $this->registry->refresh();

        return $site;
    }

    /**
     * Name, description, style, order, colours and thumbnail.
     *
     * @param  array{name: string, description: ?string, style: string, sort_order: int, custom_palette: bool, palette: ?array, remove_thumbnail: bool}  $data
     */
    public function update(User $actor, SiteTemplate $template, array $data, ?UploadedFile $thumbnail): void
    {
        $this->authorize($actor);
        $palette = null;
        if ($data['custom_palette']) {
            $palette = self::checkedPalette(is_array($data['palette'] ?? null) ? $data['palette'] : []);
        }
        $oldThumbnail = $template->thumbnail_path;
        $newThumbnail = null;
        if ($thumbnail) {
            $newThumbnail = $this->images->store($thumbnail, 'templates/'.$template->key.'/thumbnails', 1280, 880);
            if ($newThumbnail === null) {
                throw ValidationException::withMessages(['thumbnail' => 'Upload a JPG, PNG or WebP picture.']);
            }
        }

        try {
            $template->forceFill([
                'name' => $data['name'],
                'description' => (string) ($data['description'] ?? ''),
                'template_category_id' => $data['template_category_id'] ?? null,
                'color_tags' => (string) ($data['color_tags'] ?? ''),
                'style' => $data['style'],
                'sort_order' => $data['sort_order'],
                'palette' => $palette,
                'thumbnail_path' => $newThumbnail ?? ($data['remove_thumbnail'] ? null : $oldThumbnail),
            ])->save();
        } catch (Throwable $failure) {
            if ($newThumbnail) {
                Storage::disk('public')->delete($newThumbnail);
            }
            throw $failure;
        }
        if ($oldThumbnail && $oldThumbnail !== $template->thumbnail_path) {
            Storage::disk('public')->delete($oldThumbnail);
        }
        $this->registry->refresh();
    }

    /** Other templates of its kind that new sites can choose. */
    private function othersShown(SiteTemplate $template): \Illuminate\Support\Collection
    {
        return $this->templates->all()->where('kind', $template->kind)->where('status', 'published')->where('id', '!=', $template->id);
    }

    /** Shows the template in the gallery (published) or takes it out (hidden). */
    public function setVisible(User $actor, SiteTemplate $template, bool $visible): void
    {
        $this->authorize($actor);
        if (! $template->isReleased()) {
            throw ValidationException::withMessages(['visible' => 'Release a version before showing the template in the gallery.']);
        }
        if (! $visible && $template->status === 'published') {
            if ($this->othersShown($template)->isEmpty()) {
                throw ValidationException::withMessages(['visible' => 'Keep at least one template in the gallery for this kind of site.']);
            }
        }
        $template->forceFill(['status' => $visible ? 'published' : 'hidden'])->save();
        $this->registry->refresh();
    }

    /**
     * Palette roles with their contrast checked: white text on the accent, the ink on the
     * background and on cards.
     *
     * @return array{canvas: string, ink: string, accent: string, surface: string}
     */
    public static function checkedPalette(array $palette): array
    {
        $out = [];
        $errors = [];
        foreach (['canvas', 'ink', 'accent', 'surface'] as $role) {
            $value = is_string($palette[$role] ?? null) ? strtolower(trim($palette[$role])) : '';
            if (! preg_match('/^#[0-9a-f]{6}$/', $value)) {
                $errors["palette.$role"] = 'Enter a colour as #rrggbb.';
            }
            $out[$role] = $value;
        }
        if ($errors === []) {
            if (Contrast::ratio($out['accent'], '#ffffff') < Contrast::AA) {
                $errors['palette.accent'] = 'White button text needs more contrast on this accent. Pick a darker colour.';
            }
            if (Contrast::ratio($out['ink'], $out['canvas']) < Contrast::AA) {
                $errors['palette.ink'] = 'The text colour needs more contrast with the background.';
            }
            if (Contrast::ratio($out['ink'], $out['surface']) < Contrast::AA) {
                $errors['palette.surface'] = 'The text colour needs more contrast with the card colour.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    private function card(SiteTemplate $t, ?Tenant $workspace, array $counts): array
    {
        $manifest = TemplateRegistry::manifest($t);
        $style = TemplateRegistry::style($manifest['style']);

        return [
            'id' => (int) $t->id,
            'key' => $t->key,
            'name' => $t->name,
            'description' => (string) $t->description,
            'template_category_id' => $t->template_category_id,
            'color_tags' => (string) $t->color_tags,
            'kind' => $t->kind,
            'style' => $manifest['style'],
            'style_name' => $style['name'] ?? '',
            'status' => $t->status,
            'status_label' => match (true) {
                $t->status === 'published' => 'In gallery',
                $t->status === 'hidden' => 'Hidden',
                default => 'Not released',
            },
            'version' => (int) $t->version,
            'version_label' => match (true) {
                $t->builtin && $t->version <= 1 => 'Built in',
                $t->version >= 1 => 'Version '.$t->version,
                default => 'Not released yet',
            },
            'released_at' => $t->released_at,
            'thumbnail_url' => global_asset($manifest['thumbnail']),
            'thumbnail_custom' => $t->thumbnail_path !== null,
            'sites_count' => (int) ($counts[$t->key] ?? 0),
            'workspace_status' => $workspace?->status,
            'url' => route('platform.templates.show', ['template' => $t->key]),
            'preview_url' => $t->isReleased() || $t->based_on !== null
                ? route('templates.preview', ['key' => $t->key, 'from' => 'console']) : null,
            'builtin' => (bool) $t->builtin,
        ];
    }

    /** @return array{id: string, status: string, host: string, url: string, editor_url: string, has_published: bool, published_at: ?Carbon} */
    private function workspaceData(Tenant $workspace): array
    {
        $published = null;
        $hasPublished = false;
        if ($workspace->status === 'active') {
            try {
                [$hasPublished, $published] = TenantScope::run($workspace, static function (): array {
                    $db = DB::connection('tenant');
                    $has = $db->table('site_pages')->whereNotNull('published')->exists();
                    $at = $db->table('site_pages')->max('published_at');

                    return [$has, $at ? Carbon::parse($at) : null];
                });
            } catch (Throwable) {
                $hasPublished = false;
            }
        }

        return [
            'id' => (string) $workspace->id,
            'status' => (string) $workspace->status,
            'host' => (string) $workspace->platform_host,
            'url' => $workspace->publicUrl('/'),
            'editor_url' => route('sites.editor', ['tenantId' => $workspace->id]),
            'has_published' => $hasPublished,
            'published_at' => $published,
        ];
    }

    /** tpl-<key>, or tpl-<key>-2… when an earlier workspace (a failed one) holds the address. */
    private function workspaceSlug(string $key): string
    {
        $base = 'tpl-'.$key;
        $slug = $base;
        for ($n = 2; Tenant::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    private function authorize(User $actor): void
    {
        Gate::forUser($actor)->authorize('manage-templates');
    }
}
