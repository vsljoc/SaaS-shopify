<?php

namespace Tests\Feature;

use App\Models\SiteProduct;
use App\Models\SiteProject;
use App\Models\Tenant;
use App\Models\User;
use App\Site\TemplateRegistry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A new site starts with the template's sample products (store) or projects (website), marked as
 * samples, so it looks like the preview; the owner removes them in one go (App\Site\StarterContent).
 * Same disposable PostgreSQL setup as PageBuilderTest.
 */
class StarterContentTest extends TestCase
{
    /** Template => [kind, samples the new site starts with]. */
    private const EXPECTED = [
        'dynamic-business-professional' => ['dynamic_website', 'projects'],
        'saat' => ['dynamic_website', null],
        'khulasa' => ['dynamic_website', null],
        'moolank' => ['dynamic_website', null],
        'dynamic-creative-portfolio' => ['dynamic_website', 'projects'],
        'teen-patte' => ['dynamic_website', null],
        'dum' => ['dynamic_website', null],
        'katha-vachan' => ['dynamic_website', null],
        'corsa-motors' => ['dynamic_website', 'projects'],
        'disha' => ['dynamic_website', null],
        'pulse-fitness' => ['dynamic_website', 'projects'],
        'pattal' => ['dynamic_website', null],
        'chulha' => ['dynamic_website', 'projects'],
        'naam-ank' => ['dynamic_website', null],
        'haveli-stays' => ['dynamic_website', 'projects'],
        'lo-shu' => ['dynamic_website', null],
        'kulhad' => ['dynamic_website', null],
        'dhadkan' => ['dynamic_website', 'projects'],
        'hotel-2' => ['dynamic_website', null],
        'vyapaar-ank' => ['dynamic_website', null],
        'food-2' => ['dynamic_website', null],
        'lakdi' => ['dynamic_website', null],
        'baatcheet' => ['dynamic_website', null],
        'kundli-ghar' => ['dynamic_website', null],
        'frame-studio' => ['dynamic_website', 'projects'],
        'rashi-chakra' => ['dynamic_website', null],
        'do-bun' => ['dynamic_website', null],
        'do-roop' => ['dynamic_website', 'projects'],
        'ecommerce-modern-store' => ['ecommerce', 'products'],
        'virasat' => ['dynamic_website', null],
        'ecommerce-editorial-boutique' => ['ecommerce', 'products'],
        'bhaap' => ['dynamic_website', null],
        'muhurat' => ['dynamic_website', null],
        'handloom-boutique' => ['ecommerce', 'products'],
        'milan' => ['dynamic_website', null],
        'noir-reserve' => ['ecommerce', 'products'],
        'jaal' => ['dynamic_website', null],
        'prashna' => ['dynamic_website', null],
        'swarna-jewels' => ['ecommerce', 'products'],
        'chandni' => ['dynamic_website', null],
        'tadka-kitchen' => ['ecommerce', 'products'],
        'koyla' => ['dynamic_website', null],
        'sparsh' => ['dynamic_website', null],
        'ember-weddings' => ['dynamic_website', 'projects'],
        'hatheli' => ['dynamic_website', null],
        'meadow-weddings' => ['dynamic_website', 'projects'],
        'hari-katori' => ['dynamic_website', null],
        'gurukul' => ['dynamic_website', 'projects'],
        'lumiere-photo' => ['dynamic_website', 'projects'],
        'ratna' => ['ecommerce', 'products'],
        'pixel-production' => ['dynamic_website', 'projects'],
        'roz' => ['dynamic_website', null],
        'rudra' => ['ecommerce', 'products'],
        'maison-portrait' => ['ecommerce', 'products'],
        'sitara' => ['dynamic_website', null],
        'canvas-portraits' => ['ecommerce', 'products'],
        'pangat' => ['dynamic_website', 'projects'],
        'ank-guru' => ['dynamic_website', null],
        'angara' => ['dynamic_website', null],
        'noor' => ['dynamic_website', null],
        'devdaar' => ['dynamic_website', null],
        'pahiya' => ['dynamic_website', null],
        'aangan' => ['dynamic_website', 'projects'],
        'ek-panna' => ['dynamic_website', 'projects'],
        'saans' => ['dynamic_website', null],
        'mitti-and-me' => ['ecommerce', 'products'],
        'jhaag' => ['dynamic_website', null],
        'manch' => ['dynamic_website', null],
        'chaukhat' => ['dynamic_website', null],
        'lekhak' => ['dynamic_website', 'projects'],
        'neem-tale' => ['dynamic_website', null],
        'nashta' => ['dynamic_website', null],
        'parichay' => ['dynamic_website', 'projects'],
        'jooda' => ['dynamic_website', null],
        'sur' => ['dynamic_website', null],
        'nabz' => ['dynamic_website', null],
        'safar' => ['dynamic_website', 'projects'],
        'subah' => ['ecommerce', 'products'],
        'acharya' => ['dynamic_website', null],
        'baithak' => ['dynamic_website', null],
        'tara' => ['dynamic_website', null],
        'gamla' => ['dynamic_website', 'projects'],
        'vedang' => ['dynamic_website', 'projects'],
        'riyaaz' => ['dynamic_website', 'projects'],
        'nikal-pado' => ['dynamic_website', 'projects'],
        'palang' => ['ecommerce', 'products'],
        'dabba' => ['ecommerce', 'products'],
        'hisaab' => ['dynamic_website', null],
        'naksha' => ['dynamic_website', 'projects'],
        'mistri' => ['dynamic_website', null],
    ];

    private array $schemas = [];
    private User $owner;
    private string $diskRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (! getenv('PROVISIONING_TEST_DATABASE')) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $schema = 'provision_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->owner = User::factory()->create(['role' => 'admin', 'email' => 'owner@brand.test', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
        $this->diskRoot = storage_path('framework/testing/disks/starter-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->withoutVite();
        config(['starter.samples' => true]);
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
            File::deleteDirectory($this->diskRoot);
        } finally {
            parent::tearDown();
        }
    }

    public static function templates(): array
    {
        return array_combine(array_keys(self::EXPECTED), array_map(fn ($k) => [$k], array_keys(self::EXPECTED)));
    }

    #[DataProvider('templates')]
    public function test_a_new_site_starts_with_the_template_samples(string $key): void
    {
        [$kind, $what] = self::EXPECTED[$key];
        $this->install($key);
        $site = $this->site($key, $kind);

        [$products, $projects] = $this->inTenant($site, fn () => [
            $kind === 'ecommerce' ? SiteProduct::query()->with(['variants', 'images'])->orderByDesc('created_at')->get() : collect(),
            $kind === 'dynamic_website' ? SiteProject::query()->orderByDesc('created_at')->get() : collect(),
        ]);
        if ($what === null) {
            $this->assertCount(0, $projects, $key.': no unrelated sample projects');

            return;
        }
        $items = $what === 'products' ? $products : $projects;
        $this->assertGreaterThan(0, $items->count(), $key.' starts with sample '.$what);
        $this->assertTrue($items->every(fn ($i) => $i->sample && $i->status === 'published'), 'published samples, marked as such');
        // A sample has a picture when the template gave it one (Noir's mixers have none, in the preview too).
        $withPictures = count(array_filter($this->ownSamples($key, $what), fn ($s) => ! empty($s['image'])));
        $this->assertSame($this->ownSamples($key, $what) === [] ? $items->count() : $withPictures, $items->whereNotNull('image_path')->count(), $key.': samples keep their pictures');
        foreach ($items->whereNotNull('image_path') as $item) {
            $this->assertTrue(Storage::disk('public')->exists($item->image_path), $key.': the picture file exists');
        }
        if ($what === 'products') {
            $this->assertTrue($products->every(fn (SiteProduct $p) => $p->variants->count() === 1 && $p->variants[0]->is_active), 'each sells through one variant');
            // A template picture (not built-in art) is also the product's gallery picture.
            $this->assertSame($products->filter(fn (SiteProduct $p) => $p->image_path && ! str_ends_with($p->image_path, '.svg'))->count(),
                $products->filter(fn (SiteProduct $p) => $p->images->count() === 1)->count(), $key.': template pictures in the gallery');
            // The first sample of the template is the newest product (its order in lists).
            $first = $this->ownSamples($key, 'products')[0]['name'] ?? null;
            if ($first) {
                $this->assertSame($first, $products->first()->name);
            }
        }

        // Published, the new site shows them: the shop, product pages, projects on the home page.
        $this->actingAs($this->owner)->postJson('http://127.0.0.1/sites/'.$site->id.'/editor/publish')->assertOk();
        $host = 'http://'.$site->platform_host;
        if ($what === 'products') {
            $this->get($host.'/shop')->assertOk()->assertSee($products->first()->name);
            $this->get($host.'/products/'.$products->first()->slug)->assertOk()->assertSee('data-cat-add', false);
            $this->post($host.'/cart/add', ['product_id' => $products->first()->id, 'quantity' => 1])->assertRedirect();
        } else {
            $this->get($host.'/')->assertOk()->assertSee($projects->first()->title);
            $this->get($host.'/work/'.$projects->first()->slug)->assertOk();
        }

        // The owner sees which are samples and removes them all; their own stay.
        $list = $this->get('http://127.0.0.1/sites/'.$site->id.'/'.($what === 'products' ? 'products' : 'projects'))->assertOk();
        $list->assertSee('Remove samples')->assertSee('>Sample</span>', false);
        $this->inTenant($site, fn () => $what === 'products'
            ? SiteProduct::query()->create(['slug' => 'my-own', 'name' => 'My own', 'description' => '', 'price_minor' => 100, 'status' => 'draft'])
            : SiteProject::query()->create(['slug' => 'my-own', 'title' => 'My own', 'summary' => '', 'body' => '', 'status' => 'draft']));
        $this->delete('http://127.0.0.1/sites/'.$site->id.'/samples')->assertRedirect()->assertSessionHas('status');
        $left = $this->inTenant($site, fn () => ($what === 'products' ? SiteProduct::query() : SiteProject::query())->pluck('slug')->all());
        $this->assertSame(['my-own'], $left);
    }

    public function test_only_the_owner_side_can_remove_samples_and_import_works_in_a_running_process(): void
    {
        // A pack imported after the registry was read in the same process (the bug the audit found).
        app(TemplateRegistry::class)->allFor('ecommerce');
        $this->assertSame(0, Artisan::call('templates:import', ['keys' => ['handloom-boutique']]), Artisan::output());

        $site = $this->site('handloom-boutique', 'ecommerce');
        $stranger = User::factory()->create(['role' => 'customer_owner', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
        $this->actingAs($stranger)->delete('http://127.0.0.1/sites/'.$site->id.'/samples')->assertForbidden();
        $this->assertGreaterThan(0, $this->inTenant($site, fn () => SiteProduct::query()->where('sample', true)->count()));
    }

    // ── helpers ────────────────────────────────────────────────────────────────────────────

    /** The pack's own samples (empty: the template uses the built-in samples of its style). */
    private function ownSamples(string $key, string $what): array
    {
        $pack = resource_path('template-packs/'.$key.'/template.json');

        return is_file($pack) ? (json_decode((string) file_get_contents($pack), true)['preset']['samples'][$what] ?? []) : [];
    }

    private function install(string $key): void
    {
        if (is_dir(resource_path('template-packs/'.$key))) {
            $this->assertSame(0, Artisan::call('templates:import', ['keys' => [$key]]), Artisan::output());
        }
    }

    private function site(string $key, string $kind): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Brand', 'domain' => 'sc-'.substr(md5($key), 0, 10), 'template_key' => $key,
        ], $kind);
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();

        return Tenant::query()->findOrFail($tenant->id);
    }

    private function inTenant(Tenant $site, callable $callback): mixed
    {
        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
