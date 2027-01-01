<?php

namespace Tests\Feature;

use App\Models\SiteProduct;
use App\Models\Tenant;
use App\Models\Tenant\SiteCategory;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SiteProductVariant;
use App\Models\User;
use App\Support\VariantPlanner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Catalogue admin: the category tree rules, collections in the owner's order, products with
 * options and variants (generation, carry-over, stock totals, SKUs), the gallery's media checks,
 * authorisation and two-site isolation. Same disposable PostgreSQL setup as TenantProvisioningTest.
 */
class CatalogueAdminTest extends TestCase
{
    private array $schemas = [];
    private User $owner;
    private Tenant $store;

    protected function setUp(): void
    {
        parent::setUp();

        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $this->assertSame($database, DB::scalar('select current_database()'));
        $schema = 'provision_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->owner = User::factory()->create([
            'role' => 'admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
        $this->store = $this->provisioned('loom-store');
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

    public function test_category_tree_keeps_depth_sibling_slugs_order_and_no_cycles(): void
    {
        $this->actingAs($this->owner);
        $vastra = $this->category(['name' => 'Vastra']);
        $sarees = $this->category(['name' => 'Sarees', 'parent_id' => $vastra]);
        $chanderi = $this->category(['name' => 'Chanderi', 'parent_id' => $sarees]);
        $silk = $this->category(['name' => 'Silk', 'parent_id' => $chanderi]);
        $this->assertSame(3, $this->inStore(fn () => SiteCategory::find($silk)->depth));

        // Four levels at most.
        $this->post($this->url('categories'), $this->categoryForm(['name' => 'Too deep', 'parent_id' => $silk]))
            ->assertSessionHasErrors(['parent_id' => 'Categories go four levels deep at most, like Vastra › Sarees › Silk › Banarasi. Choose a higher parent.']);
        // Moving a branch must keep its children within the limit too.
        $aangan = $this->category(['name' => 'Aangan']);
        $cushions = $this->category(['name' => 'Cushion covers', 'parent_id' => $aangan]);
        $this->put($this->url('categories/'.$sarees), $this->categoryForm(['name' => 'Sarees', 'parent_id' => $cushions]))
            ->assertSessionHasErrors('parent_id');
        // No cycles.
        $this->put($this->url('categories/'.$vastra), $this->categoryForm(['name' => 'Vastra', 'parent_id' => $chanderi]))
            ->assertSessionHasErrors(['parent_id' => 'A category can\'t sit inside itself or one of its own sub-categories.']);

        // Slugs are unique among siblings: a typed clash is refused, a made-up one gets a number.
        $this->post($this->url('categories'), $this->categoryForm(['name' => 'Saree edit', 'slug' => 'sarees', 'parent_id' => $vastra]))
            ->assertSessionHasErrors(['slug' => 'Another category under Vastra already uses "sarees". Choose another address.']);
        $again = $this->category(['name' => 'Sarees', 'parent_id' => $vastra]);
        $elsewhere = $this->category(['name' => 'Sarees', 'parent_id' => $aangan]);
        $this->assertSame(['sarees-2', 'sarees'], $this->inStore(fn () => [SiteCategory::find($again)->slug, SiteCategory::find($elsewhere)->slug]));
        $this->post($this->url('categories'), $this->categoryForm(['name' => 'Bad', 'slug' => 'Bad Slug']))->assertSessionHasErrors('slug');

        // Moving a branch re-levels everything below it.
        $this->put($this->url('categories/'.$chanderi), $this->categoryForm(['name' => 'Chanderi', 'parent_id' => $vastra]))->assertSessionHasNoErrors();
        $this->assertSame([1, 2], $this->inStore(fn () => [SiteCategory::find($chanderi)->depth, SiteCategory::find($silk)->depth]));

        // Reorder among siblings.
        $names = fn () => $this->inStore(fn () => SiteCategory::query()->where('parent_id', $vastra)->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(['Sarees', 'Sarees', 'Chanderi'], $names());
        $this->post($this->url('categories/'.$chanderi.'/move'), ['direction' => 'up'])->assertRedirect();
        $this->assertSame(['Sarees', 'Chanderi', 'Sarees'], $names());
        $this->post($this->url('categories/'.$sarees.'/move'), ['direction' => 'up'])->assertRedirect();
        $this->assertSame(['Sarees', 'Chanderi', 'Sarees'], $names(), 'The first one stays first.');

        // The list shows the tree with product counts that include sub-categories.
        $product = $this->product(['name' => 'Chanderi saree', 'categories' => [$silk], 'primary_category' => $silk]);
        $this->get($this->url('categories'))->assertOk()->assertSee('/shop/vastra/chanderi/silk')->assertSee('1 product');

        // Delete: refused while it has children; a leaf's products move with their primary flag.
        $this->from($this->url('categories/'.$chanderi.'/edit'))->delete($this->url('categories/'.$chanderi))
            ->assertSessionHasErrors(['category' => 'Move or delete the sub-categories of Chanderi first.']);
        $this->delete($this->url('categories/'.$silk), ['move_to' => $aangan])
            ->assertRedirect($this->url('categories'))->assertSessionHas('status', 'Silk deleted. Its 1 product moved to Aangan.');
        $this->assertSame([[$aangan, true]], $this->inStore(fn () => DB::connection('tenant')->table('site_category_product')
            ->where('product_id', $product)->get()->map(fn ($r) => [(int) $r->category_id, (bool) $r->is_primary])->all()));
        $this->assertNull($this->inStore(fn () => SiteCategory::find($silk)));
    }

    public function test_collections_keep_the_owners_order(): void
    {
        $this->actingAs($this->owner);
        $a = $this->product(['name' => 'Indigo runner']);
        $b = $this->product(['name' => 'Rust runner']);
        $c = $this->product(['name' => 'Ivory runner']);

        $this->post($this->url('collections'), ['name' => 'Wedding edit', 'status' => 'published', 'products' => [$c, $a, $b]])
            ->assertRedirect($this->url('collections'))->assertSessionHasNoErrors();
        $collection = (int) $this->inStore(fn () => DB::connection('tenant')->table('site_collections')->value('id'));
        $order = fn () => $this->inStore(fn () => DB::connection('tenant')->table('site_collection_product')
            ->where('collection_id', $collection)->orderBy('sort_order')->pluck('product_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$c, $a, $b], $order());
        $this->assertSame('wedding-edit', $this->inStore(fn () => DB::connection('tenant')->table('site_collections')->value('slug')));

        $this->put($this->url('collections/'.$collection), ['name' => 'Wedding edit', 'status' => 'published', 'products' => [$b, $c]])->assertSessionHasNoErrors();
        $this->assertSame([$b, $c], $order());
        $this->get($this->url('collections/'.$collection.'/edit'))->assertOk()->assertSeeInOrder(['Rust runner', 'Ivory runner']);

        // A product added from its own form goes to the end.
        $this->put($this->url('products/'.$a), $this->productForm(['name' => 'Indigo runner', 'collections' => [$collection]]))->assertSessionHasNoErrors();
        $this->assertSame([$b, $c, $a], $order());

        $this->post($this->url('collections'), ['name' => 'Ghosts', 'status' => 'draft', 'products' => [999999]])->assertSessionHasErrors('products.0');
        $this->post($this->url('collections'), ['name' => 'Second', 'slug' => 'wedding-edit', 'status' => 'draft'])->assertSessionHasErrors('slug');
        $this->delete($this->url('collections/'.$collection))->assertRedirect($this->url('collections'));
        $this->assertSame(3, $this->inStore(fn () => SiteProduct::count()));
    }

    public function test_options_generate_variants_carry_stock_over_and_keep_the_total(): void
    {
        $this->actingAs($this->owner);
        $id = $this->product([
            'name' => 'Block-printed cushion cover', 'price' => '1,150', 'compare_at' => '1400',
            'options' => [
                ['name' => 'Colour', 'swatches' => '1', 'values' => [['label' => 'Indigo', 'swatch' => '#2E3A5C'], ['label' => 'Madder', 'swatch' => '#9c3b2b'], ['label' => '', 'swatch' => '']]],
                ['name' => 'Size', 'values' => [['label' => '40 × 40 cm'], ['label' => '50 × 50 cm']]],
                ['name' => '', 'values' => [['label' => '']]],
            ],
            'variants' => [
                $this->row(['Indigo', '40 × 40 cm'], 12, 'var-ind-40'),
                $this->row(['Madder', '50 × 50 cm'], 3, 'VAR-MAD-50', price: '1,350'),
            ],
        ]);
        $variants = fn () => $this->inStore(fn () => SiteProductVariant::query()->where('product_id', $id)->orderBy('position')->get());
        $v = $variants();
        $this->assertSame(['Indigo / 40 × 40 cm', 'Indigo / 50 × 50 cm', 'Madder / 40 × 40 cm', 'Madder / 50 × 50 cm'], $v->pluck('title')->all());
        // jsonb keeps its own key order: read option values by name, never by position.
        $this->assertEquals(['Colour' => 'Indigo', 'Size' => '40 × 40 cm'], $v[0]->option_values);
        $this->assertSame([12, 0, 0, 3], $v->pluck('stock_quantity')->all());
        $this->assertSame(['VAR-IND-40', null, null, 'VAR-MAD-50'], $v->pluck('sku')->all());
        $this->assertSame(135000, $v[3]->price_minor);
        $this->assertSame(15, $this->stockOf($id));
        $options = $this->inStore(fn () => DB::connection('tenant')->table('site_product_options')->where('product_id', $id)->orderBy('position')->get());
        $this->assertSame([['label' => 'Indigo', 'swatch' => '#2e3a5c'], ['label' => 'Madder', 'swatch' => '#9c3b2b']], json_decode($options[0]->values, true));
        $this->assertSame([['label' => '40 × 40 cm'], ['label' => '50 × 50 cm']], json_decode($options[1]->values, true));
        $ids = $v->pluck('id')->all();

        // An inactive variant is left out of the product total.
        $rows = $this->rows($v, ['Colour', 'Size']);
        $rows[3]['active'] = null;
        $this->put($this->url('products/'.$id), $this->productForm(['name' => 'Block-printed cushion cover', 'options' => $this->optionsOf($id), 'variants' => $rows]))->assertSessionHasNoErrors();
        $this->assertSame(12, $this->stockOf($id));

        // Without script: a removed option collapses its variants; stock is added up, ids kept for the first.
        $this->put($this->url('products/'.$id), $this->productForm(['name' => 'Block-printed cushion cover', 'options' => [
            ['name' => 'Colour', 'swatches' => '1', 'values' => [['label' => 'Indigo', 'swatch' => '#2e3a5c'], ['label' => 'Madder', 'swatch' => '#9c3b2b']]],
        ]]))->assertRedirect($this->url('products'));
        $v = $variants();
        $this->assertSame(['Indigo', 'Madder'], $v->pluck('title')->all());
        $this->assertSame([$ids[0], $ids[2]], $v->pluck('id')->all());
        $this->assertSame([12, 3], $v->pluck('stock_quantity')->all());

        // An added option carries each variant to its first new combination; the rest start at 0 and the owner is sent back to check.
        $this->put($this->url('products/'.$id), $this->productForm(['name' => 'Block-printed cushion cover', 'options' => [
            ['name' => 'Colour', 'swatches' => '1', 'values' => [['label' => 'Indigo', 'swatch' => '#2e3a5c'], ['label' => 'Madder', 'swatch' => '#9c3b2b']]],
            ['name' => 'Size', 'values' => [['label' => 'S'], ['label' => 'M']]],
        ]]))->assertRedirect($this->url('products/'.$id.'/edit'))->assertSessionHas('status', 'Product updated. New variants start with 0 in stock: check the stock of each one below.');
        $v = $variants();
        $this->assertSame(['Indigo / S', 'Indigo / M', 'Madder / S', 'Madder / M'], $v->pluck('title')->all());
        $this->assertSame([12, 0, 3, 0], $v->pluck('stock_quantity')->all());
        $this->assertSame([$ids[0], $ids[2]], [$v[0]->id, $v[2]->id]);
        $this->assertSame('VAR-IND-40', $v[0]->sku);

        // A renamed value keeps its variant through the id the form sends.
        $rows = $this->rows($v, ['Colour', 'Size']);
        $rows[0]['key'] = json_encode(['Navy', 'S']);
        $rows[1]['key'] = json_encode(['Navy', 'M']);
        $this->put($this->url('products/'.$id), $this->productForm(['name' => 'Block-printed cushion cover', 'options' => [
            ['name' => 'Colour', 'values' => [['label' => 'Navy'], ['label' => 'Madder']]],
            ['name' => 'Size', 'values' => [['label' => 'S'], ['label' => 'M']]],
        ], 'variants' => $rows]))->assertRedirect($this->url('products'));
        $v = $variants();
        $this->assertSame(['Navy / S', 'Navy / M', 'Madder / S', 'Madder / M'], $v->pluck('title')->all());
        $this->assertSame($ids[0], $v[0]->id);
        $this->assertSame(15, $this->stockOf($id));

        // Removing every option leaves one Default variant with all the stock.
        $this->put($this->url('products/'.$id), $this->productForm(['name' => 'Block-printed cushion cover', 'options' => [], 'stock_quantity' => 15]))->assertSessionHasNoErrors();
        $v = $variants();
        $this->assertSame(['Default'], $v->pluck('title')->all());
        $this->assertSame([], $v[0]->option_values);
        $this->assertSame(15, $this->stockOf($id));

        // Limits: 3 options, 100 variants, unique names and values, MRP above the price.
        $five = array_map(fn ($n) => ['label' => 'V'.$n], range(1, 5));
        $this->post($this->url('products'), $this->productForm(['name' => 'Too many', 'options' => [
            ['name' => 'A', 'values' => $five], ['name' => 'B', 'values' => $five], ['name' => 'C', 'values' => $five],
        ]]))->assertSessionHasErrors(['options' => 'These options make 125 variants. A product can have up to 100; remove some values.']);
        $this->post($this->url('products'), $this->productForm(['name' => 'Twice', 'options' => [
            ['name' => 'Colour', 'values' => [['label' => 'Red'], ['label' => 'red']]], ['name' => 'colour', 'values' => [['label' => 'X']]],
        ]]))->assertSessionHasErrors(['options.0.values.1.label', 'options.1.name']);
        $this->post($this->url('products'), $this->productForm(['name' => 'Cheap', 'price' => '1500', 'compare_at' => '1,500']))
            ->assertSessionHasErrors(['compare_at' => 'The MRP must be more than the price, or leave it empty.']);
    }

    public function test_stock_changes_apply_to_the_stock_as_it_is_now(): void
    {
        $this->actingAs($this->owner);
        $id = $this->product(['name' => 'Kantha throw', 'stock_quantity' => 5]);
        // An order takes 2 while the owner has the form open with 5, and the owner types 8 (+3).
        $this->inStore(function () use ($id) {
            SiteProductVariant::query()->where('product_id', $id)->update(['stock_quantity' => 3]);
            SiteProduct::query()->whereKey($id)->update(['stock_quantity' => 3]);
        });
        $this->put($this->url('products/'.$id), $this->productForm(['name' => 'Kantha throw', 'stock_quantity' => 8, 'stock_was' => 5]))->assertSessionHasNoErrors();
        $this->assertSame(6, $this->stockOf($id));
        $this->assertSame(6, $this->inStore(fn () => SiteProductVariant::query()->where('product_id', $id)->value('stock_quantity')));

        // Old clients that post only the first fields still work, and keep the rest.
        $this->put($this->url('products/'.$id), ['name' => 'Kantha throw', 'description' => 'Stitched.', 'price' => '2400', 'stock_quantity' => 4, 'status' => 'draft'])->assertSessionHasNoErrors();
        $this->assertSame(4, $this->stockOf($id));
        $this->assertSame(['kantha', 'cotton'], $this->inStore(fn () => SiteProduct::find($id)->tags));
    }

    public function test_skus_are_unique_across_the_shop(): void
    {
        $this->actingAs($this->owner);
        $this->product(['name' => 'Indigo saree', 'sku' => 'VAR-001']);
        $this->post($this->url('products'), $this->productForm(['name' => 'Rust saree', 'sku' => 'var-001']))
            ->assertSessionHasErrors(['sku' => 'SKU VAR-001 is already used by Indigo saree. Choose another.']);
        $this->post($this->url('products'), $this->productForm(['name' => 'Rust saree', 'options' => [['name' => 'Colour', 'values' => [['label' => 'Rust'], ['label' => 'Ivory']]]],
            'variants' => [$this->row(['Rust'], 1, 'VAR-002'), $this->row(['Ivory'], 1, 'var-002')]]))
            ->assertSessionHasErrors(['variants.1.sku' => 'Each variant needs its own SKU. VAR-002 is used twice.']);
        $this->post($this->url('products'), $this->productForm(['name' => 'Rust saree', 'options' => [['name' => 'Colour', 'values' => [['label' => 'Rust']]]],
            'variants' => [$this->row(['Rust'], 1, 'VAR-001')]]))
            ->assertSessionHasErrors(['variants.0.sku' => 'SKU VAR-001 is already used by Indigo saree. Choose another.']);
        $this->post($this->url('products'), $this->productForm(['name' => 'Odd sku', 'sku' => 'has space']))->assertSessionHasErrors('sku');
        $this->assertSame(1, $this->inStore(fn () => SiteProduct::count()));
        $this->assertSame(1, $this->inStore(fn () => SiteProductVariant::count()));
    }

    public function test_a_deleted_product_leaves_carts_and_stays_in_old_orders(): void
    {
        $this->actingAs($this->owner);
        $id = $this->product(['name' => 'Kantha throw']);
        $other = $this->product(['name' => 'Kantha cushion']);
        $orderId = $this->inStore(function () use ($id): int {
            $variant = SiteProductVariant::query()->where('product_id', $id)->sole();
            $customer = \App\Models\Tenant\Customer::query()->create(['name' => 'Priya', 'email' => 'priya@example.com', 'password' => 'Secret-123']);
            $order = \App\Models\Tenant\Order::query()->create(['order_number' => 'ORD-GONE', 'customer_id' => $customer->id, 'status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cod', 'subtotal_minor' => 240000, 'total_minor' => 240000,
                'shipping_name' => 'Priya', 'shipping_phone' => '9876543210', 'shipping_address' => '1 Lane', 'shipping_city' => 'Pune', 'shipping_state' => 'Maharashtra', 'shipping_postal_code' => '411001']);
            \App\Models\Tenant\OrderItem::query()->create(['order_id' => $order->id, 'product_id' => $id, 'variant_id' => $variant->id, 'product_name' => 'Kantha throw', 'quantity' => 1, 'unit_price_minor' => 240000, 'line_total_minor' => 240000]);

            return (int) $order->id;
        });
        $this->get($this->url('products/'.$id.'/edit'))->assertOk()->assertSee('Delete this product');

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->delete($this->url('products/'.$id))->assertNotFound();
        $this->actingAs($this->owner)->delete($this->url('products/'.$id))->assertRedirect($this->url('products'))->assertSessionHas('status');
        $this->inStore(function () use ($id, $other, $orderId): void {
            $this->assertSame([$other], SiteProduct::query()->pluck('id')->map(fn ($i) => (int) $i)->all());
            $this->assertSame(0, SiteProductVariant::query()->where('product_id', $id)->count());
            $item = \App\Models\Tenant\OrderItem::query()->where('order_id', $orderId)->sole();
            $this->assertSame(['Kantha throw', null, null], [$item->product_name, $item->product_id, $item->variant_id]);
            $this->assertSame(-4, (int) DB::connection('tenant')->table('stock_changes')->where('product_id', $id)->where('reason', 'removed')->sum('quantity'));
        });
        $this->get('http://127.0.0.1/sites/'.$this->store->id.'/orders/'.$orderId)->assertOk()->assertSee('Kantha throw');
        $this->delete($this->url('products/'.$id))->assertNotFound();
    }

    public function test_names_and_skus_in_use_are_said_before_the_form_is_sent(): void
    {
        $this->actingAs($this->owner);
        $this->product(['name' => 'Indigo saree', 'sku' => 'VAR-001']);
        $this->category(['name' => 'Sarees']);
        $ask = fn (string $path, array $form, string $fields) => $this->postJson($this->url($path), $form, ['Precognition' => 'true', 'Precognition-Validate-Only' => $fields]);

        $ask('products', $this->productForm(['name' => 'Rust saree', 'sku' => 'var-001']), 'name,sku')->assertUnprocessable()
            ->assertJsonPath('errors.sku.0', 'SKU VAR-001 is already used by Indigo saree. Choose another.');
        $ask('products', $this->productForm(['name' => 'Rust saree', 'sku' => 'VAR-002']), 'name,sku')->assertNoContent();
        $this->assertArrayHasKey('slug', $ask('categories', $this->categoryForm(['name' => 'Again', 'slug' => 'sarees']), 'name,slug')->assertUnprocessable()->json('errors'));
        $this->assertSame(1, $this->inStore(fn () => SiteProduct::count()));
    }

    public function test_gallery_takes_only_pictures_from_this_sites_library(): void
    {
        $this->actingAs($this->owner);
        $other = $this->provisioned('other-loom');
        $this->media($other, 'theirs-1');
        $this->media($other, 'theirs-2');
        $theirs = $this->media($other, 'theirs-3');
        $mine = $this->media($this->store, 'mine-1');
        $second = $this->media($this->store, 'mine-2');
        $this->assertNull($this->inStore(fn () => SiteMedia::find($theirs)), 'The other site\'s picture id must not exist here.');

        $this->post($this->url('products'), $this->productForm(['name' => 'Borrowed picture', 'images' => [['media_id' => $mine], ['media_id' => $theirs]]]))
            ->assertSessionHasErrors(['images.1.media_id' => 'This picture is no longer in your media library. Choose another.']);

        $id = $this->product(['name' => 'Own pictures', 'images' => [['media_id' => $second, 'alt' => 'Folded'], ['media_id' => $mine, 'alt' => ''], ['media_id' => $second]]]);
        $this->assertSame([[$second, 'Folded'], [$mine, '']], $this->inStore(fn () => DB::connection('tenant')->table('site_product_images')
            ->where('product_id', $id)->orderBy('sort_order')->get()->map(fn ($r) => [(int) $r->media_id, $r->alt])->all()));

        // A variant picture must be one of the product's pictures.
        $this->put($this->url('products/'.$id), $this->productForm(['name' => 'Own pictures', 'images' => [['media_id' => $second]],
            'options' => [['name' => 'Colour', 'values' => [['label' => 'Rust']]]], 'variants' => [$this->row(['Rust'], 1, null, media: $mine)]]))
            ->assertSessionHasErrors(['variants.0.media_id' => 'Choose the variant\'s picture from this product\'s pictures.']);
    }

    public function test_only_managers_of_a_store_reach_the_catalogue_and_sites_stay_apart(): void
    {
        $other = $this->provisioned('second-loom');
        $studio = $this->provisioned('loom-studio', 'dynamic_website');
        $this->actingAs($this->owner);
        foreach (['categories', 'categories/create', 'collections', 'collections/create', 'products', 'products/create'] as $page) {
            $this->get($this->url($page))->assertOk();
            $this->get('http://127.0.0.1/sites/'.$studio->id.'/'.$page)->assertNotFound();
        }
        $mine = $this->category(['name' => 'Kurtas']);
        $theirs = $this->category(['name' => 'Dupattas'], $other);
        $this->category(['name' => 'Bedcovers'], $other);
        $this->get($this->url('categories'))->assertSee('Kurtas')->assertDontSee('Dupattas');
        $this->get('http://127.0.0.1/sites/'.$other->id.'/categories')->assertSee('Dupattas')->assertDontSee('Kurtas');
        $this->post($this->url('products'), $this->productForm(['name' => 'Cross-site', 'categories' => [$theirs + 1]]))->assertSessionHasErrors('categories.0');

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider);
        $this->get($this->url('categories'))->assertNotFound();
        $this->get($this->url('collections'))->assertNotFound();
        $this->get($this->url('categories/'.$mine.'/edit'))->assertNotFound();
        $this->post($this->url('categories'), $this->categoryForm(['name' => 'Intruder']))->assertForbidden();
        $this->put($this->url('categories/'.$mine), $this->categoryForm(['name' => 'Intruder']))->assertForbidden();
        $this->post($this->url('categories/'.$mine.'/move'), ['direction' => 'up'])->assertForbidden();
        $this->delete($this->url('categories/'.$mine))->assertForbidden();
        $this->post($this->url('collections'), ['name' => 'Intruder', 'status' => 'draft'])->assertForbidden();
        $this->post($this->url('products'), $this->productForm(['name' => 'Intruder']))->assertForbidden();
        $this->assertSame(['Kurtas'], $this->inStore(fn () => SiteCategory::pluck('name')->all()));
    }

    public function test_pictures_used_by_the_catalogue_cannot_be_deleted_and_the_picker_shows_the_gallery(): void
    {
        $this->actingAs($this->owner);
        [$gallery, $variantOnly, $banner, $cover, $unused] = array_map(fn ($n) => $this->media($this->store, 'pic-'.$n), range(1, 5));
        $saree = $this->product(['name' => 'Indigo saree', 'images' => [['media_id' => $gallery]]]);
        $this->inStore(fn () => SiteProductVariant::query()->where('product_id', $saree)->update(['media_id' => $variantOnly]));
        $this->category(['name' => 'Sarees', 'banner_media_id' => $banner]);
        $this->post($this->url('collections'), ['name' => 'Wedding edit', 'status' => 'draft', 'image_media_id' => $cover])->assertSessionHasNoErrors();
        $media = fn (int $id) => 'http://127.0.0.1/sites/'.$this->store->id.'/media/'.$id;

        $this->deleteJson($media($gallery))->assertStatus(409)->assertJson(['used_on' => ['Product: Indigo saree']]);
        $this->deleteJson($media($variantOnly))->assertStatus(409)->assertJson(['used_on' => ['Product: Indigo saree']]);
        $this->deleteJson($media($banner))->assertStatus(409)->assertJson(['used_on' => ['Category: Sarees']]);
        $this->deleteJson($media($cover))->assertStatus(409)->assertJson(['used_on' => ['Collection: Wedding edit']]);
        $this->deleteJson($media($unused))->assertOk()->assertJson(['deleted' => true]);
        $this->assertSame(4, $this->inStore(fn () => SiteMedia::count()));

        // The editor's product picker shows the main gallery picture, else the old single picture.
        $legacy = app(\App\Repositories\SiteProductRepository::class)->create($this->store, [
            'name' => 'Old vase', 'description' => 'From before the gallery.', 'price_minor' => 99000, 'stock_quantity' => 3, 'status' => 'draft',
            'image_path' => 'sites/'.$this->store->id.'/products/old-vase.svg',
        ]);
        $picker = $this->getJson('http://127.0.0.1/sites/'.$this->store->id.'/editor/products')->assertOk()->json('data');
        $thumbs = array_column($picker, 'thumb', 'name');
        $this->assertStringEndsWith('/storage/sites/'.$this->store->id.'/media/pic-1-800.webp', $thumbs['Indigo saree']);
        $this->assertStringEndsWith('/storage/sites/'.$this->store->id.'/products/old-vase.svg', $thumbs['Old vase']);

        // Every way of creating a product leaves exactly one Default variant carrying its stock.
        $this->assertSame([['Default', 3, []]], $this->inStore(fn () => SiteProductVariant::query()->where('product_id', $legacy->id)->get()
            ->map(fn (SiteProductVariant $v) => [$v->title, $v->stock_quantity, $v->option_values])->all()));
        $this->assertSame(3, $this->stockOf((int) $legacy->id));
        $this->assertSame(1, $this->inStore(fn () => SiteProductVariant::query()->where('product_id', $saree)->where('title', 'Default')->count()));
    }

    public function test_variant_planner_matches_and_merges(): void
    {
        $combos = VariantPlanner::combinations([['name' => 'Colour', 'values' => [['label' => 'Indigo'], ['label' => 'Rust']]]]);
        $plan = VariantPlanner::match($combos, [
            ['id' => 1, 'option_values' => ['Colour' => 'indigo', 'Size' => 'S'], 'stock_quantity' => 2],
            ['id' => 2, 'option_values' => ['Colour' => 'Indigo', 'Size' => 'M'], 'stock_quantity' => 5],
            ['id' => 3, 'option_values' => ['Colour' => 'Ivory', 'Size' => 'S'], 'stock_quantity' => 7],
        ]);
        $this->assertSame([1, null], array_column($plan['targets'], 'source'));
        $this->assertSame([5, 0], array_column($plan['targets'], 'extra_stock'));
        $this->assertSame([2, 3], $plan['delete']);
        $this->assertSame([['values' => [], 'labels' => [], 'title' => 'Default']], VariantPlanner::combinations([]));
    }

    // ---------------------------------------------------------------- helpers

    private function url(string $path, ?Tenant $site = null): string
    {
        return 'http://127.0.0.1/sites/'.($site ?? $this->store)->id.'/'.$path;
    }

    private function categoryForm(array $fields): array
    {
        return $fields + ['slug' => '', 'tagline' => '', 'description' => '', 'parent_id' => '', 'visible' => '1', 'show_in_menu' => '1', 'featured' => '0'];
    }

    private function category(array $fields, ?Tenant $site = null): int
    {
        $site ??= $this->store;
        $this->post($this->url('categories', $site), $this->categoryForm($fields))->assertSessionHasNoErrors()->assertRedirect();

        return (int) $this->inStore(fn () => SiteCategory::query()->where('name', $fields['name'])->orderByDesc('id')->value('id'), $site);
    }

    private function productForm(array $fields): array
    {
        return $fields + [
            'description' => 'Woven by hand.', 'price' => '2400', 'status' => 'published', 'stock_quantity' => 4,
            'short_description' => '', 'tags' => 'Kantha, cotton, kantha', 'gallery_sent' => '1', 'options_sent' => '1', 'details_sent' => '1', 'organisation_sent' => '1',
            'details' => [['label' => 'Fabric', 'value' => 'Cotton'], ['label' => '', 'value' => '']],
        ];
    }

    private function product(array $fields): int
    {
        $this->post($this->url('products'), $this->productForm($fields))->assertSessionHasNoErrors()->assertRedirect();

        return (int) $this->inStore(fn () => SiteProduct::query()->where('name', $fields['name'])->value('id'));
    }

    private function row(array $labels, int $stock, ?string $sku, ?string $price = null, ?int $media = null): array
    {
        return ['key' => json_encode($labels), 'sku' => $sku ?? '', 'price' => $price ?? '', 'stock' => $stock, 'active' => '1', 'media_id' => $media ?? ''];
    }

    /** The variant table as the form posts it back, with ids and the stock it showed. */
    private function rows($variants, array $names): array
    {
        return $variants->map(fn (SiteProductVariant $v) => [
            'key' => json_encode(array_map(fn (string $n) => $v->option_values[$n], $names)), 'id' => $v->id, 'sku' => (string) $v->sku, 'price' => '',
            'stock' => $v->stock_quantity, 'stock_was' => $v->stock_quantity, 'active' => $v->is_active ? '1' : null, 'media_id' => '',
        ])->all();
    }

    private function optionsOf(int $productId): array
    {
        return $this->inStore(fn () => DB::connection('tenant')->table('site_product_options')->where('product_id', $productId)->orderBy('position')->get()
            ->map(fn ($o) => ['name' => $o->name, 'swatches' => '1', 'values' => json_decode($o->values, true)])->all());
    }

    private function stockOf(int $productId): int
    {
        return (int) $this->inStore(fn () => SiteProduct::find($productId)->stock_quantity);
    }

    private function media(Tenant $site, string $name): int
    {
        return (int) $this->inStore(fn () => SiteMedia::query()->create([
            'path' => 'sites/'.$site->id.'/media/'.$name.'-800.webp', 'widths' => ['800' => 'sites/'.$site->id.'/media/'.$name.'-800.webp'],
            'width' => 800, 'height' => 800, 'bytes' => 1000, 'mime' => 'image/webp',
        ])->id, $site);
    }

    private function inStore(callable $callback, ?Tenant $site = null): mixed
    {
        tenancy()->initialize($site ?? $this->store);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    private function provisioned(string $slug, string $type = 'ecommerce'): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Loom '.$slug, 'domain' => $slug, 'schema_name' => 'public', 'owner_id' => 0,
        ], $type);
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();

        return $tenant->refresh();
    }
}
