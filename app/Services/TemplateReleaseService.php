<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SiteProduct;
use App\Models\SiteProject;
use App\Models\SiteTemplate;
use App\Models\Tenant;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Repositories\SiteTemplateRepository;
use App\Repositories\SiteThemeRepository;
use App\Site\NoAppViews;
use App\Site\Sections\Field;
use App\Site\SectionWalker;
use App\Site\SitePresets;
use App\Site\TemplateAssets;
use App\Site\TemplateRegistry;
use App\Support\TenantScope;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Releases a template version from its workspace (design/notes/TEMPLATES.md §3): the workspace's
 * published pages and theme become a portable preset. Page links name pages by slug, pictures are
 * copied to templates/<key>/v<n>/ and referenced as "asset:m<media id>", catalogue links point to
 * /shop and catalogue pickers are emptied (a new site has its own catalogue). Up to 8 products and
 * 6 projects are kept as preview samples. The preset is validated by building it before it is
 * stored; on any failure the copied files are removed and nothing is stored.
 */
class TemplateReleaseService
{
    private const PICKERS = ['products', 'project', 'category', 'categories', 'collection'];

    public function __construct(
        private readonly SiteTemplateRepository $templates,
        private readonly SiteThemeRepository $themes,
        private readonly SectionWalker $walker,
        private readonly SitePresets $presets,
        private readonly TemplateAssets $assets,
        private readonly TemplateRegistry $registry,
    ) {}

    /**
     * Why the template cannot be released now, or null when it can.
     *
     * @param  array{status: string, has_published: bool}|null  $workspace
     */
    public static function blockedReason(?array $workspace): ?string
    {
        return match (true) {
            $workspace === null => 'Create a workspace and build the template in the editor first.',
            $workspace['status'] === 'provisioning' => 'The workspace is still being set up.',
            $workspace['status'] !== 'active' => 'The workspace could not be set up. Create it again.',
            ! $workspace['has_published'] => 'Publish the workspace in the editor first.',
            default => null,
        };
    }

    /** @return int the version released */
    public function release(User $actor, SiteTemplate $template, string $note): int
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $workspace = $template->workspace_tenant_id ? Tenant::query()->find($template->workspace_tenant_id) : null;
        if (! $workspace || $workspace->status !== 'active') {
            throw ValidationException::withMessages(['release' => self::blockedReason($workspace ? ['status' => (string) $workspace->status, 'has_published' => false] : null)]);
        }

        $source = $this->readWorkspace($workspace);
        // Old single pictures: their size is read from the file, outside the tenant context.
        foreach ($source['media'] as $name => $row) {
            if (is_string($name) && $row['widths'] === []) {
                [$source['media'][$name]['width'], $source['media'][$name]['height']] = self::imageSize($row['path']);
            }
        }
        if ($source['pages'] === [] || $source['theme'] === null) {
            throw ValidationException::withMessages(['release' => 'Publish the workspace in the editor first.']);
        }

        return $this->store($actor, $template->key, mb_substr(trim($note), 0, 200), function (int $version) use ($template, $source, $workspace): array {
            $copied = $this->assets->snapshot($source['media'], $template->key, $version);

            $document = $this->document($source, $copied['assets'], (string) $template->kind);

            return [self::withSampleAddresses($document, $this->memberEmails($workspace)), $copied['files']];
        });
    }

    /** Releases an earlier version's preset again as the newest version. */
    public function restore(User $actor, SiteTemplate $template, int $fromVersion): int
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $old = $this->templates->findVersion($template, $fromVersion);
        if (! $old) {
            throw ValidationException::withMessages(['version' => 'That version no longer exists.']);
        }

        return $this->store($actor, $template->key, 'Restored version '.$fromVersion, static fn (): array => [$old->preset, []]);
    }

    /**
     * Locks the template, builds the preset for the next version number, validates it and stores
     * it as the current preset and a version row.
     *
     * @param  callable(int): array{0: array, 1: list<string>}  $build  version => [preset, files written]
     */
    private function store(User $actor, string $key, string $note, callable $build): int
    {
        $files = [];
        try {
            return $this->templates->connection()->transaction(function () use ($actor, $key, $note, $build, &$files): int {
                $template = $this->templates->lockByKey($key) ?? throw new InvalidArgumentException('Unknown template.');
                $version = $template->version + 1;
                [$preset, $files] = $build($version);
                $this->validate($template, $preset);

                $template->forceFill([
                    'preset' => $preset, 'version' => $version,
                    'released_by' => $actor->getKey(), 'released_at' => now(),
                ])->save();
                $this->templates->storeVersion($template, $version, $preset, $note, (int) $actor->getKey());
                $this->registry->refresh();

                return $version;
            });
        } catch (Throwable $failure) {
            $this->assets->deleteFiles($files);
            throw $failure;
        }
    }

    private function validate(SiteTemplate $template, array $preset): void
    {
        // Rule: templates never show an app view (see NoAppViews).
        if (($found = NoAppViews::find($preset)) !== null) {
            throw ValidationException::withMessages(['release' => 'Templates do not show an app banner, app store buttons or words about an app. Remove it in the workspace and publish again ('.$found.').']);
        }
        try {
            $this->presets->fromDocument($template->key, (string) $template->kind, $preset);
        } catch (ValidationException $failure) {
            $first = collect($failure->errors())->map(static fn (array $m, string $path): string => $path.': '.($m[0] ?? ''))->first();
            throw ValidationException::withMessages(['release' => 'The workspace has a setting a template cannot carry ('.$first.').']);
        } catch (InvalidArgumentException $failure) {
            throw ValidationException::withMessages(['release' => $failure->getMessage()]);
        }
    }

    /**
     * The workspace's published pages and theme, the media rows they use and the preview samples.
     *
     * @return array{pages: list<array>, theme: ?array, media: array<int, array>, samples: array}
     */
    private function readWorkspace(Tenant $workspace): array
    {
        return TenantScope::run($workspace, function () use ($workspace): array {
            $pages = SitePage::query()->whereNotNull('published')->where('visible', true)
                ->orderByRaw("case when kind = 'home' then 0 else 1 end")->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'title', 'slug', 'kind', 'published', 'seo_title', 'seo_description']);
            $document = $this->themes->readCurrentTenant();
            $theme = is_array($document['published'] ?? null) ? $document['published'] : null;

            $mediaIds = [];
            foreach ($pages as $page) {
                $mediaIds = [...$mediaIds, ...array_values($this->walker->mediaIds(is_array($page->published) ? $page->published : []))];
            }
            if ($theme) {
                $mediaIds = [...$mediaIds, ...array_values($this->walker->themeMediaIds($theme))];
            }

            $samples = ['products' => [], 'projects' => []];
            $sampleMedia = [];
            if ($workspace->site_type === 'ecommerce') {
                $products = SiteProduct::query()->where('status', 'published')->with(['images' => static fn ($q) => $q->orderBy('sort_order')])
                    ->orderByDesc('featured')->orderByDesc('id')->limit(8)->get();
                foreach ($products as $product) {
                    $mediaId = (int) ($product->images->first()?->media_id ?? 0);
                    if ($mediaId > 0) {
                        $sampleMedia[] = $mediaId;
                    }
                    $samples['products'][] = [
                        'name' => (string) $product->name,
                        'description' => (string) ($product->short_description ?: mb_substr(strip_tags((string) $product->description), 0, 300)),
                        'price_minor' => (int) $product->price_minor,
                        'compare_at_minor' => $product->compare_at_minor !== null ? (int) $product->compare_at_minor : null,
                        'stock_quantity' => (int) $product->stock_quantity,
                        'image' => $mediaId > 0 ? 'asset:m'.$mediaId : $this->legacyImage((string) $product->image_path, 'p'.$product->id),
                    ];
                }
            } else {
                $projects = SiteProject::query()->where('status', 'published')->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get();
                foreach ($projects as $project) {
                    $samples['projects'][] = [
                        'title' => (string) $project->title,
                        'summary' => (string) $project->summary,
                        'body' => (string) $project->body,
                        'image' => $this->legacyImage((string) $project->image_path, 'w'.$project->id),
                    ];
                }
            }

            $media = [];
            $ids = array_values(array_unique([...$mediaIds, ...$sampleMedia]));
            if ($ids !== []) {
                foreach (SiteMedia::query()->whereIn('id', $ids)->get() as $row) {
                    $media[(int) $row->id] = [
                        'path' => $row->path, 'widths' => is_array($row->widths) ? $row->widths : [],
                        'width' => (int) $row->width, 'height' => (int) $row->height, 'bytes' => (int) $row->bytes,
                        'mime' => (string) $row->mime, 'alt' => (string) $row->alt, 'name' => (string) ($row->name ?? ''),
                    ];
                }
            }
            // Old single pictures (projects, products from before the gallery) are copied as they are.
            foreach ($this->legacy as $name => $path) {
                $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $mime = match ($extension) { 'jpg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', default => 'image/webp' };
                $media[$name] = ['path' => $path, 'widths' => [], 'width' => 1, 'height' => 1, 'mime' => $mime, 'alt' => '', 'name' => basename($path)];
            }
            $this->legacy = [];

            return [
                'pages' => $pages->map(static fn (SitePage $p): array => [
                    'id' => (int) $p->id, 'title' => (string) $p->title, 'slug' => (string) $p->slug, 'kind' => (string) $p->kind,
                    'sections' => is_array($p->published) ? $p->published : [],
                    'seo_title' => (string) $p->seo_title, 'seo_description' => (string) $p->seo_description,
                ])->all(),
                'theme' => $theme,
                'media' => $media,
                'samples' => $samples,
            ];
        });
    }

    /** @var array<string, string> legacy picture asset name => path on the public disk */
    private array $legacy = [];

    /** An old single picture path (product or project) as an asset value, or null. */
    private function legacyImage(string $path, string $name): ?string
    {
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        $this->legacy[$name] = $path;

        return 'asset:'.$name;
    }

    /**
     * The portable preset: page ids → slugs, media ids → asset names, catalogue links → /shop,
     * catalogue pickers emptied. Pictures whose files could not be copied are dropped.
     *
     * @param  array<string, array>  $assets  copied pictures by asset name
     */
    private function document(array $source, array $assets, string $kind): array
    {
        $slugs = [];
        foreach ($source['pages'] as $page) {
            $slugs[$page['id']] = $page['kind'] === 'home' ? '' : $page['slug'];
        }
        $link = static function (mixed $value) use ($slugs, $kind): mixed {
            if (! is_array($value)) {
                return $value;
            }

            return match ($value['kind'] ?? 'none') {
                'page' => array_key_exists((int) ($value['page'] ?? 0), $slugs)
                    ? ['kind' => 'page', 'page' => $slugs[(int) $value['page']], 'url' => null]
                    : ['kind' => 'none', 'page' => null, 'url' => null],
                'category', 'collection', 'product' => $kind === 'ecommerce'
                    ? ['kind' => 'url', 'page' => null, 'url' => '/shop']
                    : ['kind' => 'none', 'page' => null, 'url' => null],
                default => $value,
            };
        };
        $image = static function (mixed $value) use ($assets): mixed {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                return isset($assets['m'.(int) $value]) ? 'asset:m'.(int) $value : null;
            }
            if (is_string($value) && str_starts_with($value, 'asset:')) {
                return isset($assets[substr($value, 6)]) ? $value : null;
            }

            return is_string($value) && str_starts_with($value, 'demo:') ? $value : null;
        };
        $portable = function (array $sections) use ($link, $image): array {
            $sections = $this->walker->mapValues($sections, static fn (Field $field, mixed $value): mixed => $field->type === 'link' ? $link($value) : $image($value));

            return $this->walker->mapFields($sections, self::PICKERS, static fn (Field $field, mixed $value): mixed => is_array($value) ? [] : null);
        };

        $pages = [];
        foreach ($source['pages'] as $page) {
            $pages[] = [
                'title' => $page['title'], 'slug' => $page['kind'] === 'home' ? '' : $page['slug'], 'kind' => $page['kind'] === 'home' ? 'home' : 'page',
                'seo_title' => $page['seo_title'], 'seo_description' => $page['seo_description'],
                'sections' => self::sourcesToNewest($portable($page['sections'])),
            ];
        }

        $theme = $source['theme'];
        unset($theme['template_key'], $theme['template_version']);
        foreach (is_array($theme['sections'] ?? null) ? $theme['sections'] : [] as $key => $section) {
            if (is_array($section)) {
                $theme['sections'][$key] = $portable([['type' => $key] + $section])[0];
            }
        }
        $menu = static function (array $items) use (&$menu, $link): array {
            $out = [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $item['link'] = $link($item['link'] ?? null);
                $item['children'] = $menu(is_array($item['children'] ?? null) ? $item['children'] : []);
                $out[] = $item;
            }

            return $out;
        };
        foreach (is_array($theme['menus'] ?? null) ? $theme['menus'] : [] as $name => $items) {
            $theme['menus'][$name] = $menu(is_array($items) ? $items : []);
        }

        $samples = $source['samples'];
        foreach (['products', 'projects'] as $group) {
            foreach ($samples[$group] as $i => $sample) {
                $samples[$group][$i]['image'] = $image($sample['image'] ?? null);
            }
        }

        return ['theme' => $theme, 'pages' => $pages, 'assets' => $assets, 'samples' => $samples];
    }

    /**
     * Featured products that showed a picked category, collection or list show the newest
     * products instead: a new site has none of the workspace's catalogue.
     */
    private static function sourcesToNewest(array $sections): array
    {
        foreach ($sections as $i => $section) {
            if (is_array($section) && ($section['type'] ?? null) === 'featured-products'
                && in_array($section['settings']['source'] ?? null, ['category', 'collection', 'selected'], true)) {
                $sections[$i]['settings']['source'] = 'newest';
            }
        }

        return $sections;
    }

    /** Addresses of the people who can edit the workspace (never released into a template). @return list<string> */
    private function memberEmails(Tenant $workspace): array
    {
        return User::query()->whereIn('id', \Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'))
            ->table('workspace_memberships')->where('workspace_id', $workspace->workspace_id)->select('user_id'))
            ->pluck('email')->filter()->map(static fn ($e): string => (string) $e)->values()->all();
    }

    /**
     * Replaces the given addresses with the sample address hello@shop.example everywhere in the
     * preset (theme and pages); new sites then get their owner's address in its place.
     *
     * @param  list<string>  $emails
     */
    public static function withSampleAddresses(array $preset, array $emails): array
    {
        $emails = array_values(array_filter($emails, static fn (string $e): bool => $e !== ''));
        if ($emails === []) {
            return $preset;
        }
        foreach (['theme', 'pages'] as $key) {
            if (is_array($preset[$key] ?? null)) {
                array_walk_recursive($preset[$key], static function (mixed &$value) use ($emails): void {
                    if (is_string($value) && str_contains($value, '@')) {
                        $value = str_ireplace($emails, 'hello@shop.example', $value);
                    }
                });
            }
        }

        return $preset;
    }

    /** Pixel size of an old single picture, for the asset record. */
    public static function imageSize(string $path): array
    {
        $full = Storage::disk('public')->path($path);
        $size = is_file($full) ? @getimagesize($full) : false;

        return $size ? [(int) $size[0], (int) $size[1]] : [800, 800];
    }
}
