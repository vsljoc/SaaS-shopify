<?php

declare(strict_types=1);

namespace App\Site\Catalogue;

use App\Models\SiteProduct;
use App\Models\Tenant\SiteCollection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The store's catalogue as one render sees it: the category tree, published collections and
 * product addresses, each loaded at most once and only when first asked for. Built by
 * SiteRenderContextFactory inside the tenant context and carried by the RenderContext, so the
 * header, the sections and the page all share one copy per request. Every read is public:
 * hidden categories, draft collections and unpublished products are never returned.
 *
 * Sites whose schema has no catalogue tables yet (websites, or stores before `sites:migrate`)
 * get an empty catalogue instead of an error.
 */
final class StoreCatalogue
{
    private ?bool $available = null;
    private ?CategoryTree $tree = null;
    /** @var array<int, array{id: int, name: string, slug: string, description: string, image_media_id: ?int, seo_title: string, seo_description: string}>|null */
    private ?array $collections = null;
    /** @var array<int, string>|null product id => slug (published) */
    private ?array $productSlugs = null;

    public function __construct(private readonly string $tenantKey) {}

    /** For the site currently initialised, or null outside a tenant. */
    public static function current(): ?self
    {
        if (! tenancy()->initialized) {
            return null;
        }

        return new self((string) tenancy()->tenant->getTenantKey());
    }

    public function tenantKey(): string
    {
        return $this->tenantKey;
    }

    /** Whether this site has the catalogue tables (categories, collections, variants). */
    public function available(): bool
    {
        if ($this->available === null) {
            $this->available = false;
            if ($this->inTenant()) {
                try {
                    $schema = DB::connection('tenant')->getSchemaBuilder();
                    $this->available = $schema->hasTable('site_categories') && $schema->hasTable('site_product_variants');
                } catch (Throwable) {
                    $this->available = false;
                }
            }
        }

        return $this->available;
    }

    public function tree(): CategoryTree
    {
        if ($this->tree === null) {
            $this->tree = $this->available() ? CategoryTree::load() : CategoryTree::empty();
        }

        return $this->tree;
    }

    /** Path of a visible category below /shop ("cloth/table-linen"), or null. */
    public function categoryPath(int $id): ?string
    {
        return $this->tree()->path($id);
    }

    /** @return array{id: int, name: string, slug: string, description: string, image_media_id: ?int, seo_title: string, seo_description: string}|null */
    public function collection(int $id): ?array
    {
        return $this->collections()[$id] ?? null;
    }

    public function collectionBySlug(string $slug): ?array
    {
        foreach ($this->collections() as $collection) {
            if ($collection['slug'] === $slug) {
                return $collection;
            }
        }

        return null;
    }

    /** Published collections in the owner's order. @return array<int, array> */
    public function collections(): array
    {
        if ($this->collections === null) {
            $this->collections = [];
            if ($this->available()) {
                $rows = SiteCollection::query()->where('status', 'published')->orderBy('sort_order')->orderBy('name')
                    ->get(['id', 'name', 'slug', 'description', 'image_media_id', 'seo_title', 'seo_description']);
                foreach ($rows as $row) {
                    $this->collections[(int) $row->id] = [
                        'id' => (int) $row->id, 'name' => (string) $row->name, 'slug' => (string) $row->slug,
                        'description' => (string) $row->description, 'image_media_id' => $row->image_media_id,
                        'seo_title' => (string) $row->seo_title, 'seo_description' => (string) $row->seo_description,
                    ];
                }
            }
        }

        return $this->collections;
    }

    /** Slug of a published product, or null. Loads every published product's slug once (two columns). */
    public function productSlug(int $id): ?string
    {
        if ($this->productSlugs === null) {
            $this->productSlugs = $this->available()
                ? SiteProduct::query()->where('status', 'published')->pluck('slug', 'id')->map(static fn ($s) => (string) $s)->all()
                : [];
        }

        return $this->productSlugs[$id] ?? null;
    }

    private function inTenant(): bool
    {
        return tenancy()->initialized && (string) tenancy()->tenant?->getTenantKey() === $this->tenantKey;
    }
}
