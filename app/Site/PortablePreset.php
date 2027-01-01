<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\SiteProduct;
use App\Models\SiteProject;
use App\Models\Tenant;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SitePage;
use App\Repositories\SiteThemeRepository;
use App\Site\Sections\Field;
use App\Support\TenantScope;
use Illuminate\Support\Facades\Storage;

/**
 * Turns a site into a template document that no longer depends on that site (design/notes/TEMPLATES.md §3): used when
 * the platform releases a template and when a person saves their own site as a template of theirs. The caller decides
 * whose site may be read; nothing is checked here.
 */
final class PortablePreset
{
    private const PICKERS = ['products', 'project', 'category', 'categories', 'collection', 'booking_page'];

    public function __construct(private readonly SiteThemeRepository $themes, private readonly SectionWalker $walker) {}

    /**
     * A site's visible pages and theme, the media rows they use and the preview samples: what is published, or with
     * $drafts what the editor shows now. Must run outside the tenant context.
     *
     * @return array{pages: list<array>, theme: ?array, media: array<int, array>, samples: array}
     */
    public function read(Tenant $site, bool $drafts = false): array
    {
        $column = $drafts ? 'draft' : 'published';
        $source = TenantScope::run($site, function () use ($site, $column): array {
            $pages = SitePage::query()->whereNotNull($column)->where('visible', true)
                ->orderByRaw("case when kind = 'home' then 0 else 1 end")->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'title', 'slug', 'kind', $column, 'seo_title', 'seo_description']);
            $document = $this->themes->readCurrentTenant();
            $theme = is_array($document[$column] ?? null) ? $document[$column] : null;

            $mediaIds = [];
            foreach ($pages as $page) {
                $mediaIds = [...$mediaIds, ...array_values($this->walker->mediaIds(is_array($page->{$column}) ? $page->{$column} : []))];
            }
            if ($theme) {
                $mediaIds = [...$mediaIds, ...array_values($this->walker->themeMediaIds($theme))];
            }

            $samples = ['products' => [], 'projects' => []];
            $sampleMedia = [];
            if ($site->site_type === 'ecommerce') {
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
                    'sections' => is_array($p->{$column}) ? $p->{$column} : [],
                    'seo_title' => (string) $p->seo_title, 'seo_description' => (string) $p->seo_description,
                ])->all(),
                'theme' => $theme,
                'media' => $media,
                'samples' => $samples,
            ];
        });
        // Old single pictures: their size is read from the file, outside the tenant context.
        foreach ($source['media'] as $name => $row) {
            if (is_string($name) && $row['widths'] === []) {
                [$source['media'][$name]['width'], $source['media'][$name]['height']] = self::imageSize($row['path']);
            }
        }

        return $source;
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
    public function document(array $source, array $assets, string $kind): array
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

    /** Pixel size of an old single picture, for the asset record. */
    private static function imageSize(string $path): array
    {
        $full = Storage::disk('public')->path($path);
        $size = is_file($full) ? @getimagesize($full) : false;

        return $size ? [(int) $size[0], (int) $size[1]] : [800, 800];
    }
}
