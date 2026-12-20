<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\SiteCategory;
use App\Models\Tenant\SiteCollection;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SiteProductImage;
use App\Models\Tenant\SiteProductOption;
use App\Models\Tenant\SiteProductVariant;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Services\SitePageService;
use App\Site\Catalogue\ListingSource;
use App\Site\Catalogue\ProductListing;
use App\Site\Sections\Registry;
use App\Site\SiteRenderContextFactory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * The store catalogue on the live site (design/notes/STORE.md §2–3): category pages by full path
 * with everything below them, filters with counts, sort and pages, search, collections in the
 * owner's order, the product page's variant data, catalogue links and the header mega menu, the
 * catalogue sections, and that nothing hidden, unpublished or another store's ever shows.
 * Runs against a disposable PostgreSQL schema (set PROVISIONING_TEST_DATABASE).
 */
class StorefrontCatalogueTest extends TestCase
{
    private array $schemas = [];
    private User $owner;
    private Tenant $store;
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $this->assertSame($database, DB::scalar('select current_database()'));
        $schema = 'catalogue_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        config()->set('session.driver', 'database');
        // Laravel sweeps old sessions on 2 requests in 100; that extra query would upset the query counts here.
        config()->set('session.lottery', [0, 100]);
        // Pages render with the real views; built assets are not needed for that.
        $this->withoutVite();

        $this->owner = User::factory()->create([
            'role' => 'admin', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'postal_code' => '411001',
        ]);
        $this->store = $this->publishedStore('kora-cat', 'Kora Catalogue');
        $this->base = 'http://'.$this->store->platform_host;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->schemas) {
                tenancy()->end();
                foreach (array_reverse($this->schemas) as $schema) {
                    DB::statement('drop schema if exists '.$schema.' cascade');
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_category_paths_resolve_with_everything_below_them_and_hidden_branches_are_404(): void
    {
        $cloth = $this->category('Cloth', null, ['tagline' => 'Block-printed by hand.']);
        $wear = $this->category('Wear', $cloth);
        $kurtas = $this->category('Kurtas', $wear);
        $linen = $this->category('Table linen', $cloth);
        $paper = $this->category('Paper');
        $hidden = $this->category('Archive', null, ['visible' => false]);
        $secret = $this->category('Old prints', $hidden);
        $quiet = $this->category('Quiet', $cloth, ['visible' => false]);

        $this->product('Straight kurta', 285000, ['categories' => [$kurtas->id => true]]);
        $this->product('Madder napkins', 145000, ['categories' => [$linen->id => true]]);
        $this->product('Rag notebook', 78000, ['categories' => [$paper->id => true]]);
        $this->product('Private sample', 50000, ['status' => 'draft', 'categories' => [$kurtas->id => true]]);
        $this->product('Archived print', 90000, ['categories' => [$secret->id => true]]);
        $this->product('Quiet runner', 120000, ['categories' => [$quiet->id => true]]);

        $page = $this->get($this->base.'/shop/cloth')->assertOk()
            ->assertSee('Straight kurta')->assertSee('Madder napkins')->assertSee('Block-printed by hand.')
            ->assertDontSee('Rag notebook')->assertDontSee('Private sample')->assertDontSee('Quiet runner')
            // Its sub-categories as chips; the hidden one is left out.
            ->assertSee('href="/shop/cloth/wear"', false)->assertSee('href="/shop/cloth/table-linen"', false)
            ->assertDontSee('/shop/cloth/quiet', false)
            ->assertSee('2 products');
        $this->assertSame(2, substr_count($page->getContent(), '<article class="sf-card">'));

        $this->get($this->base.'/shop/cloth/wear/kurtas')->assertOk()
            ->assertSee('Straight kurta')->assertDontSee('Madder napkins')
            ->assertSeeInOrder(['href="/shop"', 'href="/shop/cloth"', 'href="/shop/cloth/wear"', 'aria-current="page">Kurtas'], false);
        $this->get($this->base.'/shop')->assertOk()->assertSee('Rag notebook')->assertSee('Straight kurta')->assertDontSee('Private sample');

        foreach (['/shop/cloth/kurtas', '/shop/archive', '/shop/archive/old-prints', '/shop/cloth/quiet', '/shop/nothing-here'] as $missing) {
            $this->get($this->base.$missing)->assertNotFound()->assertSee('Kora Catalogue');
        }
        // A product in a hidden branch is still for sale at its own address, without that branch in its breadcrumbs.
        $this->get($this->base.'/products/archived-print')->assertOk()->assertDontSee('/shop/archive', false);
        $this->get($this->base.'/products/private-sample')->assertNotFound();
        // Catalogue pages never exist on the central host.
        $this->get('http://127.0.0.1/shop')->assertNotFound();
    }

    public function test_filters_counts_sort_and_pages_match_one_variant(): void
    {
        $bowls = $this->category('Bowls');
        // 26 bowls: odd numbers in Sage, even in Ink, each in sizes S and M (M costs ₹50 more).
        for ($i = 1; $i <= 26; $i++) {
            $glaze = $i % 2 ? 'Sage' : 'Ink';
            $this->product(sprintf('Bowl %02d', $i), (100 + $i) * 100, [
                'categories' => [$bowls->id => true],
                'options' => ['Glaze' => [['label' => 'Sage', 'swatch' => '#8fa88a'], ['label' => 'Ink', 'swatch' => '#2e3a5c']], 'Size' => [['label' => 'S'], ['label' => 'M']]],
                'variants' => [
                    ['values' => ['Glaze' => $glaze, 'Size' => 'S'], 'stock' => $glaze === 'Sage' ? 3 : 0],
                    ['values' => ['Glaze' => $glaze, 'Size' => 'M'], 'stock' => $glaze === 'Sage' ? ($i <= 10 ? 0 : 2) : 4, 'price' => (150 + $i) * 100],
                ],
            ]);
        }
        $run = fn (array $query) => $this->inTenant(fn () => app(ProductListing::class)->run(ListingSource::category($bowls->id, [$bowls->id]), $query, '/shop/bowls'));

        $all = $run([]);
        $this->assertSame(26, $all['total']);
        $this->assertSame(24, $all['products']->count());
        $this->assertSame('/shop/bowls?page=2', $all['next_url']);
        $this->assertSame(['Glaze', 'Size'], array_column($all['facets'], 'name'));
        $this->assertTrue($all['facets'][0]['swatch']);
        $this->assertSame(['Sage' => 13, 'Ink' => 13], array_column($all['facets'][0]['values'], 'count', 'label'));
        $this->assertSame(['min' => 101, 'max' => 176], array_intersect_key($all['price'], ['min' => 1, 'max' => 1]));
        $this->assertSame(26, $all['in_stock']['count']);

        // Each option's counts apply the other filters, not its own.
        $ink = $run(['o' => ['Glaze' => ['Ink']]]);
        $this->assertSame(13, $ink['total']);
        $this->assertSame(['Sage' => 13, 'Ink' => 13], array_column($ink['facets'][0]['values'], 'count', 'label'));
        $this->assertSame(['S' => 13, 'M' => 13], array_column($ink['facets'][1]['values'], 'count', 'label'));
        $this->assertSame([['label' => 'Ink', 'name' => 'Glaze', 'url' => '/shop/bowls']], $ink['chips']);

        // Glaze, size and stock must hold for the same variant: no Ink S is in stock.
        $this->assertSame(0, $run(['o' => ['Glaze' => ['Ink'], 'Size' => ['S']], 'in_stock' => '1'])['total']);
        $this->assertSame(13, $run(['o' => ['Glaze' => ['Ink']], 'in_stock' => '1'])['total']);
        $this->assertSame(21, $run(['o' => ['Size' => ['M']], 'in_stock' => '1'])['total']);
        // Prices in whole rupees against each variant's own price.
        $this->assertSame(6, $run(['min' => '110', 'max' => '115'])['total']);
        $this->assertSame(7, $run(['min' => '170'])['total']);
        $this->assertSame(5, $run(['max' => '105'])['total']);

        $low = $run(['sort' => 'price_low']);
        $this->assertSame('Bowl 01', $low['products']->first()->name);
        $this->assertSame('Bowl 26', $run(['sort' => 'price_high'])['products']->first()->name);
        $page2 = $run(['page' => '2', 'sort' => 'name']);
        $this->assertSame(['Bowl 25', 'Bowl 26'], $page2['products']->pluck('name')->all());
        $this->assertSame('/shop/bowls?sort=name', $page2['prev_url']);

        // Over HTTP: filters, chips, counts, load more and pages.
        $this->get($this->base.'/shop/bowls')->assertOk()
            ->assertSee('Showing 24 of 26 products')->assertSee('href="/shop/bowls?page=2" data-cat-more', false)
            ->assertSee('name="o[Glaze][]" value="Ink"', false)->assertSee('style="--sw:#2e3a5c"', false)
            ->assertSee('aria-label="13 products">13</span>', false)
            ->assertDontSee('noindex', false);
        $this->get($this->base.'/shop/bowls?page=2')->assertOk()->assertSee('Showing 25 to 26 of 26 products')
            ->assertSee('Bowl 02')->assertSee('noindex,follow', false);
        $this->get($this->base.'/shop/bowls?o[Glaze][]=Ink&in_stock=1&sort=price_low')->assertOk()
            ->assertSee('13 products')->assertSee('Bowl 02')->assertDontSee('Bowl 01')
            ->assertSeeInOrder(['Bowl 02', 'Bowl 04', 'Bowl 06'])
            ->assertSee('<span class="badge" aria-label="2 in use">2</span>', false)
            ->assertSee('value="Ink" checked', false)->assertSee('Clear all');
        $this->get($this->base.'/shop/bowls?o[Glaze][]=Ink&o[Size][]=S&in_stock=1')->assertOk()
            ->assertSee('Nothing matches these filters')->assertSee('href="/shop/bowls"', false);
        // No query per product: 24 cards cost what 2 cards cost.
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $queries = 0;
        $this->get($this->base.'/shop/bowls')->assertOk();
        $full = $queries;
        $queries = 0;
        $this->get($this->base.'/shop/bowls?page=2')->assertOk();
        $this->assertSame($full, $queries);
        $this->assertLessThan(40, $full);
        // Rubbish in the query is ignored, never an error.
        $this->get($this->base.'/shop/bowls?min=abc&max[]=1&o=7&sort=drop&page=-4')->assertOk()->assertSee('26 products');
    }

    public function test_search_matches_names_descriptions_tags_categories_options_and_skus(): void
    {
        $linen = $this->category('Table linen');
        $hidden = $this->category('Secret drawer', null, ['visible' => false]);
        $this->product('Madder napkins', 145000, ['short' => 'Hand-hemmed cotton.', 'tags' => ['gift', 'kitchen'], 'categories' => [$linen->id => true]]);
        $this->product('Moon print', 120000, ['options' => ['Colour' => [['label' => 'Indigo', 'swatch' => '#2e3a5c']]], 'variants' => [['values' => ['Colour' => 'Indigo'], 'stock' => 2, 'sku' => 'ML-MOON-IND']]]);
        $this->product('Rag notebook', 78000, ['short' => 'Deckled edges, 50% cotton.', 'categories' => [$hidden->id => true]]);
        $this->product('Draft tablecloth', 99000, ['status' => 'draft', 'short' => 'Hand-hemmed too.']);

        $find = fn (string $q) => $this->get($this->base.'/search?q='.urlencode($q))->assertOk();
        $find('napkins')->assertSee('Results for “napkins”', false)->assertSee('1 product matches “napkins”', false)->assertSee('Madder napkins');
        $find('HAND-HEMMED')->assertSee('Madder napkins')->assertDontSee('Draft tablecloth');
        $find('gift')->assertSee('Madder napkins')->assertDontSee('Moon print');
        $find('table linen')->assertSee('Madder napkins');
        $find('indigo')->assertSee('Moon print')->assertDontSee('Madder napkins');
        $find('ml-moon')->assertSee('Moon print');
        // Every word must match; a hidden category's name never does; wildcards are literal.
        $find('madder moon')->assertSee('Nothing matches “madder moon”', false)->assertSee('Try fewer or different words');
        $find('secret')->assertSee('Nothing matches “secret”', false);
        $find('50%')->assertSee('Rag notebook');
        $find('_')->assertSee('Nothing matches “_”', false);
        $this->get($this->base.'/search')->assertOk()->assertSee('Search the shop')->assertSee('Table linen')->assertSee('noindex,follow', false);
    }

    public function test_collections_keep_the_owners_order_and_drafts_never_show(): void
    {
        $a = $this->product('Alpha jug', 100000);
        $b = $this->product('Beta cup', 110000);
        $c = $this->product('Gamma plate', 120000);
        $d = $this->product('Delta draft', 130000, ['status' => 'draft']);
        $this->collection('Wedding edit', [$c->id, $a->id, $d->id, $b->id], 'published', 'For the big day.');
        $this->collection('Next season', [$a->id], 'draft');

        $this->get($this->base.'/collections/wedding-edit')->assertOk()
            ->assertSee('Wedding edit')->assertSee('For the big day.')
            ->assertSeeInOrder(['Gamma plate', 'Alpha jug', 'Beta cup'])->assertDontSee('Delta draft')
            ->assertSee('<option value="featured" selected>Our pick</option>', false);
        $this->get($this->base.'/collections/wedding-edit?sort=name')->assertOk()->assertSeeInOrder(['Alpha jug', 'Beta cup', 'Gamma plate']);
        $this->get($this->base.'/collections/next-season')->assertNotFound();
        $this->get($this->base.'/collections/nope')->assertNotFound();
    }

    public function test_product_page_variant_data_preselect_gallery_details_and_related(): void
    {
        $tableware = $this->category('Tableware');
        $bowlsCat = $this->category('Bowls', $tableware);
        $other = $this->category('Gifts');
        [$m1, $m2, $m3] = [$this->media('bowl-side'), $this->media('bowl-top'), $this->media('bowl-ink')];
        $bowl = $this->product('Sage serving bowl', 240000, [
            'short' => 'A wide, shallow bowl.',
            'compare_at' => 280000,
            'tags' => ['serving'],
            'details' => [['label' => 'Material', 'value' => 'Stoneware'], ['label' => 'Care', 'value' => 'Dishwasher safe'], ['label' => '', 'value' => 'dropped']],
            'categories' => [$other->id => false, $bowlsCat->id => true],
            'images' => [$m1, $m2],
            'options' => ['Glaze' => [['label' => 'Sage', 'swatch' => '#8fa88a'], ['label' => 'Ink', 'swatch' => '#2e3a5c'], ['label' => 'Unused', 'swatch' => '#000000']], 'Size' => [['label' => 'Small'], ['label' => 'Large']]],
            'variants' => [
                ['values' => ['Glaze' => 'Sage', 'Size' => 'Small'], 'stock' => 3, 'sku' => 'KR-SAGE-S'],
                ['values' => ['Glaze' => 'Sage', 'Size' => 'Large'], 'stock' => 0, 'price' => 290000, 'sku' => 'KR-SAGE-L'],
                ['values' => ['Glaze' => 'Ink', 'Size' => 'Small'], 'stock' => 9, 'media' => $m3],
                ['values' => ['Glaze' => 'Ink', 'Size' => 'Large'], 'stock' => 4, 'active' => false],
            ],
        ]);
        $this->product('Ink pasta bowl', 125000, ['categories' => [$bowlsCat->id => true]]);
        $this->product('Serving platter', 265000, ['tags' => ['serving']]);
        $this->product('Unrelated mug', 89000);
        $lonely = $this->product('Plain mug', 89000, ['stock' => 3]);

        $html = $this->get($this->base.'/products/sage-serving-bowl')->assertOk()
            ->assertSee('₹2,400 – ₹2,900')->assertSee('Choose a glaze and size to see availability')
            ->assertSee('A wide, shallow bowl.')->assertSee('<dt>Material</dt><dd>Stoneware</dd>', false)->assertDontSee('dropped')
            ->assertSeeInOrder(['href="/shop"', 'href="/shop/tableware"', 'href="/shop/tableware/bowls"', 'Sage serving bowl'], false)
            ->assertSee('Back to Bowls')
            ->assertSee('name="product_id" value="'.$bowl->id.'"', false)->assertSee('name="variant_id"', false)->assertSee('name="quantity"', false)
            ->assertSee('/cart/add">', false)
            ->assertSee('You may also like')->assertSeeInOrder(['Ink pasta bowl', 'Serving platter'])->assertDontSee('Unrelated mug')
            ->getContent();
        $data = $this->variantJson($html);
        $this->assertSame($bowl->id, $data['product_id']);
        $this->assertNull($data['selected']);
        $this->assertSame(['Glaze', 'Size'], array_column($data['options'], 'name'));
        // Values no variant carries are not offered; inactive variants are not sold.
        $this->assertSame(['Sage', 'Ink'], array_column($data['options'][0]['values'], 'label'));
        $this->assertSame('#2e3a5c', $data['options'][0]['values'][1]['swatch']);
        $this->assertCount(3, $data['variants']);
        $sageLarge = collect($data['variants'])->firstWhere('sku', 'KR-SAGE-L');
        $this->assertEquals(['Glaze' => 'Sage', 'Size' => 'Large'], $sageLarge['option_values']);
        $this->assertSame([290000, '₹2,900', null, 0, 0, 'out', 'Sold out'], [$sageLarge['price'], $sageLarge['price_label'], $sageLarge['compare_at'], $sageLarge['off'], $sageLarge['stock'], $sageLarge['stock_state'], $sageLarge['stock_label']]);
        $sageSmall = collect($data['variants'])->firstWhere('sku', 'KR-SAGE-S');
        $this->assertSame([240000, 280000, '₹2,800', 14, 3, 'Only 3 left'], [$sageSmall['price'], $sageSmall['compare_at'], $sageSmall['compare_at_label'], $sageSmall['off'], $sageSmall['stock'], $sageSmall['stock_label']]);
        // The gallery: the product's pictures in order, then the variant's own picture.
        $inkSmall = collect($data['variants'])->firstWhere('option_values', ['Glaze' => 'Ink', 'Size' => 'Small']);
        $this->assertSame([$m3->id, 2], [$inkSmall['media_id'], $inkSmall['media_index']]);
        $this->assertNull($sageSmall['media_index']);
        $this->assertSame(3, substr_count($html, 'data-cat-slide'));

        // ?variant= preselects: its price, MRP and stock, and the sold-out size is disabled.
        $this->get($this->base.'/products/sage-serving-bowl?variant='.$sageSmall['id'])->assertOk()
            ->assertSee('data-cat-price>₹2,400</span>', false)->assertSee('MRP ₹2,800')->assertSee('14% off')
            ->assertSee('Only 3 left')->assertSee('value="Sage" checked', false)->assertSee('value="Large"  disabled', false)
            ->assertSee('<option value="'.$sageSmall['id'].'" selected', false)->assertSee('KR-SAGE-S');
        $this->assertSame($sageSmall['id'], $this->variantJson($this->get($this->base.'/products/sage-serving-bowl?variant='.$sageSmall['id'])->getContent())['selected']);
        // Another product's variant, or rubbish, selects nothing.
        $foreign = $this->inTenant(fn () => SiteProductVariant::query()->where('product_id', $lonely->id)->value('id'));
        $this->assertNull($this->variantJson($this->get($this->base.'/products/sage-serving-bowl?variant='.$foreign)->getContent())['selected']);
        $this->get($this->base.'/products/sage-serving-bowl?variant=abc')->assertOk();

        // A product without options buys its one variant.
        $plain = $this->get($this->base.'/products/plain-mug')->assertOk()->assertSee('Only 3 left')->getContent();
        $default = $this->inTenant(fn () => SiteProductVariant::query()->where('product_id', $lonely->id)->sole());
        $this->assertStringContainsString('<input type="hidden" name="variant_id" value="'.$default->id.'">', $plain);
        $this->assertSame([], $this->variantJson($plain)['options']);
        $this->assertSame($default->id, $this->variantJson($plain)['selected']);
    }

    public function test_catalogue_links_mega_menu_and_sections(): void
    {
        $cloth = $this->category('Cloth', null, ['tagline' => 'Printed by hand in Sanganer.']);
        $linen = $this->category('Table linen', $cloth);
        $napkins = $this->category('Napkins', $linen);
        $wear = $this->category('Wear', $cloth);
        $this->category('Kept out', $cloth, ['show_in_menu' => false]);
        $hidden = $this->category('Hidden', null, ['visible' => false]);
        $paper = $this->category('Paper', null, ['featured' => true]);
        $napkin = $this->product('Madder napkins', 145000, ['categories' => [$napkins->id => true]]);
        $kurta = $this->product('Straight kurta', 285000, ['categories' => [$wear->id => true]]);
        $this->product('Rag notebook', 78000, ['categories' => [$paper->id => true]]);
        $draft = $this->product('Draft scarf', 50000, ['status' => 'draft']);
        $edit = $this->collection('Wedding edit', [$kurta->id, $napkin->id]);
        $next = $this->collection('Next season', [$kurta->id], 'draft');

        $this->actingAs($this->owner);
        $editor = 'http://127.0.0.1/sites/'.$this->store->id.'/editor';
        $state = $this->getJson($editor.'/state')->assertOk();
        $this->assertSame('Cloth › Table linen › Napkins', collect($state->json('categories'))->firstWhere('id', $napkins->id)['label']);
        $this->assertFalse(collect($state->json('categories'))->firstWhere('id', $hidden->id)['visible']);
        $this->assertSame(['Next season', 'Wedding edit'], collect($state->json('collections'))->pluck('name')->sort()->values()->all());

        $link = fn (string $kind, ?int $id) => ['kind' => $kind, 'id' => $id];
        $menus = ['header' => [
            ['label' => 'Cloth', 'link' => $link('category', $cloth->id)],
            ['label' => 'Wedding', 'link' => $link('collection', $edit->id)],
            ['label' => 'Kurta', 'link' => $link('product', $kurta->id)],
            ['label' => 'Hidden', 'link' => $link('category', $hidden->id)],
            ['label' => 'Soon', 'link' => $link('collection', $next->id)],
            ['label' => 'Draft', 'link' => $link('product', $draft->id)],
        ], 'footer' => [['label' => 'Paper', 'link' => $link('category', $paper->id)]]];
        $saved = $this->putJson($editor.'/theme', ['menus' => $menus])->assertOk();
        $this->assertEquals(['kind' => 'category', 'page' => null, 'url' => null, 'id' => $cloth->id], $saved->json('theme.menus.header.0.link'));
        $this->putJson($editor.'/theme', ['menus' => ['header' => [['label' => 'No id', 'link' => ['kind' => 'category']]]]])
            ->assertStatus(422)->assertJsonValidationErrors('menus.header.0.link');

        $home = $this->inTenant(fn () => SitePage::query()->where('kind', 'home')->sole());
        $registry = app(Registry::class);
        $tiles = $registry->make('category-tiles');
        $tiles['settings'] = ['heading' => 'Shop by category', 'source' => 'chosen', 'categories' => [$paper->id, $hidden->id, $cloth->id, 'x', -3], 'show_children' => true];
        $tabs = $registry->make('product-tabs');
        $tabs['settings']['heading'] = 'New in';
        $row = $registry->make('collection-row');
        $row['settings']['collection'] = $edit->id;
        $products = $registry->make('featured-products');
        $products['settings'] = ['heading' => 'All the cloth', 'source' => 'category', 'category' => $cloth->id, 'limit' => 2];
        $hero = $registry->make('hero');
        $hero['settings']['button_link'] = $link('collection', $edit->id);
        $pageUrl = $editor.'/pages/'.$home->id;
        $stored = $this->putJson($pageUrl, ['sections' => [$hero, $tiles, $tabs, $row, $products]])->assertOk();
        $sections = $this->getJson($pageUrl)->json('sections');
        $this->assertSame([$paper->id, $hidden->id, $cloth->id], $sections[1]['settings']['categories']);
        $this->assertSame($cloth->id, $sections[4]['settings']['category']);
        $badLink = $hero;
        $badLink['settings']['button_link'] = $link('product', 0);
        $this->putJson($pageUrl, ['sections' => [$badLink]])->assertStatus(422)->assertJsonValidationErrors('sections.0.settings.button_link');
        $this->postJson($editor.'/publish')->assertOk();

        $html = $this->get($this->base.'/')->assertOk()
            // Catalogue links resolve; hidden, draft and unpublished targets drop out of the menu.
            ->assertSee('href="/shop/cloth"', false)->assertSee('href="/collections/wedding-edit"', false)->assertSee('href="/products/straight-kurta"', false)
            ->assertDontSee('>Hidden</a>', false)->assertDontSee('>Soon</a>', false)->assertDontSee('>Draft</a>', false)
            ->assertSee('href="/shop/paper"', false)
            // The mega menu: sub-categories as columns, their children as links, the tagline.
            ->assertSee('class="cat-mega" id="sf-sub-0"', false)
            ->assertSeeInOrder(['cat-mega__head" href="/shop/cloth/table-linen"', 'href="/shop/cloth/table-linen/napkins"', 'cat-mega__head" href="/shop/cloth/wear"'], false)
            ->assertDontSee('/shop/cloth/kept-out', false)->assertSee('All cloth')->assertSee('Printed by hand in Sanganer.')
            ->assertSee('<details class="cat-acc">', false)->assertSee('All table linen')
            ->getContent();
        // Sections: chosen tiles (hidden left out), tabs by top-level category, the collection in order, a category's products.
        $this->assertMatchesRegularExpression('#cat-tile.*?/shop/paper.*?cat-tile.*?/shop/cloth#s', $html);
        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('See all of Cloth', $html);
        $this->assertMatchesRegularExpression('#See the collection.*?Straight kurta.*?Madder napkins#s', $html);
        $this->assertStringContainsString('All the cloth', $html);
        $this->assertStringNotContainsString('Draft scarf', $html);

        // Websites cannot link into a catalogue.
        $site = $this->publishedSite('north-cat', 'North Catalogue', 'dynamic_website');
        $this->putJson('http://127.0.0.1/sites/'.$site->id.'/editor/theme', ['menus' => ['header' => [['label' => 'Shop', 'link' => $link('category', 1)]]]])
            ->assertStatus(422)->assertJsonValidationErrors('menus.header.0.link');
    }

    public function test_store_addresses_open_the_live_store_from_a_preview_and_stay_inside_a_template_demo(): void
    {
        $cloth = $this->category('Cloth');
        $this->product('Madder napkins', 145000, ['categories' => [$cloth->id => true]]);
        $live = 'http://'.$this->store->platform_host;

        // The live site keeps them as they are (the preset's Shop menu and search icon).
        $this->get($this->base.'/')->assertOk()
            ->assertSee('href="/shop"', false)->assertSee('href="/search" aria-label="Search products"', false)
            ->assertSee('href="/products/madder-napkins"', false);

        // The owner's draft preview on the central host opens the store's real address.
        $this->actingAs($this->owner);
        $this->putJson('http://127.0.0.1/sites/'.$this->store->id.'/editor/theme', ['menus' => ['header' => [
            ['label' => 'Shop', 'link' => ['kind' => 'url', 'url' => '/shop']],
            ['label' => 'Cloth', 'link' => ['kind' => 'category', 'id' => $cloth->id]],
            ['label' => 'Write to us', 'link' => ['kind' => 'url', 'url' => 'mailto:hello@example.test']],
        ]]])->assertOk();
        $this->get('http://127.0.0.1/sites/'.$this->store->id.'/preview')->assertOk()
            ->assertSee('href="'.$live.'/shop"', false)->assertSee('href="'.$live.'/shop/cloth"', false)
            ->assertSee('href="'.$live.'/search" aria-label="Search products"', false)
            ->assertSee('href="'.$live.'/products/madder-napkins"', false)
            ->assertSee('href="mailto:hello@example.test"', false)
            ->assertDontSee('href="/shop', false)->assertDontSee('href="/products/', false);

        // A template demo has no store: /shop and /search open the demo home's products; nothing 404s.
        $demo = '/templates/ecommerce-modern-store/preview';
        $this->get('http://127.0.0.1'.$demo)->assertOk()
            ->assertSee('href="'.$demo.'#shop"', false)
            ->assertDontSee('href="/shop', false)->assertDontSee('href="/search', false)->assertDontSee('href="/products/', false);

        $site = new Tenant;
        $site->site_type = 'ecommerce';
        $site->platform_host = 'demo.localhost';
        $site->store_name = 'Demo';
        $ctx = app(SiteRenderContextFactory::class)->forDemo($site, ['template_key' => 'ecommerce-modern-store', '_home' => '/t/preview']);
        $href = fn (string $url) => $ctx->href(['kind' => 'url', 'page' => null, 'url' => $url]);
        $this->assertSame(['/t/preview#shop', '/t/preview#shop', '/t/preview#shop'], [$href('/shop'), $href('/search?q=mug'), $href('/shop/')]);
        $this->assertSame(['/t/preview', '/t/preview#about'], [$href('/'), $href('/#about')]);
        $this->assertSame([null, null, null, null], [$href('/shop/cloth'), $href('/collections/wedding-edit'), $href('/products/mug'), $href('/cart')]);
        $this->assertSame(['#about', 'https://example.test/x', 'mailto:a@example.test'], [$href('#about'), $href('https://example.test/x'), $href('mailto:a@example.test')]);
        $this->assertNull($ctx->href(['kind' => 'category', 'id' => $cloth->id]));
    }

    public function test_two_stores_never_see_each_others_catalogue(): void
    {
        $mine = $this->category('Cloth');
        $this->product('Kora napkins', 145000, ['categories' => [$mine->id => true]]);
        $this->collection('Wedding edit', [], 'published');

        $other = $this->publishedStore('lune-cat', 'Lune Catalogue');
        $theirs = $this->inTenant(fn () => SiteCategory::query()->create(['name' => 'Cloth', 'slug' => 'cloth']), $other);
        $this->inTenant(function () use ($theirs): void {
            $p = SiteProduct::query()->create(['slug' => 'lune-throw', 'name' => 'Lune throw', 'description' => 'A throw.', 'price_minor' => 480000, 'stock_quantity' => 2, 'status' => 'published']);
            SiteProductVariant::query()->create(['product_id' => $p->id, 'stock_quantity' => 2]);
            DB::connection('tenant')->table('site_category_product')->insert(['category_id' => $theirs->id, 'product_id' => $p->id, 'is_primary' => true]);
        }, $other);
        $otherBase = 'http://'.$other->platform_host;

        $this->get($this->base.'/shop/cloth')->assertOk()->assertSee('Kora napkins')->assertDontSee('Lune throw');
        $this->get($otherBase.'/shop/cloth')->assertOk()->assertSee('Lune throw')->assertDontSee('Kora napkins');
        $this->get($this->base.'/search?q=throw')->assertOk()->assertDontSee('Lune throw');
        $this->get($otherBase.'/search?q=napkins')->assertOk()->assertDontSee('Kora napkins');
        $this->get($otherBase.'/products/kora-napkins')->assertNotFound();
        $this->get($otherBase.'/collections/wedding-edit')->assertNotFound();
        $this->get($this->base.'/collections/wedding-edit')->assertOk()->assertSee('Nothing in Wedding edit yet');
    }

    public function test_an_unpublished_store_shows_no_catalogue(): void
    {
        $draft = $this->provisionedStore('quiet-cat', 'Quiet Catalogue');
        $this->inTenant(fn () => SiteCategory::query()->create(['name' => 'Cloth', 'slug' => 'cloth']), $draft);
        $base = 'http://'.$draft->platform_host;
        foreach (['/shop', '/shop/cloth', '/search?q=a', '/collections/any'] as $path) {
            $this->get($base.$path)->assertNotFound();
        }
    }

    /** @return array<string, mixed> */
    private function variantJson(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" data-cat-json>(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function category(string $name, ?SiteCategory $parent = null, array $attributes = []): SiteCategory
    {
        return $this->inTenant(fn () => SiteCategory::query()->create($attributes + [
            'parent_id' => $parent?->id, 'name' => $name, 'slug' => Str::slug($name), 'depth' => $parent ? $parent->depth + 1 : 0,
        ]));
    }

    private function media(string $name): SiteMedia
    {
        return $this->inTenant(fn () => SiteMedia::query()->create([
            'path' => 'sites/test/media/'.$name.'-800.webp', 'widths' => ['400' => 'sites/test/media/'.$name.'-400.webp', '800' => 'sites/test/media/'.$name.'-800.webp'],
            'width' => 800, 'height' => 800, 'bytes' => 1000, 'mime' => 'image/webp', 'alt' => '',
        ]));
    }

    /**
     * A product with its variants (one Default variant unless `variants` are given), options,
     * pictures and categories ([category id => is primary]). Stock is the active variants' total.
     */
    private function product(string $name, int $priceMinor, array $o = [], ?Tenant $site = null): SiteProduct
    {
        return $this->inTenant(function () use ($name, $priceMinor, $o): SiteProduct {
            $product = SiteProduct::query()->create([
                'slug' => Str::slug($name), 'name' => $name, 'description' => $name.' made in small batches.',
                'short_description' => $o['short'] ?? '', 'price_minor' => $priceMinor, 'compare_at_minor' => $o['compare_at'] ?? null,
                'stock_quantity' => 0, 'status' => $o['status'] ?? 'published', 'tags' => $o['tags'] ?? [], 'details' => $o['details'] ?? [],
                'featured' => $o['featured'] ?? false,
            ]);
            $position = 0;
            foreach ($o['options'] ?? [] as $optionName => $values) {
                SiteProductOption::query()->create(['product_id' => $product->id, 'name' => $optionName, 'position' => $position++, 'values' => $values]);
            }
            $variants = $o['variants'] ?? [['values' => [], 'stock' => $o['stock'] ?? 5]];
            $total = 0;
            foreach ($variants as $i => $v) {
                $active = $v['active'] ?? true;
                SiteProductVariant::query()->create([
                    'product_id' => $product->id, 'sku' => $v['sku'] ?? null,
                    'title' => $v['values'] === [] ? 'Default' : implode(' / ', $v['values']),
                    'option_values' => $v['values'] === [] ? new \stdClass : $v['values'],
                    'price_minor' => $v['price'] ?? null, 'stock_quantity' => $v['stock'], 'is_active' => $active,
                    'media_id' => isset($v['media']) ? $v['media']->id : null, 'position' => $i,
                ]);
                $total += $active ? $v['stock'] : 0;
            }
            $product->update(['stock_quantity' => $total]);
            foreach ($o['images'] ?? [] as $i => $media) {
                SiteProductImage::query()->create(['product_id' => $product->id, 'media_id' => $media->id, 'sort_order' => $i]);
            }
            foreach ($o['categories'] ?? [] as $categoryId => $primary) {
                DB::connection('tenant')->table('site_category_product')->insert(['category_id' => $categoryId, 'product_id' => $product->id, 'is_primary' => $primary]);
            }

            return $product;
        }, $site);
    }

    /** @param list<int> $productIds in the owner's order */
    private function collection(string $name, array $productIds, string $status = 'published', string $description = ''): SiteCollection
    {
        return $this->inTenant(function () use ($name, $productIds, $status, $description): SiteCollection {
            $collection = SiteCollection::query()->create(['name' => $name, 'slug' => Str::slug($name), 'status' => $status, 'description' => $description]);
            foreach ($productIds as $i => $id) {
                DB::connection('tenant')->table('site_collection_product')->insert(['collection_id' => $collection->id, 'product_id' => $id, 'sort_order' => $i]);
            }

            return $collection;
        });
    }

    private function inTenant(callable $callback, ?Tenant $site = null): mixed
    {
        tenancy()->initialize($site ?? $this->store);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    private function provisionedStore(string $slug, string $name, string $type = 'ecommerce'): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => $name, 'domain' => $slug, 'schema_name' => 'public', 'owner_id' => 0,
        ], $type);
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();

        return $tenant->refresh();
    }

    private function publishedStore(string $slug, string $name): Tenant
    {
        return $this->publishedSite($slug, $name, 'ecommerce');
    }

    private function publishedSite(string $slug, string $name, string $type): Tenant
    {
        $tenant = $this->provisionedStore($slug, $name, $type);
        app(SitePageService::class)->publish($this->owner, $tenant);

        return $tenant;
    }
}
