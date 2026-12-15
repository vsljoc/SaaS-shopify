<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Repositories\SiteThemeRepository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Applying a template to a site that already exists, from the editor (SiteTemplateApplyService):
 * the whole site, only its pages, or only its look; drafts only, with one undo.
 * Same disposable PostgreSQL setup as PageBuilderTest.
 */
class TemplateApplyTest extends TestCase
{
    private array $schemas = [];
    private User $owner;
    private string $diskRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $schema = 'provision_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->owner = User::factory()->create([
            'role' => 'admin', 'email' => 'owner@brand.test', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
        $this->diskRoot = storage_path('framework/testing/disks/apply-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->withoutVite();
        foreach (['food-2', 'haveli-stays', 'noir-reserve'] as $key) {
            $this->assertSame(0, Artisan::call('templates:import', ['keys' => [$key]]), Artisan::output());
        }
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
            if ($this->diskRoot !== '') {
                File::deleteDirectory($this->diskRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_the_whole_site_becomes_the_template_as_drafts_and_goes_live_on_publish(): void
    {
        $site = $this->site('apply-whole');
        $before = $this->pages($site);
        $host = 'http://'.$site->platform_host;
        $media = $this->inTenant($site, fn () => SiteMedia::query()->count());

        $r = $this->actingAs($this->owner)->postJson($this->editor($site).'/template', ['template_key' => 'food-2', 'mode' => 'replace'])
            ->assertOk()->assertJsonPath('mode', 'replace')->assertJsonPath('template', 'Food 2');
        $this->assertCount(2, $r->json('created'), 'restaurants and spice-route are new pages');

        $pages = $this->pages($site);
        $home = $pages->firstWhere('kind', 'home');
        $this->assertSame($before->firstWhere('kind', 'home')->id, $home->id, 'the home page stays the same page');
        $this->assertContains('restaurant-list', array_column($home->draft, 'type'));
        $this->assertSame('Home', $home->title, 'titles of existing pages are not touched');
        $this->assertSame(['about', 'services', 'projects', 'contact'], $before->where('kind', 'page')->pluck('slug')->values()->all());
        $this->assertSame(['restaurants', 'spice-route'], $pages->whereIn('id', $r->json('created'))->pluck('slug')->values()->all());
        foreach ($before->where('kind', 'page') as $old) {
            $this->assertSame($old->draft, $pages->firstWhere('id', $old->id)->draft, 'pages the template does not have stay as they were');
        }
        $this->assertGreaterThan($media, $this->inTenant($site, fn () => SiteMedia::query()->count()), 'the template pictures are in the media library');
        $this->assertStringNotContainsString('asset:', json_encode($home->draft));

        $theme = $this->inTenant($site, fn () => app(SiteThemeRepository::class)->readCurrentTenant());
        $this->assertSame('food-2', $theme['draft']['template_key']);
        $this->assertSame('dynamic-business-professional', $theme['published']['template_key']);
        $restaurants = $pages->firstWhere('slug', 'restaurants')->id;
        $this->assertContains($restaurants, collect($theme['draft']['menus']['header'])->pluck('link.page')->all(), 'menu page links point at the new pages');

        // Nothing is live until the owner publishes.
        $this->get($host.'/')->assertOk()->assertDontSee('data-sf-restaurants', false);
        $this->get($host.'/restaurants')->assertNotFound();
        $this->postJson($this->editor($site).'/publish')->assertOk();
        $this->get($host.'/')->assertOk()->assertSee('data-sf-restaurants', false)
            ->assertSee('Brand')->assertDontSee('Khaana', false); // the site keeps its own name
        $this->get($host.'/restaurants')->assertOk();
        $this->get($host.'/about')->assertOk();
    }

    public function test_pages_with_the_same_address_are_replaced_and_only_add_leaves_the_rest_alone(): void
    {
        $site = $this->site('apply-same');
        $contact = $this->pages($site)->firstWhere('slug', 'contact');
        $r = $this->actingAs($this->owner)->postJson($this->editor($site).'/template', ['template_key' => 'haveli-stays', 'mode' => 'replace'])->assertOk();
        $this->assertContains($contact->id, $r->json('replaced'));
        $this->assertNotContains('contact-2', $this->pages($site)->pluck('slug')->all());
        $this->assertSame('Contact', $this->pages($site)->firstWhere('id', $contact->id)->title);

        // "Add" twice: new pages with free addresses, home and theme untouched.
        $other = $this->site('apply-add');
        $home = $this->pages($other)->firstWhere('kind', 'home');
        $theme = $this->inTenant($other, fn () => app(SiteThemeRepository::class)->readCurrentTenant()['draft']);
        $this->postJson($this->editor($other).'/template', ['template_key' => 'food-2', 'mode' => 'add'])->assertOk()->assertJsonCount(2, 'created');
        $this->postJson($this->editor($other).'/template', ['template_key' => 'food-2', 'mode' => 'add'])->assertOk();
        $pages = $this->pages($other);
        $this->assertSame(['restaurants', 'spice-route', 'restaurants-2', 'spice-route-2'], $pages->where('kind', 'page')->pluck('slug')->slice(4)->values()->all());
        $this->assertSame($home->draft, $pages->firstWhere('kind', 'home')->draft);
        $this->assertSame($theme, $this->inTenant($other, fn () => app(SiteThemeRepository::class)->readCurrentTenant()['draft']));
        $this->assertTrue($pages->where('kind', 'page')->slice(4)->every(fn (SitePage $p) => $p->published === null), 'added pages are drafts');
    }

    public function test_undo_puts_the_drafts_back_and_removes_pages_that_never_went_live(): void
    {
        $site = $this->site('apply-undo');
        $before = $this->pages($site)->mapWithKeys(fn (SitePage $p) => [$p->id => $p->draft])->all();
        $theme = $this->inTenant($site, fn () => app(SiteThemeRepository::class)->readCurrentTenant()['draft']);
        $editor = $this->editor($site);

        $this->actingAs($this->owner)->postJson($editor.'/template', ['template_key' => 'food-2', 'mode' => 'replace'])->assertOk();
        $this->getJson($editor.'/state')->assertOk()->assertJsonPath('template_undo.template', 'Food 2')
            ->assertJsonPath('template_undo.mode', 'replace');

        $this->postJson($editor.'/template/undo')->assertOk()->assertJsonCount(2, 'removed');
        $after = $this->pages($site)->mapWithKeys(fn (SitePage $p) => [$p->id => $p->draft])->all();
        $this->assertSame($before, $after);
        $this->assertSame($theme, $this->inTenant($site, fn () => app(SiteThemeRepository::class)->readCurrentTenant()['draft']));
        $this->getJson($editor.'/state')->assertJsonPath('template_undo', null);
        $this->postJson($editor.'/template/undo')->assertStatus(422)->assertJsonValidationErrors('undo');

        // A page the template added that went live is kept by undo.
        $created = $this->postJson($editor.'/template', ['template_key' => 'food-2', 'mode' => 'add'])->json('created');
        $this->postJson($editor.'/publish')->assertOk();
        $this->postJson($editor.'/template/undo')->assertOk()->assertJsonPath('kept', $created)->assertJsonCount(0, 'removed');
        $this->get('http://'.$site->platform_host.'/restaurants')->assertOk();
    }

    public function test_look_only_changes_the_template_and_the_wrong_template_or_person_is_refused(): void
    {
        $site = $this->site('apply-look');
        $pages = $this->pages($site)->mapWithKeys(fn (SitePage $p) => [$p->id => $p->draft])->all();
        $this->actingAs($this->owner)->postJson($this->editor($site).'/template', ['template_key' => 'haveli-stays', 'mode' => 'look'])->assertOk();
        $this->assertSame('haveli-stays', $this->inTenant($site, fn () => app(SiteThemeRepository::class)->readCurrentTenant()['draft']['template_key']));
        $this->assertSame($pages, $this->pages($site)->mapWithKeys(fn (SitePage $p) => [$p->id => $p->draft])->all());
        $this->getJson($this->editor($site).'/state')->assertJsonPath('template_undo', null);

        $this->postJson($this->editor($site).'/template', ['template_key' => 'noir-reserve', 'mode' => 'replace'])
            ->assertStatus(422)->assertJsonValidationErrors('template_key');
        $this->postJson($this->editor($site).'/template', ['template_key' => 'food-2', 'mode' => 'everything'])
            ->assertStatus(422)->assertJsonValidationErrors('mode');

        $stranger = User::factory()->create(['role' => 'customer_owner', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
        // The editor answers people who cannot manage the site with a 404, like its other routes.
        $this->actingAs($stranger)->postJson($this->editor($site).'/template', ['template_key' => 'food-2', 'mode' => 'replace'])->assertNotFound();
        $this->postJson($this->editor($site).'/template/undo')->assertNotFound();
        $this->assertSame('haveli-stays', $this->inTenant($site, fn () => app(SiteThemeRepository::class)->readCurrentTenant()['draft']['template_key']));

        // The editor offers it: the dialog and the address are on the page.
        $this->actingAs($this->owner)->get($this->editor($site))->assertOk()
            ->assertSee('x-ref="dlg_template"', false)->assertSee('/editor/template', false);
    }

    // ── helpers ────────────────────────────────────────────────────────────────────────────

    /** A published Business Professional site. */
    private function site(string $slug): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Brand', 'domain' => $slug, 'template_key' => 'dynamic-business-professional',
        ], 'dynamic_website');
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();
        $site = Tenant::query()->findOrFail($tenant->id);
        $this->actingAs($this->owner)->postJson($this->editor($site).'/publish')->assertOk();

        return $site;
    }

    private function editor(Tenant $site): string
    {
        return 'http://127.0.0.1/sites/'.$site->id.'/editor';
    }

    private function pages(Tenant $site): \Illuminate\Support\Collection
    {
        return $this->inTenant($site, fn () => SitePage::query()->orderBy('sort_order')->orderBy('id')->get());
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
