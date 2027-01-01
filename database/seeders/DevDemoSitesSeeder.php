<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SiteProduct;
use App\Models\SiteProject;
use App\Models\Tenant;
use App\Models\Tenant\SiteCategory;
use App\Models\Tenant\SiteCollection;
use App\Models\User;
use App\Repositories\SiteCollectionRepository;
use App\Repositories\SiteMediaRepository;
use App\Repositories\SiteProductRepository;
use App\Repositories\SiteThemeRepository;
use App\Services\SiteMediaService;
use App\Services\SitePageService;
use App\Support\MediaImageProcessor;
use App\Support\TenantScope;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use RuntimeException;

/**
 * Local-only demo sites, one per template, owned by DEV_OWNER_EMAIL (run DevAccountsSeeder first):
 *   php artisan db:seed --class=DevDemoSitesSeeder
 * Safe to re-run: sites are created once from their template's starter pages and published;
 * products and projects are refreshed by address. "varnam" (Varnam Handlooms) is a full catalogue
 * in the VARNAkosh style: a category tree, collections, galleries, colour and size variants, MRP,
 * product details and tags. Its pictures are the PNG copies of the drawn art in
 * public/images/demo/png, imported into the site's media library.
 */
class DevDemoSitesSeeder extends Seeder
{
    private User $owner;

    public function run(TenantServiceInterface $tenants): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DevDemoSitesSeeder runs only when APP_ENV=local.');
        }
        $owner = User::query()->where('email', strtolower((string) env('DEV_OWNER_EMAIL')))->first();
        if (! $owner) {
            throw new RuntimeException('Run DevAccountsSeeder first (DEV_OWNER_EMAIL not found).');
        }
        $this->owner = $owner;
        // One person has all the demo sites, more than are free.
        config(['platform_billing.free.sites' => null]);

        foreach ($this->sites() as $spec) {
            $site = $this->ensureSite($tenants, $spec);
            foreach ($spec['items'] as $item) {
                $image = $this->copyArtCentral($site, $spec['type'] === 'ecommerce' ? 'products' : 'projects', $item['art'], $item['slug']);
                unset($item['art']);
                if ($spec['type'] === 'ecommerce') {
                    $this->saveProduct($site, $item['slug'], [
                        'name' => $item['name'], 'description' => $item['description'], 'price_minor' => $item['price_minor'], 'status' => 'published',
                        'image_path' => $image, 'variants' => [['values' => [], 'sku' => null, 'price_minor' => null, 'stock' => $item['stock_quantity'], 'active' => true, 'media_id' => null]],
                    ], partial: true);
                } else {
                    TenantScope::run($site, fn () => SiteProject::query()->updateOrCreate(['slug' => $item['slug']], $item + ['status' => 'published', 'image_path' => $image]));
                }
            }
            $this->publish($site);
            $this->command?->info("{$spec['name']}: ".$site->platform_host);
        }

        $varnam = $this->ensureSite($tenants, ['slug' => 'varnam', 'name' => 'Varnam Handlooms', 'type' => 'ecommerce', 'template' => 'ecommerce-editorial-boutique']);
        $this->varnam($varnam);
        $this->varnamMenus($varnam);
        app(SitePageService::class)->publish($this->owner, $varnam);
        $this->command?->info('Varnam Handlooms: '.$varnam->platform_host);
    }

    /**
     * Varnam's header opens its two top categories as mega menus and its collections as a
     * dropdown; the footer points at the whole shop (/shop) and the help pages.
     */
    private function varnamMenus(Tenant $site): void
    {
        $ids = TenantScope::run($site, fn (): array => [
            'vastra' => (int) SiteCategory::query()->whereNull('parent_id')->where('slug', 'vastra')->value('id'),
            'aangan' => (int) SiteCategory::query()->whereNull('parent_id')->where('slug', 'aangan')->value('id'),
            'new' => (int) SiteCollection::query()->where('slug', 'new-arrivals')->value('id'),
            'wedding' => (int) SiteCollection::query()->where('slug', 'wedding-edit')->value('id'),
            'pages' => \App\Models\Tenant\SitePage::query()->pluck('id', 'slug')->map(fn ($id) => (int) $id)->all(),
        ]);
        $none = ['kind' => 'none', 'page' => null, 'url' => null];
        $link = fn (string $kind, int $id): array => ['kind' => $kind, 'page' => null, 'url' => null, 'id' => $id];
        $page = fn (string $slug): array => isset($ids['pages'][$slug]) ? ['kind' => 'page', 'page' => $ids['pages'][$slug], 'url' => null] : $none;
        $item = fn (string $id, string $label, array $to, array $children = []): array => ['id' => 'varnam-'.$id, 'label' => $label, 'link' => $to, 'children' => $children];

        app(\App\Services\SiteThemeService::class)->save($this->owner, $site, ['menus' => [
            'header' => [
                $item('vastra', 'Vastra', $link('category', $ids['vastra'])),
                $item('aangan', 'Aangan', $link('category', $ids['aangan'])),
                $item('collections', 'Collections', $none, [
                    $item('new-arrivals', 'New arrivals', $link('collection', $ids['new'])),
                    $item('wedding-edit', 'Wedding edit', $link('collection', $ids['wedding'])),
                ]),
                $item('about', 'About', $page('about')),
                $item('contact', 'Contact', $page('contact')),
            ],
            'footer' => [
                $item('f-shop', 'Shop all', ['kind' => 'url', 'page' => null, 'url' => '/shop']),
                $item('f-about', 'About', $page('about')),
                $item('f-faq', 'Questions and answers', $page('faq')),
                $item('f-ship', 'Shipping and returns', $page('shipping-returns')),
                $item('f-contact', 'Contact', $page('contact')),
            ],
        ]]);
    }

    private function ensureSite(TenantServiceInterface $tenants, array $spec): Tenant
    {
        $site = Tenant::query()->where('slug', $spec['slug'])->first();
        if (! $site) {
            $site = $tenants->createTenant($this->owner, ['store_name' => $spec['name'], 'slug' => $spec['slug'], 'template_key' => $spec['template']], $spec['type']);
        }
        if ($site->status !== 'active') {
            (new ProvisionTenant($site->id))->handle();
        }

        return Tenant::query()->findOrFail($site->id);
    }

    /** Publishes the starter pages once; a site that is already live keeps its pages. */
    private function publish(Tenant $site): void
    {
        if (! app(SiteThemeRepository::class)->isLive($site)) {
            app(SitePageService::class)->publish($this->owner, $site);
        }
    }

    /** Creates or updates a product by its address through the catalogue repository (keeps every invariant). */
    private function saveProduct(Tenant $site, string $slug, array $data, bool $partial = false): int
    {
        $id = TenantScope::run($site, fn () => SiteProduct::query()->where('slug', $slug)->value('id'));
        $data += [
            'short_description' => '', 'compare_at_minor' => null, 'featured' => false, 'options' => [], 'images' => [], 'details' => [], 'tags' => [],
            'categories' => [], 'primary_category' => null, 'collections' => [], 'seo_title' => '', 'seo_description' => '',
        ];
        $data['variants'] = array_map(static fn (array $v): array => $v + ['id' => null, 'stock_was' => null], $data['variants']);
        $everything = array_fill_keys(['options', 'sku', 'gallery', 'organisation', 'details', 'tags', 'short_description', 'seo', 'compare_at', 'featured'], true);
        // The older demo shops keep whatever the owner set up for organisation and pictures.
        // An existing product keeps any options the owner added since; its single variant gets the stock.
        $data['sent'] = $partial ? ['options' => $id === null, 'sku' => false] + array_map(static fn () => false, $everything) : $everything;
        if ($id !== null && $partial) {
            $data['image_path'] = null;
        }

        return (int) app(SiteProductRepository::class)->save($site, $id !== null ? (int) $id : null, $data)['product']->id;
    }

    /** Uploads live on the central public disk (see global_asset() in the storefront views). */
    private function copyArtCentral(Tenant $site, string $folder, string $art, string $name): string
    {
        $path = "sites/{$site->id}/{$folder}/{$name}.svg";
        Storage::disk('public')->put($path, (string) file_get_contents(public_path("images/demo/{$art}.svg")));

        return $path;
    }

    /** One picture in the site's media library, imported once (outside the tenant context). */
    private function importArt(Tenant $site, string $art): int
    {
        $media = app(SiteMediaRepository::class);
        $directory = SiteMediaService::directory($site);
        $name = 'demo-'.$art;
        $existing = $media->findByPathPrefix($site, $directory.'/'.$name.'-');
        if ($existing) {
            return (int) $existing->id;
        }
        $file = public_path('images/demo/png/'.$art.'.png');
        $stored = app(MediaImageProcessor::class)->storeResponsive((string) file_get_contents($file), $directory, $name);
        if ($stored === null) {
            throw new RuntimeException("Could not import {$file}.");
        }

        return (int) $media->create($site, $stored + ['alt' => '', 'name' => $art.'.png', 'uploaded_by' => (int) $this->owner->getKey()])->id;
    }

    private function varnam(Tenant $site): void
    {
        $catalogue = $this->varnamCatalogue();
        $arts = [];
        foreach ($catalogue['products'] as $p) {
            foreach ($p['gallery'] as $art) {
                $arts[$art] = true;
            }
        }
        foreach ($catalogue['categories'] as $c) {
            if (! empty($c['art'])) {
                $arts[$c['art']] = true;
            }
        }
        foreach ($catalogue['collections'] as $c) {
            $arts[$c['art']] = true;
        }
        $media = [];
        foreach (array_keys($arts) as $art) {
            $media[$art] = $this->importArt($site, $art);
        }

        // Category tree, by path (parents first).
        $categoryIds = TenantScope::run($site, function () use ($catalogue, $media): array {
            $ids = [];
            $order = [];
            foreach ($catalogue['categories'] as $path => $c) {
                $parentPath = str_contains($path, '/') ? substr($path, 0, strrpos($path, '/')) : null;
                $parentId = $parentPath !== null ? $ids[$parentPath] : null;
                $slug = basename($path);
                $category = SiteCategory::query()
                    ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
                    ->where('slug', $slug)->first() ?? new SiteCategory;
                $key = (string) $parentId;
                $order[$key] = ($order[$key] ?? -1) + 1;
                $category->fill([
                    'parent_id' => $parentId, 'name' => $c['name'], 'slug' => $slug, 'tagline' => $c['tagline'] ?? '',
                    'description' => $c['description'] ?? '', 'image_media_id' => ! empty($c['art']) ? $media[$c['art']] : null,
                    'banner_media_id' => ! empty($c['banner']) ? $media[$c['banner']] : null,
                    'show_in_menu' => $c['menu'] ?? true, 'visible' => $c['visible'] ?? true, 'featured' => $c['featured'] ?? false,
                    'depth' => substr_count($path, '/'), 'sort_order' => $order[$key],
                ]);
                $category->save();
                $ids[$path] = (int) $category->id;
            }

            return $ids;
        });

        $productIds = [];
        foreach ($catalogue['products'] as $p) {
            $gallery = array_map(fn (string $art): array => ['media_id' => $media[$art], 'alt' => ''], $p['gallery']);
            $options = [];
            foreach ($p['options'] as $name => $values) {
                $options[] = ['name' => $name, 'values' => array_map(static fn ($label, $swatch) => ['label' => $label, 'swatch' => $swatch ?: null], array_keys($values), array_values($values))];
            }
            $variants = [];
            foreach ($p['variants'] as $v) {
                $values = [];
                foreach (array_keys($p['options']) as $i => $name) {
                    $values[$name] = $v['labels'][$i];
                }
                $variants[] = [
                    'values' => $values, 'sku' => $v['sku'], 'price_minor' => $v['price'] ?? null, 'stock' => $v['stock'], 'active' => true,
                    'media_id' => isset($v['art']) ? $media[$v['art']] : null,
                ];
            }
            $categories = array_map(fn (string $path): int => $categoryIds[$path], $p['categories']);
            $productIds[$p['slug']] = $this->saveProduct($site, $p['slug'], [
                'name' => $p['name'], 'short_description' => $p['short'], 'description' => $p['description'],
                'price_minor' => $p['price'], 'compare_at_minor' => $p['mrp'] ?? null, 'status' => $p['status'] ?? 'published',
                'featured' => $p['featured'] ?? false, 'options' => $options, 'variants' => $variants, 'images' => $gallery,
                'details' => array_map(static fn ($label, $value) => ['label' => $label, 'value' => $value], array_keys($p['details']), array_values($p['details'])),
                'tags' => $p['tags'], 'categories' => $categories, 'primary_category' => $categories[0] ?? null,
            ]);
        }

        $collections = app(SiteCollectionRepository::class);
        foreach ($catalogue['collections'] as $slug => $c) {
            $id = TenantScope::run($site, fn () => SiteCollection::query()->where('slug', $slug)->value('id'));
            $data = ['name' => $c['name'], 'slug' => $slug, 'description' => $c['description'], 'image_media_id' => $media[$c['art']],
                'status' => 'published', 'seo_title' => '', 'seo_description' => '', 'products' => array_map(fn (string $s): int => $productIds[$s], $c['products'])];
            $id === null ? $collections->create($site, $data) : $collections->update($site, (int) $id, $data);
        }
    }

    /** The Varnam Handlooms catalogue. Prices in paise. */
    private function varnamCatalogue(): array
    {
        $saree = ['Care' => 'Dry clean only'];

        return [
            'categories' => [
                'vastra' => ['name' => 'Vastra', 'tagline' => 'Handwoven sarees and dupattas', 'art' => 'saree-fold-crimson', 'banner' => 'saree-pallu-crimson', 'featured' => true,
                    'description' => "Sarees and dupattas from family looms in Chanderi, Varanasi and Maheshwar.\n\nEvery piece is woven by hand and takes from a week to a month on the loom."],
                'vastra/sarees' => ['name' => 'Sarees', 'art' => 'saree-pallu-gold', 'tagline' => 'Six yards from three weaving towns'],
                'vastra/sarees/chanderi' => ['name' => 'Chanderi', 'art' => 'saree-fold-ivory', 'tagline' => 'Sheer silk-cotton from Madhya Pradesh',
                    'description' => "Chanderi weavers have worked the same light silk-cotton for six centuries. Our sarees come from three family looms in Chanderi town, each with its own buti and border.\n\nEvery piece is woven on a pit loom and takes eight to twelve days."],
                'vastra/sarees/banarasi' => ['name' => 'Banarasi', 'art' => 'saree-fold-crimson', 'tagline' => 'Katan silk and zari from Varanasi'],
                'vastra/sarees/maheshwari' => ['name' => 'Maheshwari', 'art' => 'saree-fold-indigo', 'tagline' => 'Checks and reversible borders from Maheshwar'],
                'vastra/dupattas' => ['name' => 'Dupattas', 'art' => 'dupatta-rose'],
                'aangan' => ['name' => 'Aangan', 'tagline' => 'Cloth for the home', 'art' => 'cushion-indigo'],
                'aangan/cushion-covers' => ['name' => 'Cushion covers', 'art' => 'cushion-madder'],
                'aangan/table-linen' => ['name' => 'Table linen', 'art' => 'runner-natural'],
                'aangan/bedcovers' => ['name' => 'Bedcovers', 'tagline' => 'Coming in January', 'menu' => false, 'visible' => false],
            ],
            'collections' => [
                'new-arrivals' => ['name' => 'New arrivals', 'art' => 'saree-pallu-indigo', 'description' => 'Fresh off the looms this month.',
                    'products' => ['block-printed-cushion-cover', 'chanderi-dupatta-with-zari-stripes', 'maheshwari-silk-cotton-saree-checks', 'banarasi-organza-saree-with-meenakari', 'ivory-chanderi-saree-with-zari-buti', 'cotton-napkins-set-of-4']],
                'wedding-edit' => ['name' => 'Wedding edit', 'art' => 'saree-pallu-crimson', 'description' => 'Banarasi silks, organza and bandhani for the wedding season, picked for the day and the days around it.',
                    'products' => ['banarasi-katan-silk-saree', 'banarasi-organza-saree-with-meenakari', 'bandhani-silk-dupatta', 'chanderi-tissue-saree-gold-border']],
            ],
            'products' => [
                [
                    'slug' => 'ivory-chanderi-saree-with-zari-buti', 'name' => 'Ivory Chanderi saree with zari buti', 'price' => 845000, 'mrp' => 990000, 'featured' => true,
                    'short' => 'Light silk-cotton with gold zari buti, woven on a pit loom in Chanderi.',
                    'description' => "A soft silk-cotton Chanderi with small gold buti across the body and a plain zari border.\n\nWoven by the Koli family in Chanderi over ten days. Comes with an unstitched blouse piece.",
                    'categories' => ['vastra/sarees/chanderi'], 'tags' => ['chanderi', 'silk-cotton', 'zari', 'festive'],
                    'gallery' => ['saree-fold-ivory', 'saree-pallu-ivory', 'saree-fold-rose', 'saree-fold-mint'],
                    'options' => ['Colour' => ['Ivory' => '#f4ecda', 'Rose' => '#d9a3a0', 'Mint' => '#b9d3c0']],
                    'variants' => [['labels' => ['Ivory'], 'sku' => 'VAR-CHN-IVO', 'stock' => 4, 'art' => 'saree-fold-ivory'], ['labels' => ['Rose'], 'sku' => 'VAR-CHN-ROS', 'stock' => 2, 'art' => 'saree-fold-rose'], ['labels' => ['Mint'], 'sku' => 'VAR-CHN-MIN', 'stock' => 0, 'art' => 'saree-fold-mint']],
                    'details' => ['Fabric' => 'Silk-cotton', 'Weave' => 'Chanderi, handloom', 'Length' => '6.3 m with blouse piece'] + $saree,
                ],
                [
                    'slug' => 'chanderi-tissue-saree-gold-border', 'name' => 'Chanderi tissue saree, gold border', 'price' => 1120000,
                    'short' => 'Tissue Chanderi with a broad woven gold border.',
                    'description' => 'A shimmering tissue Chanderi with a broad gold border and a plain pallu. Light enough for a long summer wedding.',
                    'categories' => ['vastra/sarees/chanderi'], 'tags' => ['chanderi', 'tissue', 'wedding'],
                    'gallery' => ['saree-pallu-gold', 'saree-fold-gold', 'saree-fold-silver'],
                    'options' => ['Colour' => ['Gold' => '#c9a45c', 'Silver' => '#bfc3c7']],
                    'variants' => [['labels' => ['Gold'], 'sku' => 'VAR-CHT-GLD', 'stock' => 3, 'art' => 'saree-fold-gold'], ['labels' => ['Silver'], 'sku' => 'VAR-CHT-SLV', 'stock' => 2, 'art' => 'saree-fold-silver']],
                    'details' => ['Fabric' => 'Silk tissue', 'Weave' => 'Chanderi, handloom', 'Length' => '6.3 m with blouse piece'] + $saree,
                ],
                [
                    'slug' => 'banarasi-katan-silk-saree', 'name' => 'Banarasi katan silk saree', 'price' => 2450000, 'mrp' => 2700000, 'featured' => true,
                    'short' => 'Pure katan silk with a kadhua zari pallu from Varanasi.',
                    'description' => "Pure katan silk woven in Varanasi with kadhua zari, where each motif is woven in by hand rather than floated across the back.\n\nTakes about three weeks on the loom.",
                    'categories' => ['vastra/sarees/banarasi'], 'tags' => ['banarasi', 'katan silk', 'zari', 'wedding'],
                    'gallery' => ['saree-fold-crimson', 'saree-pallu-crimson', 'saree-fold-emerald', 'saree-fold-midnight'],
                    'options' => ['Colour' => ['Crimson' => '#9b1b30', 'Emerald' => '#1f5e46', 'Midnight' => '#1d2544']],
                    'variants' => [['labels' => ['Crimson'], 'sku' => 'VAR-BNK-CRM', 'stock' => 2, 'art' => 'saree-fold-crimson'], ['labels' => ['Emerald'], 'sku' => 'VAR-BNK-EMR', 'stock' => 1, 'art' => 'saree-fold-emerald'], ['labels' => ['Midnight'], 'sku' => 'VAR-BNK-MID', 'stock' => 1, 'art' => 'saree-fold-midnight']],
                    'details' => ['Fabric' => 'Pure katan silk', 'Weave' => 'Banarasi kadhua, handloom', 'Length' => '6.5 m with blouse piece'] + $saree,
                ],
                [
                    'slug' => 'banarasi-organza-saree-with-meenakari', 'name' => 'Banarasi organza saree with meenakari', 'price' => 1890000,
                    'short' => 'Sheer organza with meenakari florals in coloured silk.',
                    'description' => 'A sheer Banarasi organza with small meenakari florals, where coloured silk threads are woven into the zari.',
                    'categories' => ['vastra/sarees/banarasi'], 'tags' => ['banarasi', 'organza', 'meenakari'],
                    'gallery' => ['saree-fold-blush', 'saree-pallu-blush', 'saree-fold-lilac'],
                    'options' => ['Colour' => ['Blush' => '#e8c4c0', 'Lilac' => '#b8a6c9']],
                    'variants' => [['labels' => ['Blush'], 'sku' => 'VAR-BNO-BLS', 'stock' => 2, 'art' => 'saree-fold-blush'], ['labels' => ['Lilac'], 'sku' => 'VAR-BNO-LLC', 'stock' => 0, 'art' => 'saree-fold-lilac']],
                    'details' => ['Fabric' => 'Silk organza', 'Weave' => 'Banarasi meenakari, handloom', 'Length' => '6.3 m with blouse piece'] + $saree,
                ],
                [
                    'slug' => 'maheshwari-silk-cotton-saree-checks', 'name' => 'Maheshwari silk-cotton saree, checks', 'price' => 560000, 'mrp' => 620000,
                    'short' => 'Small checks with the reversible Maheshwari border.',
                    'description' => 'Everyday silk-cotton from Maheshwar with small checks and the reversible border the town is known for. Soft from the first wear.',
                    'categories' => ['vastra/sarees/maheshwari'], 'tags' => ['maheshwari', 'silk-cotton', 'everyday'],
                    'gallery' => ['saree-fold-indigo', 'saree-pallu-indigo', 'saree-fold-rust', 'saree-fold-mustard'],
                    'options' => ['Colour' => ['Indigo' => '#2e3a5c', 'Rust' => '#a4532f', 'Mustard' => '#c99a2e']],
                    'variants' => [['labels' => ['Indigo'], 'sku' => 'VAR-MHC-IND', 'stock' => 6, 'art' => 'saree-fold-indigo'], ['labels' => ['Rust'], 'sku' => 'VAR-MHC-RST', 'stock' => 3, 'art' => 'saree-fold-rust'], ['labels' => ['Mustard'], 'sku' => 'VAR-MHC-MST', 'stock' => 5, 'art' => 'saree-fold-mustard']],
                    'details' => ['Fabric' => 'Silk-cotton', 'Weave' => 'Maheshwari, handloom', 'Length' => '6.2 m with blouse piece', 'Care' => 'Gentle hand wash or dry clean'],
                ],
                [
                    'slug' => 'maheshwari-tissue-saree-reversible-border', 'name' => 'Maheshwari tissue saree, reversible border', 'price' => 680000,
                    'short' => 'Rust tissue with a gold reversible border.',
                    'description' => 'A rust Maheshwari with a fine tissue weave and a border that reads the same from either side.',
                    'categories' => ['vastra/sarees/maheshwari'], 'tags' => ['maheshwari', 'tissue'],
                    'gallery' => ['saree-pallu-rust', 'saree-fold-rust'], 'options' => [],
                    'variants' => [['labels' => [], 'sku' => 'VAR-MHT-001', 'stock' => 7]],
                    'details' => ['Fabric' => 'Silk-cotton tissue', 'Weave' => 'Maheshwari, handloom', 'Length' => '6.2 m with blouse piece'] + $saree,
                ],
                [
                    'slug' => 'chanderi-dupatta-with-zari-stripes', 'name' => 'Chanderi dupatta with zari stripes', 'price' => 245000, 'mrp' => 290000,
                    'short' => 'A light Chanderi dupatta with fine zari stripes.',
                    'description' => 'A 2.5 m Chanderi dupatta with fine gold stripes and a narrow border at both ends.',
                    'categories' => ['vastra/dupattas'], 'tags' => ['chanderi', 'dupatta', 'zari'],
                    'gallery' => ['dupatta-ivory', 'dupatta-rose', 'dupatta-indigo'],
                    'options' => ['Colour' => ['Ivory' => '#f4ecda', 'Rose' => '#d9a3a0', 'Indigo' => '#2e3a5c']],
                    'variants' => [['labels' => ['Ivory'], 'sku' => 'VAR-CDU-IVO', 'stock' => 8, 'art' => 'dupatta-ivory'], ['labels' => ['Rose'], 'sku' => 'VAR-CDU-ROS', 'stock' => 6, 'art' => 'dupatta-rose'], ['labels' => ['Indigo'], 'sku' => 'VAR-CDU-IND', 'stock' => 0, 'art' => 'dupatta-indigo']],
                    'details' => ['Fabric' => 'Silk-cotton', 'Weave' => 'Chanderi, handloom', 'Length' => '2.5 m', 'Care' => 'Dry clean only'],
                ],
                [
                    'slug' => 'bandhani-silk-dupatta', 'name' => 'Bandhani silk dupatta', 'price' => 320000,
                    'short' => 'Tie-dyed gaji silk from Bhuj, thousands of knots by hand.',
                    'description' => 'Gaji silk tied by hand in Bhuj into fine bandhani dots, then dyed twice for the deep colour.',
                    'categories' => ['vastra/dupattas'], 'tags' => ['bandhani', 'silk', 'wedding'],
                    'gallery' => ['dupatta-red', 'dupatta-green'],
                    'options' => ['Colour' => ['Red' => '#b02a2a', 'Green' => '#2f6b3a']],
                    'variants' => [['labels' => ['Red'], 'sku' => 'VAR-BDU-RED', 'stock' => 5, 'art' => 'dupatta-red'], ['labels' => ['Green'], 'sku' => 'VAR-BDU-GRN', 'stock' => 4, 'art' => 'dupatta-green']],
                    'details' => ['Fabric' => 'Gaji silk', 'Craft' => 'Bandhani, tied by hand', 'Length' => '2.4 m', 'Care' => 'Dry clean only'],
                ],
                [
                    'slug' => 'block-printed-cushion-cover', 'name' => 'Block-printed cushion cover', 'price' => 115000, 'mrp' => 140000,
                    'short' => 'Hand block-printed in Bagru with natural dyes, on heavy cotton canvas.',
                    'description' => "Printed by hand in Bagru, Rajasthan, with carved teak blocks and dyes from indigo and madder root. Each cover is printed in two passes, so the motif sits a little differently on every piece.\n\nFilling not included. Fits a standard insert of the same size.",
                    'categories' => ['aangan/cushion-covers'], 'tags' => ['block print', 'cotton', 'natural dye', 'home'],
                    'gallery' => ['cushion-indigo', 'cushion-madder', 'cloth-fold'],
                    'options' => ['Colour' => ['Indigo' => '#2e3a5c', 'Madder' => '#9c3b2b'], 'Size' => ['40 × 40 cm' => null, '50 × 50 cm' => null]],
                    'variants' => [
                        ['labels' => ['Indigo', '40 × 40 cm'], 'sku' => 'VAR-CUS-IND-40', 'stock' => 12],
                        ['labels' => ['Indigo', '50 × 50 cm'], 'sku' => 'VAR-CUS-IND-50', 'stock' => 8, 'price' => 135000],
                        ['labels' => ['Madder', '40 × 40 cm'], 'sku' => 'VAR-CUS-MAD-40', 'stock' => 10, 'art' => 'cushion-madder'],
                        ['labels' => ['Madder', '50 × 50 cm'], 'sku' => 'VAR-CUS-MAD-50', 'stock' => 0, 'price' => 135000, 'art' => 'cushion-madder'],
                    ],
                    'details' => ['Fabric' => 'Cotton canvas, 300 GSM', 'Print' => 'Hand block, natural dyes', 'Closure' => 'Hidden zip', 'Care' => 'Cold hand wash, dry in shade'],
                ],
                [
                    'slug' => 'kantha-cushion-cover', 'name' => 'Kantha cushion cover', 'price' => 145000,
                    'short' => 'Running-stitch kantha on layered cotton from Bengal.',
                    'description' => 'Layers of soft cotton stitched together with kantha running stitch by women in Bolpur. Each one takes about four days.',
                    'categories' => ['aangan/cushion-covers'], 'tags' => ['kantha', 'cotton', 'home'],
                    'gallery' => ['cushion-mustard', 'cushion-natural'],
                    'options' => ['Size' => ['40 × 40 cm' => null, '45 × 45 cm' => null]],
                    'variants' => [['labels' => ['40 × 40 cm'], 'sku' => 'VAR-KAN-40', 'stock' => 6], ['labels' => ['45 × 45 cm'], 'sku' => 'VAR-KAN-45', 'stock' => 0]],
                    'details' => ['Fabric' => 'Layered cotton', 'Craft' => 'Kantha, stitched by hand', 'Closure' => 'Button flap', 'Care' => 'Cold hand wash'],
                ],
                [
                    'slug' => 'handloom-table-runner', 'name' => 'Handloom table runner', 'price' => 185000,
                    'short' => 'A heavy handloom cotton runner with knotted ends.',
                    'description' => 'Woven on a frame loom in Panipat from thick cotton yarn, with twisted and knotted fringes at both ends.',
                    'categories' => ['aangan/table-linen'], 'tags' => ['handloom', 'cotton', 'table'],
                    'gallery' => ['runner-natural', 'runner-charcoal'],
                    'options' => ['Colour' => ['Natural' => '#d9cbb0', 'Charcoal' => '#3b3b3b'], 'Length' => ['150 cm' => null, '200 cm' => null]],
                    'variants' => [
                        ['labels' => ['Natural', '150 cm'], 'sku' => 'VAR-RUN-NAT-150', 'stock' => 9],
                        ['labels' => ['Natural', '200 cm'], 'sku' => 'VAR-RUN-NAT-200', 'stock' => 4, 'price' => 225000],
                        ['labels' => ['Charcoal', '150 cm'], 'sku' => 'VAR-RUN-CHR-150', 'stock' => 3, 'art' => 'runner-charcoal'],
                        ['labels' => ['Charcoal', '200 cm'], 'sku' => 'VAR-RUN-CHR-200', 'stock' => 2, 'price' => 225000, 'art' => 'runner-charcoal'],
                    ],
                    'details' => ['Fabric' => 'Cotton', 'Weave' => 'Handloom, Panipat', 'Width' => '35 cm', 'Care' => 'Machine wash cold'],
                ],
                [
                    'slug' => 'cotton-napkins-set-of-4', 'name' => 'Cotton napkins, set of 4', 'price' => 120000, 'mrp' => 140000, 'status' => 'draft',
                    'short' => 'Four handloom cotton napkins with a woven stripe.',
                    'description' => 'Four 45 cm napkins in handloom cotton with a single woven stripe. They soften with every wash.',
                    'categories' => ['aangan/table-linen'], 'tags' => ['cotton', 'table', 'set'],
                    'gallery' => ['runner-natural', 'plate-clay'], 'options' => [],
                    'variants' => [['labels' => [], 'sku' => 'VAR-NAP-004', 'stock' => 15]],
                    'details' => ['Fabric' => 'Handloom cotton', 'Size' => '45 × 45 cm, set of 4', 'Care' => 'Machine wash warm'],
                ],
            ],
        ];
    }

    private function sites(): array
    {
        return [
            [
                'slug' => 'kora', 'name' => 'Kora Ceramics', 'type' => 'ecommerce', 'template' => 'ecommerce-modern-store',
                'items' => [
                    ['slug' => 'ink-mug', 'name' => 'Ink mug', 'art' => 'mug-ink', 'price_minor' => 89000, 'stock_quantity' => 18, 'description' => "A 300 ml mug in our deep ink glaze, with a thumb-rest handle.\n\nDishwasher and microwave safe."],
                    ['slug' => 'sand-bud-vase', 'name' => 'Sand bud vase', 'art' => 'vase-sand', 'price_minor' => 145000, 'stock_quantity' => 2, 'description' => 'A 14 cm bud vase in a raw sand glaze, unglazed at the foot. Holds water.'],
                    ['slug' => 'clay-dinner-plate', 'name' => 'Clay dinner plate', 'art' => 'plate-clay', 'price_minor' => 110000, 'stock_quantity' => 24, 'description' => 'A 27 cm plate with a terracotta rim and a soft white centre.'],
                    ['slug' => 'stone-pouring-jug', 'name' => 'Stone pouring jug', 'art' => 'jug-stone', 'price_minor' => 198000, 'stock_quantity' => 6, 'description' => 'A one-litre jug with a pulled spout that pours without dripping.'],
                    ['slug' => 'sage-serving-bowl', 'name' => 'Sage serving bowl', 'art' => 'bowl-sage', 'price_minor' => 240000, 'stock_quantity' => 9, 'description' => 'A wide 28 cm serving bowl in sage celadon.'],
                    ['slug' => 'stacking-cups-set-of-3', 'name' => 'Stacking cups, set of 3', 'art' => 'cups-stack', 'price_minor' => 165000, 'stock_quantity' => 0, 'description' => 'Three 180 ml cups in ink, sage and sand that nest into one another.'],
                ],
            ],
            [
                'slug' => 'maison-lune', 'name' => 'Maison Lune', 'type' => 'ecommerce', 'template' => 'ecommerce-editorial-boutique',
                'items' => [
                    ['slug' => 'plum-table-runner', 'name' => 'Plum table runner', 'art' => 'cloth-fold', 'price_minor' => 285000, 'stock_quantity' => 12, 'description' => 'A 2 m cotton runner, block printed in plum and folded by hand.'],
                    ['slug' => 'diptych-notebook', 'name' => 'Diptych notebook', 'art' => 'paper-diptych', 'price_minor' => 95000, 'stock_quantity' => 30, 'description' => 'A 96-page notebook with a letterpress cover in two colours.'],
                    ['slug' => 'sand-napkins-set-of-4', 'name' => 'Sand napkins, set of 4', 'art' => 'vase-sand', 'price_minor' => 160000, 'stock_quantity' => 3, 'description' => 'Four cotton napkins in a washed sand tone.'],
                ],
            ],
            [
                'slug' => 'northline', 'name' => 'Northline Studio', 'type' => 'dynamic_website', 'template' => 'dynamic-business-professional',
                'items' => [
                    ['slug' => 'courtyard-house-whitefield', 'title' => 'Courtyard house, Whitefield', 'art' => 'studio-window', 'summary' => 'A four-bedroom family home built around a shaded central courtyard.', 'body' => "The clients wanted a house that stays cool without air conditioning for most of the year.\n\nWe set the rooms around a courtyard with a deep overhang, so every room gets light from two sides and air moves through the house in the afternoon."],
                    ['slug' => 'print-studio-office', 'title' => 'Office for a print studio', 'art' => 'paper-diptych', 'summary' => 'A 2,400 sq ft office with a press room, a quiet studio and a shared kitchen.', 'body' => 'The brief was a workplace where noisy presses and quiet design work could sit together. A glazed partition and a planted buffer keep the two apart.'],
                ],
            ],
            [
                'slug' => 'ishaan', 'name' => 'Ishaan Verma', 'type' => 'dynamic_website', 'template' => 'dynamic-creative-portfolio',
                'items' => [
                    ['slug' => 'monsoon-festival-posters', 'title' => 'Monsoon festival posters', 'art' => 'poster-type', 'summary' => 'A series of six posters and the lettering for a music festival in Goa.', 'body' => 'Six posters, one for each night, drawn around a single sun motif that changes colour with the weather forecast for that day.'],
                    ['slug' => 'paper-house-book-cover', 'title' => 'Paper House, book cover', 'art' => 'paper-diptych', 'summary' => 'Cover illustration and title lettering for a debut novel.', 'body' => 'The cover splits into two rooms, one for each of the sisters the novel follows.'],
                    ['slug' => 'tea-shop-lettering', 'title' => 'Lettering for a tea shop', 'art' => 'cups-stack', 'summary' => 'Shop sign, menu and cup lettering for a tea room in Hauz Khas.', 'body' => 'A custom script for the sign, cut in brass, with a matching menu face.'],
                ],
            ],
        ];
    }
}
