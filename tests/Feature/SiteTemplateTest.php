<?php

namespace Tests\Feature;

use App\Models\SiteTemplate;
use App\Models\TemplateCategory;
use App\Models\Tenant;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Repositories\SiteThemeRepository;
use App\Site\Sections\Registry;
use App\Site\TemplateRegistry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Templates as data (design/notes/TEMPLATES.md): built-in rows, the platform console, workspaces
 * edited with the normal editor, releases with pictures, new sites from a release, the gallery
 * and who may do what. Same disposable PostgreSQL setup as PageBuilderTest.
 */
class SiteTemplateTest extends TestCase
{
    private array $schemas = [];

    private User $admin;

    private User $owner;

    private string $diskRoot;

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
        $address = ['city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456'];
        $this->admin = User::factory()->create(['role' => 'super_admin'] + $address);
        $this->owner = User::factory()->create(['role' => 'admin'] + $address);
        $this->diskRoot = storage_path('framework/testing/disks/templates-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
            if (isset($this->diskRoot)) {
                File::deleteDirectory($this->diskRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_the_four_templates_are_rows_and_the_gallery_lists_published_ones_only(): void
    {
        $registry = app(TemplateRegistry::class);
        $this->assertSame(['ecommerce-modern-store', 'ecommerce-editorial-boutique'], array_keys($registry->allFor('ecommerce')));
        $this->assertSame(['dynamic-business-professional', 'dynamic-creative-portfolio', 'hotel-grand-atlas', 'hotel-house-of-noor'], array_keys($registry->allFor('dynamic_website')));
        $this->assertSame(6, SiteTemplate::query()->where('builtin', true)->count());

        SiteTemplate::query()->create(['key' => 'quiet-shop', 'kind' => 'ecommerce', 'name' => 'Quiet Shop', 'style' => 'ecommerce-modern-store', 'status' => 'draft', 'based_on' => 'ecommerce-modern-store']);
        $registry->refresh();
        $this->assertArrayNotHasKey('quiet-shop', $registry->allFor('ecommerce'));
        $this->assertNull($registry->selectable('quiet-shop', 'ecommerce'));
        $this->assertSame('ecommerce-modern-store', $registry->get('quiet-shop', 'ecommerce')['style']);
        $this->assertNull($registry->get('quiet-shop', 'dynamic_website'));

        // A built-in's preset still comes from its file; a draft one from the template it is based on.
        $presets = app(\App\Site\SitePresets::class);
        $this->assertCount(5, $presets->build('ecommerce-modern-store', 'ecommerce')['pages']);
        $quiet = $presets->build('quiet-shop', 'ecommerce', ['brand' => 'Quiet']);
        $this->assertSame('quiet-shop', $quiet['theme']['template_key']);
        $this->assertSame('Quiet', $quiet['theme']['sections']['header']['settings']['brand']);
    }

    public function test_category_management_and_database_wide_template_search_are_authorized_and_paginated(): void
    {
        $stores = TemplateCategory::query()->where('slug', 'online-stores')->firstOrFail();
        for ($n = 1; $n <= 14; $n++) {
            SiteTemplate::query()->create([
                'key' => 'sample-store-'.$n, 'kind' => 'ecommerce', 'name' => 'Sample Store '.$n,
                'description' => $n === 14 ? 'A quiet violet collection' : 'A simple shop',
                'color_tags' => $n === 13 ? 'copper teal' : 'cream',
                'template_category_id' => $stores->id, 'style' => 'ecommerce-modern-store',
                'status' => 'published', 'version' => 1,
            ]);
        }
        $this->actingAs($this->owner);
        $this->get(route('makecommerce'))->assertOk()->assertSee('All')->assertSee('12', false);
        $this->get(route('makecommerce', ['page' => 2]))->assertOk()->assertSee('Sample Store');
        $this->get(route('makecommerce', ['search' => 'violet']))->assertOk()->assertSee('Sample Store 14')->assertDontSee('Sample Store 13');
        $this->get(route('makecommerce', ['search' => 'teal']))->assertOk()->assertSee('Sample Store 13')->assertDontSee('Sample Store 14');
        $this->post(route('platform.templates.categories.store'), ['name' => 'Boutique stays'])->assertForbidden();

        $this->actingAs($this->admin);
        $this->post(route('platform.templates.categories.store'), ['name' => 'Boutique stays'])->assertRedirect();
        $category = TemplateCategory::query()->where('slug', 'boutique-stays')->firstOrFail();
        SiteTemplate::query()->where('key', 'sample-store-14')->update(['template_category_id' => $category->id]);
        $this->actingAs($this->owner);
        $this->get(route('makecommerce', ['category' => 'boutique-stays', 'search' => 'violet']))
            ->assertOk()->assertSee('Sample Store 14')->assertDontSee('Sample Store 13');
        $this->delete(route('platform.templates.categories.destroy', $category->id))->assertForbidden();
        $this->actingAs($this->admin);
        $this->delete(route('platform.templates.categories.destroy', $category->id))->assertRedirect();
        $this->assertNull(SiteTemplate::query()->where('key', 'sample-store-14')->value('template_category_id'));
    }

    public function test_the_new_site_page_filters_by_category_and_words_and_keeps_the_chosen_template(): void
    {
        $food = TemplateCategory::query()->where('slug', 'food')->firstOrFail();
        for ($n = 1; $n <= 14; $n++) {
            SiteTemplate::query()->create([
                'key' => 'sample-site-'.$n, 'kind' => 'dynamic_website', 'name' => sprintf('Sample Site %02d', $n),
                'description' => $n === 14 ? 'A violet menu' : 'A plain page', 'template_category_id' => $n > 12 ? $food->id : null,
                'style' => 'dynamic-business-professional', 'status' => 'published', 'version' => 1, 'sort_order' => 500 + $n,
            ]);
        }
        $this->actingAs($this->owner);
        $keys = fn (array $query): array => array_keys($this->get(route('makewebsite', $query))->assertOk()->viewData('templates'));

        $this->get(route('makewebsite'))->assertOk()->assertSee('Food and restaurants (2)')->assertDontSee('Fashion and jewellery')
            ->assertSeeInOrder(['<optgroup label="Online store">', 'value="ecommerce.online-stores"', '<optgroup label="Business websites">', 'value="dynamic_website.food"'], false);
        // The list holds both kinds: a category of the other kind opens that kind's page, with the words kept.
        $this->assertSame(['sample-site-13', 'sample-site-14'], $keys(['category' => 'dynamic_website.food']));
        $this->get(route('makewebsite', ['category' => 'ecommerce.online-stores', 'search' => 'crisp', 'template' => 'sample-site-1']))->assertRedirect(route('makecommerce', ['category' => 'online-stores', 'search' => 'crisp']));
        $this->get(route('makecommerce', ['category' => 'dynamic_website.']))->assertRedirect(route('makewebsite'));
        $this->assertSame(['sample-site-13', 'sample-site-14'], $keys(['category' => 'food']));
        // Words may come in any order and from the category; the shared style is not searched.
        $this->assertSame(['sample-site-14'], $keys(['search' => 'violet restaurants']));
        $this->assertSame(['dynamic-business-professional'], $keys(['search' => 'business']));
        $this->assertSame([], $keys(['search' => 'violet plain']));

        // A template from a later page, or outside the filter, stays chosen.
        $this->assertNotContains('sample-site-14', $keys([]));
        foreach ([[], ['search' => 'plain'], ['category' => 'websites']] as $filter) {
            $page = $this->get(route('makewebsite', ['template' => 'sample-site-14'] + $filter))->assertOk();
            $this->assertSame('sample-site-14', $page->viewData('chosen'));
            $this->assertSame('sample-site-14', array_key_first($page->viewData('templates')));
        }
        // A form that came back with a mistake keeps it too; one of another kind or not in the gallery does not count.
        $this->from(route('makewebsite'))->post(route('buildwebsite'), ['template_key' => 'sample-site-14'])->assertRedirect(route('makewebsite'));
        $this->assertSame('sample-site-14', $this->get(route('makewebsite'))->viewData('chosen'));
        SiteTemplate::query()->where('key', 'sample-site-14')->update(['status' => 'hidden']);
        foreach (['sample-site-14', 'ecommerce-modern-store', 'nothing'] as $key) {
            $this->assertNull($this->get(route('makewebsite', ['template' => $key]))->assertOk()->viewData('chosen'));
        }
    }

    public function test_the_template_an_owner_came_with_stays_chosen_when_it_is_not_on_the_first_page(): void
    {
        foreach (range(1, 14) as $n) {
            SiteTemplate::query()->create([
                'key' => 'sample-site-'.$n, 'kind' => 'dynamic_website', 'name' => 'Sample Site '.$n, 'description' => 'A simple site',
                'style' => 'dynamic-business-professional', 'status' => $n === 13 ? 'hidden' : 'published', 'version' => 1, 'sort_order' => 500 + $n,
            ]);
        }
        app(TemplateRegistry::class)->refresh();
        $this->actingAs($this->owner);
        $picked = function ($response): array {
            preg_match_all('/name="template_key" value="([^"]+)"\s+checked/', $response->assertOk()->getContent(), $m);

            return $m[1];
        };

        $this->get(route('makewebsite'))->assertOk()->assertDontSee('Sample Site 14');
        $this->assertSame(['sample-site-14'], $picked($this->get(route('makewebsite', ['template' => 'sample-site-14']))));
        // On its own page it is listed once.
        $last = $this->get(route('makewebsite', ['template' => 'sample-site-14', 'page' => 2]));
        $this->assertSame(['sample-site-14'], $picked($last));
        $this->assertSame(1, substr_count($last->getContent(), 'name="template_key" value="sample-site-14"'));
        // A form sent back keeps it too.
        $this->assertSame(['sample-site-14'], $picked($this->withSession(['_old_input' => ['template_key' => 'sample-site-14']])->get(route('makewebsite'))));
        $this->flushSession();
        $this->actingAs($this->owner);
        // Hidden ones and those of the other kind are not offered.
        $this->get(route('makewebsite', ['template' => 'sample-site-13']))->assertOk()->assertDontSee('value="sample-site-13"', false);
        $this->get(route('makecommerce', ['template' => 'sample-site-14']))->assertOk()->assertDontSee('value="sample-site-14"', false);
    }

    public function test_owners_cannot_use_the_console_or_templates_outside_the_gallery(): void
    {
        SiteTemplate::query()->create(['key' => 'secret-shop', 'kind' => 'ecommerce', 'name' => 'Secret Shop', 'style' => 'ecommerce-modern-store', 'status' => 'draft', 'based_on' => 'ecommerce-modern-store']);
        $this->actingAs($this->owner);
        $this->get('http://127.0.0.1/platform/templates')->assertForbidden();
        $this->post('http://127.0.0.1/platform/templates', ['name' => 'Mine', 'key' => 'mine', 'kind' => 'ecommerce', 'style' => 'ecommerce-modern-store'])->assertForbidden();
        $this->post('http://127.0.0.1/platform/templates/ecommerce-modern-store/release')->assertForbidden();
        // Drafts are not previewable or selectable by owners.
        $this->get('http://127.0.0.1/templates/secret-shop/preview')->assertNotFound();
        $this->get('http://127.0.0.1/templates/ecommerce-modern-store/preview')->assertOk();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(TenantServiceInterface::class)->createTenant($this->owner, ['store_name' => 'Secret', 'domain' => 'secret-store', 'template_key' => 'secret-shop'], 'ecommerce');
            $this->fail('A draft template must not start a site.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('template_key', $e->errors());
            throw $e;
        }
    }

    public function test_owner_cannot_switch_a_site_to_a_template_outside_the_gallery(): void
    {
        $site = $this->provision($this->owner, 'switch-shop', 'ecommerce-modern-store');
        SiteTemplate::query()->create(['key' => 'secret-shop', 'kind' => 'ecommerce', 'name' => 'Secret Shop', 'style' => 'ecommerce-modern-store', 'status' => 'draft', 'based_on' => 'ecommerce-modern-store']);
        $this->actingAs($this->owner);
        $theme = 'http://127.0.0.1/sites/'.$site->id.'/editor/theme';
        $this->putJson($theme, ['template_key' => 'secret-shop'])->assertStatus(422)->assertJsonValidationErrors('template_key');
        $this->putJson($theme, ['template_key' => 'ecommerce-editorial-boutique'])->assertOk()->assertJsonPath('theme.template_key', 'ecommerce-editorial-boutique');
    }

    public function test_a_template_is_built_in_its_workspace_released_and_used_by_a_new_site(): void
    {
        $this->actingAs($this->admin);
        $console = 'http://127.0.0.1/platform/templates';

        // Create: a draft row and a workspace site seeded from the template it starts from.
        $this->post($console, ['name' => 'Varnam Handlooms', 'key' => '', 'kind' => 'ecommerce', 'style' => 'ecommerce-editorial-boutique', 'based_on' => 'ecommerce-modern-store', 'description' => 'Handloom sarees.'])
            ->assertRedirect($console.'/varnam-handlooms');
        $template = SiteTemplate::query()->where('key', 'varnam-handlooms')->sole();
        $this->assertSame('draft', $template->status);
        $this->assertSame(0, $template->version);
        $workspace = Tenant::query()->findOrFail($template->workspace_tenant_id);
        $this->assertSame('tpl-varnam-handlooms', $workspace->slug);
        $this->schemas[] = $workspace->schema_name;
        (new ProvisionTenant($workspace->id))->handle();
        $workspace->refresh();
        $this->assertSame('active', $workspace->status);
        $this->assertSame(5, $this->inTenant($workspace, fn () => SitePage::query()->count()));
        $this->assertSame('varnam-handlooms', $this->inTenant($workspace, fn () => app(SiteThemeRepository::class)->readCurrentTenant()['draft']['template_key']));
        // Workspaces stay out of "My sites".
        $this->assertFalse(app(TenantServiceInterface::class)->listOwned($this->admin)->contains('id', $workspace->id));

        // The editor knows it is a workspace and offers no other template.
        $state = $this->getJson('http://127.0.0.1/sites/'.$workspace->id.'/editor/state')->assertOk();
        $state->assertJsonPath('workspace.name', 'Varnam Handlooms')->assertJsonCount(1, 'templates')->assertJsonPath('templates.0.key', 'varnam-handlooms');
        $this->putJson('http://127.0.0.1/sites/'.$workspace->id.'/editor/theme', ['template_key' => 'ecommerce-modern-store'])
            ->assertStatus(422)->assertJsonValidationErrors('template_key');

        // Nothing published yet: the release is refused with a reason.
        $this->get($console.'/varnam-handlooms')->assertOk()->assertSee('Publish the draft site in the editor first.');
        $this->from($console.'/varnam-handlooms')->post($console.'/varnam-handlooms/release', ['note' => 'First'])
            ->assertRedirect($console.'/varnam-handlooms')->assertSessionHasErrors('release');

        // Build: upload a picture, put it in the hero, link a menu to a category, publish.
        $editor = 'http://127.0.0.1/sites/'.$workspace->id.'/editor';
        $picture = $this->post('http://127.0.0.1/sites/'.$workspace->id.'/media', ['file' => UploadedFile::fake()->createWithContent('saree.jpg', $this->jpeg(1600, 1000))], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        $mediaId = (int) ($picture['id'] ?? $picture['media']['id'] ?? 0);
        $this->assertGreaterThan(0, $mediaId);
        $home = $this->inTenant($workspace, fn () => SitePage::query()->where('kind', 'home')->sole());
        $about = $this->inTenant($workspace, fn () => SitePage::query()->where('slug', 'about')->first());
        $hero = app(Registry::class)->make('hero');
        $hero['settings']['heading'] = 'Woven in Chanderi';
        $hero['settings']['image'] = $mediaId;
        $hero['settings']['button_link'] = $about ? ['kind' => 'page', 'page' => $about->id] : ['kind' => 'none'];
        $this->putJson($editor.'/pages/'.$home->id, ['sections' => [$hero]])->assertOk();
        $this->postJson($editor.'/publish')->assertOk();

        // Release version 1: pictures copied to the template folder, page links by slug.
        $this->post($console.'/varnam-handlooms/release', ['note' => 'First release'])->assertRedirect($console.'/varnam-handlooms');
        $template->refresh();
        $this->assertSame(1, $template->version);
        $preset = $template->preset;
        $this->assertArrayHasKey('m'.$mediaId, $preset['assets']);
        $this->assertStringStartsWith('templates/varnam-handlooms/v1/', $preset['assets']['m'.$mediaId]['path']);
        Storage::disk('public')->assertExists($preset['assets']['m'.$mediaId]['path']);
        $homePreset = collect($preset['pages'])->firstWhere('kind', 'home');
        $this->assertSame('asset:m'.$mediaId, $homePreset['sections'][0]['settings']['image']);
        if ($about) {
            $this->assertSame('about', $homePreset['sections'][0]['settings']['button_link']['page']);
        }
        $this->assertArrayNotHasKey('template_key', $preset['theme']);
        // The editors' own addresses never reach a released template; sample ones stay.
        $this->assertStringNotContainsString($this->admin->email, json_encode($preset));
        $this->assertTrue((bool) $workspace->template_workspace);
        $this->assertSame(1, $template->versions()->count());

        // Preview (platform owner, not yet in the gallery) shows the template's own picture and style.
        $this->get('http://127.0.0.1/templates/varnam-handlooms/preview?from=console')->assertOk()
            ->assertSee('data-template="ecommerce-editorial-boutique"', false)
            ->assertSee('storage/templates/varnam-handlooms/v1/', false)
            ->assertSee('Woven in Chanderi');

        // Into the gallery, then an owner starts a site from it.
        $this->post($console.'/varnam-handlooms/visibility', ['visible' => 1])->assertRedirect();
        $this->assertSame('published', $template->refresh()->status);
        $this->assertArrayHasKey('varnam-handlooms', app(TemplateRegistry::class)->allFor('ecommerce'));

        $site = $this->provision($this->owner, 'meera-sarees', 'varnam-handlooms');
        [$media, $homePage, $theme] = $this->inTenant($site, fn () => [
            SiteMedia::query()->get(),
            SitePage::query()->where('kind', 'home')->sole(),
            app(SiteThemeRepository::class)->readCurrentTenant()['draft'],
        ]);
        $this->assertCount(1, $media);
        $this->assertStringStartsWith('sites/'.$site->id.'/media/', $media[0]->path);
        Storage::disk('public')->assertExists($media[0]->path);
        $this->assertSame($media[0]->id, $homePage->draft[0]['settings']['image']);
        $this->assertSame('Woven in Chanderi', $homePage->draft[0]['settings']['heading']);
        $this->assertSame('varnam-handlooms', $theme['template_key']);
        $this->assertSame('Meera Sarees', $theme['sections']['header']['settings']['brand']);

        // Restore makes a new version; hiding keeps the site working but leaves the gallery.
        $this->post($console.'/varnam-handlooms/versions/1/restore')->assertRedirect();
        $this->assertSame(2, $template->refresh()->version);
        $this->post($console.'/varnam-handlooms/visibility', ['visible' => 0])->assertRedirect();
        $this->assertSame('hidden', $template->refresh()->status);
        $registry = app(TemplateRegistry::class);
        $registry->refresh();
        $this->assertNull($registry->selectable('varnam-handlooms', 'ecommerce'));
        $this->assertNotNull($registry->get('varnam-handlooms', 'ecommerce'));

        $this->get($console)->assertOk()->assertSee('Varnam Handlooms')->assertSee('Modern Store');
    }

    public function test_template_colours_are_contrast_checked_and_reach_the_storefront(): void
    {
        $this->actingAs($this->admin);
        $url = 'http://127.0.0.1/platform/templates/ecommerce-modern-store';
        $base = ['name' => 'Modern Store', 'description' => 'A crisp, product-first storefront.', 'style' => 'ecommerce-modern-store', 'sort_order' => 10, 'custom_palette' => 1];

        $this->from($url)->put($url, $base + ['palette' => ['canvas' => '#ffffff', 'ink' => '#222222', 'accent' => '#ffee00', 'surface' => '#ffffff']])
            ->assertRedirect($url)->assertSessionHasErrors('palette.accent');
        $this->from($url)->put($url, $base + ['palette' => ['canvas' => '#ffffff', 'ink' => '#dddddd', 'accent' => '#5a1e1e', 'surface' => '#ffffff']])
            ->assertSessionHasErrors('palette.ink');
        $this->put($url, $base + ['palette' => ['canvas' => '#FBF6EE', 'ink' => '#2a1a12', 'accent' => '#7a2318', 'surface' => '#ffffff']])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $template = SiteTemplate::query()->where('key', 'ecommerce-modern-store')->sole();
        $this->assertSame('#fbf6ee', $template->palette['canvas']);

        $this->get('http://127.0.0.1/templates/ecommerce-modern-store/preview')->assertOk()
            ->assertSee('--accent:#7a2318', false)->assertSee('--canvas:#fbf6ee', false);

        // Taking the custom colours away goes back to the style's own.
        $this->put($url, ['custom_palette' => 0] + $base)->assertRedirect($url);
        $this->assertNull($template->refresh()->palette);
    }

    public function test_the_last_template_of_a_kind_stays_in_the_gallery(): void
    {
        $this->actingAs($this->admin);
        $console = 'http://127.0.0.1/platform/templates/';
        $this->post($console.'dynamic-business-professional/visibility', ['visible' => 0])->assertSessionHasNoErrors();
        $this->post($console.'hotel-grand-atlas/visibility', ['visible' => 0])->assertSessionHasNoErrors();
        $this->post($console.'hotel-house-of-noor/visibility', ['visible' => 0])->assertSessionHasNoErrors();
        $this->from($console.'dynamic-creative-portfolio')->post($console.'dynamic-creative-portfolio/visibility', ['visible' => 0])
            ->assertSessionHasErrors('visible');
        $this->assertSame('published', SiteTemplate::query()->where('key', 'dynamic-creative-portfolio')->value('status'));
        // The page says so before anybody tries.
        $this->get($console.'dynamic-creative-portfolio')->assertOk()->assertSee('It is the only template for new websites')->assertDontSee('Hide from gallery');
        $this->get($console.'ecommerce-modern-store')->assertOk()->assertSee('Hide from gallery');
    }

    public function test_a_category_name_in_use_is_said_before_it_is_sent(): void
    {
        $this->actingAs($this->admin);
        $url = 'http://127.0.0.1'.route('platform.templates.categories.store', [], false);
        $this->post($url, ['name' => 'Cafés & bars'])->assertSessionHasNoErrors();
        $ask = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'name'];
        $this->postJson($url, ['name' => 'cafes bars'], $ask)->assertUnprocessable()->assertJsonPath('errors.name.0', 'This category already exists.');
        $this->postJson($url, ['name' => 'Bakeries'], $ask)->assertNoContent();
        $this->assertSame(0, \App\Models\TemplateCategory::query()->where('name', 'Bakeries')->count());
        $this->post($url, ['name' => '!!'])->assertSessionHasErrors(['name' => 'Use letters or numbers in the category name.']);
    }

    private function provision(User $owner, string $slug, string $template): Tenant
    {
        $name = ucwords(str_replace('-', ' ', $slug));
        $tenant = app(TenantServiceInterface::class)->createTenant($owner, ['store_name' => $name, 'domain' => $slug, 'template_key' => $template], 'ecommerce');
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

    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 120, 30, 40));
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
