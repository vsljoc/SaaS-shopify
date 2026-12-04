<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SitePage;
use App\Site\Sections\MediaLookup;
use App\Site\SectionWalker;
use App\Support\TenantScope;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The site's media library rows (the files themselves are written and deleted by
 * SiteMediaService on the central public disk, outside the tenant context).
 * Also the renderer's MediaLookup: resolve() runs inside the current tenant context.
 */
class SiteMediaRepository implements MediaLookup
{
    public const PER_PAGE = 40;

    public function __construct(private readonly SectionWalker $walker) {}

    public function resolve(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0)));
        if ($ids === [] || ! tenancy()->initialized) {
            return [];
        }
        $out = [];
        foreach (SiteMedia::query()->whereIn('id', $ids)->get() as $media) {
            $out[$media->id] = [
                'url' => $media->url(),
                'srcset' => $media->srcset(),
                'alt' => (string) $media->alt,
                'width' => $media->width,
                'height' => $media->height,
            ];
        }

        return $out;
    }

    /**
     * Inside the current tenant: editor summaries of the given pictures, keyed by id (missing ids
     * are left out).
     *
     * @param  list<int>  $ids
     * @return array<int, array>
     */
    public function summariesForCurrentTenant(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (SiteMedia::query()->whereIn('id', $ids)->orderBy('id')->get() as $media) {
            $out[$media->id] = $media->summary();
        }

        return $out;
    }

    public function page(Tenant $site, int $page): Paginator
    {
        return TenantScope::run($site, fn (): Paginator => SiteMedia::query()->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE, ['*'], 'page', max(1, $page)));
    }

    public function create(Tenant $site, array $attributes): SiteMedia
    {
        return TenantScope::run($site, fn (): SiteMedia => SiteMedia::query()->create($attributes));
    }

    public function find(Tenant $site, int $mediaId): SiteMedia
    {
        return TenantScope::run($site, fn (): SiteMedia => SiteMedia::query()->findOrFail($mediaId));
    }

    /** First media row whose main path starts with $prefix (imports are named after their source). */
    public function findByPathPrefix(Tenant $site, string $prefix): ?SiteMedia
    {
        return TenantScope::run($site, fn (): ?SiteMedia => SiteMedia::query()
            ->where('path', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $prefix).'%')->first());
    }

    public function updateAlt(Tenant $site, int $mediaId, string $alt): SiteMedia
    {
        return TenantScope::run($site, function () use ($mediaId, $alt): SiteMedia {
            $media = SiteMedia::query()->findOrFail($mediaId);
            $media->alt = $alt;
            $media->save();

            return $media;
        });
    }

    /**
     * Deletes the row unless a page (draft or live), the theme, or the store catalogue (a product's
     * gallery or variant picture, a category's tile or banner, a collection's picture) uses it.
     * Pages and the theme are locked while checking; catalogue saves take a share lock on the
     * pictures they point at (assertExistForCurrentTenant(..., share: true)), so nothing can start
     * using the picture in between.
     *
     * @return array{deleted: bool, used_on: list<string>, files: list<string>}
     */
    public function deleteUnlessUsed(Tenant $site, int $mediaId, SiteThemeRepository $themes): array
    {
        return TenantScope::run($site, function () use ($mediaId, $themes): array {
            $db = DB::connection('tenant');

            return $db->transaction(function () use ($db, $mediaId, $themes): array {
                $media = SiteMedia::query()->lockForUpdate()->findOrFail($mediaId);
                $theme = $themes->lockedCurrent($db);
                $usedOn = [];
                foreach (['draft', 'published'] as $version) {
                    if (is_array($theme[$version] ?? null) && in_array($media->id, $this->walker->themeMediaIds($theme[$version]), true)) {
                        $usedOn['theme'] = 'Header, footer or announcement';
                    }
                }
                foreach (SitePage::query()->lockForUpdate()->orderBy('id')->get() as $page) {
                    foreach ([$page->draft, $page->published] as $sections) {
                        if (is_array($sections) && in_array($media->id, $this->walker->mediaIds($sections), true)) {
                            $usedOn['page'.$page->id] = $page->title;
                        }
                    }
                }
                $usedOn += $this->catalogueUses($db, (int) $media->id);
                if ($usedOn !== []) {
                    return ['deleted' => false, 'used_on' => array_values($usedOn), 'files' => []];
                }
                $files = $media->files();
                $media->delete();

                return ['deleted' => true, 'used_on' => [], 'files' => $files];
            });
        });
    }

    /**
     * Inside the current tenant context: every referenced picture must exist in the library.
     *
     * @param  array<string, int>  $mediaIds  field path => media id
     *
     * @throws ValidationException
     */
    public function assertExistForCurrentTenant(array $mediaIds, bool $share = false): void
    {
        if ($mediaIds === []) {
            return;
        }
        // share: hold the rows until the caller's transaction ends, so a delete waits for it.
        $found = array_map('intval', SiteMedia::query()->whereIn('id', array_values(array_unique($mediaIds)))
            ->when($share, fn ($q) => $q->sharedLock())->pluck('id')->all());
        $errors = [];
        foreach ($mediaIds as $path => $id) {
            if (! in_array($id, $found, true)) {
                $errors[$path] = 'This picture is no longer in your media library. Choose another.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Store catalogue places that use the picture, named for the owner ("Product: Chanderi saree").
     * Websites (no catalogue tables) have none. At most 10 of each kind are named.
     *
     * @return array<string, string>
     */
    private function catalogueUses(\Illuminate\Database\ConnectionInterface $db, int $mediaId): array
    {
        if (! $db->getSchemaBuilder()->hasTable('site_product_images')) {
            return [];
        }
        $uses = [];
        $kinds = [
            'product' => ['Product', $db->table('site_products as p')->where(fn ($q) => $q
                ->whereExists(fn ($s) => $s->selectRaw('1')->from('site_product_images as i')->whereColumn('i.product_id', 'p.id')->where('i.media_id', $mediaId))
                ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('site_product_variants as v')->whereColumn('v.product_id', 'p.id')->where('v.media_id', $mediaId)))],
            'category' => ['Category', $db->table('site_categories as p')->where(fn ($q) => $q->where('p.image_media_id', $mediaId)->orWhere('p.banner_media_id', $mediaId))],
            'collection' => ['Collection', $db->table('site_collections as p')->where('p.image_media_id', $mediaId)],
        ];
        foreach ($kinds as $key => [$label, $query]) {
            $total = (clone $query)->count();
            foreach ($query->orderBy('p.name')->orderBy('p.id')->limit(10)->get(['p.id', 'p.name']) as $row) {
                $uses[$key.$row->id] = $label.': '.$row->name;
            }
            if ($total > 10) {
                $uses[$key.'-more'] = ($total - 10).' more '.strtolower($label === 'Category' ? 'categories' : $label.'s');
            }
        }

        return $uses;
    }
}
