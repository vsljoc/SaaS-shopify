<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\Tenant\SiteMedia;
use App\Models\Tenant\SitePage;
use App\Models\Tenant\SiteRevision;
use App\Models\User;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteThemeRepository;
use App\Site\Sections\Registry;
use App\Site\SitePresets;
use App\Support\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Page builder backend: pages, theme, publishing, revisions, media, previews, the public site,
 * new-site presets, sites:migrate and the conversion of old single-page designs.
 * Same disposable PostgreSQL setup as TenantProvisioningTest.
 */
class PageBuilderTest extends TestCase
{
    private array $schemas = [];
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
        $this->owner = User::factory()->create([
            'role' => 'admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);

        // A throwaway public disk that survives the tenancy filesystem bootstrapper (Storage::fake
        // is forgotten whenever a tenant context ends; a configured root is restored).
        $this->diskRoot = storage_path('framework/testing/disks/page-builder-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        // Pages are rendered with the real views; built assets are not needed for that.
        $this->withoutVite();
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
            if (isset($this->diskRoot)) {
                File::deleteDirectory($this->diskRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_new_site_is_seeded_from_its_template_preset_as_an_unpublished_draft(): void
    {
        $site = $this->provisioned('preset-shop', 'ecommerce', 'ecommerce-editorial-boutique');
        $this->assertSame('ecommerce-editorial-boutique', $site->template_key);

        $pages = $this->inTenant($site, fn () => SitePage::query()->orderBy('sort_order')->get());
        $this->assertGreaterThanOrEqual(1, $pages->count());
        $this->assertSame(1, $pages->where('kind', 'home')->count());
        $home = $pages->firstWhere('kind', 'home');
        $this->assertSame('', $home->slug);
        $this->assertNotSame([], $home->draft);
        $this->assertTrue($pages->every(fn (SitePage $p) => $p->published === null));

        $theme = $this->inTenant($site, fn () => app(SiteThemeRepository::class)->readCurrentTenant());
        $this->assertSame('ecommerce-editorial-boutique', $theme['draft']['template_key']);
        $this->assertSame('Same display name', $theme['draft']['sections']['header']['settings']['brand']);
        $this->assertNull($theme['published']);
        // The preset's sample addresses (…@….example) become the owner's email everywhere.
        $everything = json_encode([$theme['draft'], $pages->pluck('draft')->all()]);
        $this->assertStringNotContainsString('.example', $everything);
        $this->assertSame($this->owner->email, $theme['draft']['sections']['footer']['settings']['email']);

        // Nothing is live until the owner publishes; the status page remembers the template.
        $this->get('http://'.$site->platform_host.'/')->assertNotFound();
        $this->actingAs($this->owner)->get('http://127.0.0.1/sites/'.$site->id.'/provisioning')
            ->assertOk()->assertSee('Editorial Boutique');

        // Without a preset file the minimal preset still gives a usable home page.
        $minimal = app(SitePresets::class)->minimal('dynamic-creative-portfolio', 'dynamic_website', ['brand' => 'Field']);
        $this->assertSame(['hero', 'rich-text'], array_column($minimal['pages'][0]['sections'], 'type'));
        $this->assertSame('Field', $minimal['theme']['sections']['header']['settings']['brand']);
        $this->assertSame('home', $minimal['pages'][0]['kind']);
    }

    public function test_custom_code_is_scoped_to_content_pages_and_never_runs_in_checkout(): void
    {
        $site = $this->provisioned('custom-code-shop');
        $home = $this->home($site);
        $this->actingAs($this->owner)->put('http://127.0.0.1/sites/'.$site->id.'/editor/custom-code', [
            'html' => '<aside id="global-note">Global note</aside>',
            'css' => '.global-note { color: teal; }',
            'js' => 'window.globalNote = true;',
        ])->assertRedirect();
        $this->put('http://127.0.0.1/sites/'.$site->id.'/editor/custom-code', [
            'page_id' => $home->id,
            'html' => '<aside id="home-note">Home note</aside>',
            'css' => '.home-note { color: gold; }',
            'js' => 'window.homeNote = true;',
        ])->assertRedirect();
        $this->postJson('http://127.0.0.1/sites/'.$site->id.'/editor/publish')->assertOk()->assertJsonPath('custom_code', true);
        $this->get('http://'.$site->platform_host.'/')->assertOk()->assertSee('Global note')->assertSee('Home note');
        $this->get('http://'.$site->platform_host.'/about')->assertOk()->assertSee('Global note')->assertDontSee('Home note');
        $this->get('http://'.$site->platform_host.'/shop')->assertOk()->assertSee('Global note')->assertDontSee('Home note');
        $this->get('http://'.$site->platform_host.'/cart')->assertOk()->assertDontSee('Global note')->assertDontSee('Home note');
        $this->get('http://'.$site->platform_host.'/_custom-code/js/'.$home->id)->assertOk()->assertSee('window.globalNote')->assertSee('window.homeNote');
    }

    public function test_pages_are_created_renamed_copied_and_deleted_with_slug_rules(): void
    {
        $site = $this->provisioned('crud-shop');
        $this->actingAs($this->owner);
        $base = 'http://127.0.0.1/sites/'.$site->id.'/editor';

        $about = $this->postJson($base.'/pages', ['title' => 'Zebra Notes!'])->assertCreated()->json('page');
        $this->assertSame('zebra-notes', $about['slug']);
        $this->assertSame('draft', $about['status']);
        $again = $this->postJson($base.'/pages', ['title' => 'Zebra notes'])->assertCreated()->json('page');
        $this->assertSame('zebra-notes-2', $again['slug']);

        $this->postJson($base.'/pages', ['title' => 'Taken', 'slug' => 'zebra-notes'])
            ->assertStatus(422)->assertJsonValidationErrors('slug');
        foreach (['cart', 'products', 'dashboard', 'sites', 'Bad Slug', 'trailing-', 'two--hyphens'] as $bad) {
            $this->postJson($base.'/pages', ['title' => 'Bad', 'slug' => $bad])
                ->assertStatus(422)->assertJsonValidationErrors('slug');
        }
        $this->postJson($base.'/pages', ['title' => ''])->assertStatus(422)
            ->assertJsonPath('errors.title.0', 'Give the page a title.');

        // Rename and move one page; the address must stay unique.
        $this->putJson($base.'/pages/'.$again['id'], ['title' => 'Visit us', 'slug' => 'zebra-visit', 'seo_title' => 'Visit the studio'])
            ->assertOk()->assertJsonPath('page.slug', 'zebra-visit')->assertJsonPath('page.seo_title', 'Visit the studio');
        $this->putJson($base.'/pages/'.$again['id'], ['slug' => 'zebra-notes'])
            ->assertStatus(422)->assertJsonValidationErrors('slug');

        // The home page keeps its address and stays visible; it cannot be deleted.
        $home = $this->home($site);
        $this->putJson($base.'/pages/'.$home->id, ['title' => 'Start', 'slug' => 'start', 'visible' => false])->assertOk()
            ->assertJsonPath('page.slug', '')->assertJsonPath('page.visible', true)->assertJsonPath('page.title', 'Start');
        // The editor sends the home page's address back empty, null or not at all.
        foreach ([['slug' => ''], ['slug' => null], ['slug' => 'Not A Slug'], []] as $slug) {
            $this->putJson($base.'/pages/'.$home->id, ['title' => 'Start', 'sections' => $home->draft] + $slug)->assertOk()
                ->assertJsonPath('page.slug', '');
        }
        // Another page keeps its address when the slug comes back empty.
        $this->putJson($base.'/pages/'.$again['id'], ['slug' => null])->assertOk()->assertJsonPath('page.slug', 'zebra-visit');
        $this->deleteJson($base.'/pages/'.$home->id)->assertStatus(422)->assertJsonValidationErrors('page');

        // A copy starts with the other page's draft sections.
        $hero = app(Registry::class)->make('hero');
        $hero['settings']['heading'] = 'Copied heading';
        $this->putJson($base.'/pages/'.$about['id'], ['sections' => [$hero]])->assertOk();
        $copy = $this->postJson($base.'/pages', ['title' => 'Copy', 'from' => 'copy', 'copy_of' => $about['id']])->assertCreated();
        $this->assertSame('Copied heading', $copy->json('sections.0.settings.heading'));
        $this->postJson($base.'/pages', ['title' => 'Copy', 'from' => 'copy'])->assertStatus(422)->assertJsonValidationErrors('copy_of');

        $this->getJson($base.'/pages/'.$about['id'])->assertOk()
            ->assertJsonPath('page.title', 'Zebra Notes!')->assertJsonPath('sections.0.type', 'hero');
        $this->deleteJson($base.'/pages/'.$about['id'])->assertOk();
        $this->getJson($base.'/pages/'.$about['id'])->assertNotFound();

        $state = $this->getJson($base.'/state')->assertOk();
        $this->assertSame('home', $state->json('pages.0.kind'));
        $this->assertContains('zebra-visit', array_column($state->json('pages'), 'slug'));
        $this->assertNotContains('zebra-notes', array_column($state->json('pages'), 'slug'));
        $this->assertNotEmpty($state->json('definitions'));
        $this->assertSame('template', $state->json('accents.0.key'));
        $this->assertStringContainsString('/editor/pages/{id}', $state->json('urls.page'));
        // A ready-to-insert section of every type the site can use, with its defaults.
        $this->assertSame('hero', $state->json('presets.hero.type'));
        $this->assertSame(app(Registry::class)->make('hero')['settings']['heading'], $state->json('presets.hero.settings.heading'));
        $this->assertNull($state->json('presets.header'));
        $this->assertSame(['accent', 'canvas', 'ink', 'surface'], collect(array_keys($state->json('template_theme')))->sort()->values()->all());
        $this->assertSame([], $state->json('projects'));
        $this->assertStringContainsString('/editor/products', $state->json('urls.products'));
    }

    public function test_products_picker_projects_list_and_video_addresses(): void
    {
        $store = $this->provisioned('picker-shop');
        $studio = $this->provisioned('picker-studio', 'dynamic_website');
        $this->actingAs($this->owner);
        $products = app(\App\Repositories\SiteProductRepository::class);
        $mug = $products->create($store, ['name' => 'Ink mug', 'description' => 'A mug.', 'price_minor' => 89000, 'stock_quantity' => 3, 'status' => 'published']);
        $vase = $products->create($store, ['name' => 'Sand vase', 'description' => 'A vase.', 'price_minor' => 145000, 'stock_quantity' => 1, 'status' => 'draft']);
        $picker = 'http://127.0.0.1/sites/'.$store->id.'/editor/products';

        $this->getJson($picker)->assertOk()->assertJsonPath('data.0.id', $vase->id)->assertJsonCount(2, 'data');
        $this->getJson($picker.'?q=MUG')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Ink mug')->assertJsonPath('data.0.price_minor', 89000)->assertJsonPath('data.0.status', 'published');
        $this->getJson($picker.'?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($picker.'?ids='.$mug->id.','.$vase->id.',999')->assertOk()
            ->assertJsonPath('data.0.id', $mug->id)->assertJsonPath('data.1.id', $vase->id)->assertJsonCount(2, 'data');
        $this->getJson('http://127.0.0.1/sites/'.$studio->id.'/editor/products')->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'customer_owner']))->getJson($picker)->assertNotFound();
        $this->actingAs($this->owner);

        // Websites list their projects for the project picker.
        $project = app(\App\Repositories\SiteProjectRepository::class)->create($studio, ['title' => 'Paper moons', 'summary' => 'Covers.', 'body' => 'Two covers.', 'status' => 'draft']);
        $this->getJson('http://127.0.0.1/sites/'.$studio->id.'/editor/state')->assertOk()
            ->assertJsonPath('projects.0', ['id' => $project->id, 'title' => 'Paper moons', 'status' => 'draft']);

        // A video must come from YouTube or Vimeo; an empty address is fine while editing.
        $home = $this->home($store);
        $video = app(Registry::class)->make('video');
        $video['settings']['url'] = 'https://evil.example/clip.mp4';
        $url = 'http://127.0.0.1/sites/'.$store->id.'/editor/pages/'.$home->id;
        $this->putJson($url, ['sections' => [$video]])->assertStatus(422)->assertJsonValidationErrors('sections.0.settings.url');
        foreach (['', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://vimeo.com/76979871'] as $ok) {
            $video['settings']['url'] = $ok;
            $this->putJson($url, ['sections' => [$video]])->assertOk();
        }
    }

    public function test_sections_are_validated_and_the_public_site_shows_only_published_content(): void
    {
        $site = $this->provisioned('live-shop');
        $this->actingAs($this->owner);
        $base = 'http://127.0.0.1/sites/'.$site->id.'/editor';
        $home = $this->home($site);
        $public = 'http://'.$site->platform_host;

        $hero = app(Registry::class)->make('hero');
        $hero['settings']['heading'] = 'First words <script>alert(1)</script>';
        $text = app(Registry::class)->make('rich-text');
        $text['settings']['body'] = '<p>Hello <strong>there</strong><script>alert(2)</script></p>';

        // Validation: unknown types, bad links and empty required fields come back by path.
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [['type' => 'no-such-section']]])
            ->assertStatus(422)->assertJsonValidationErrors('sections.0.type');
        $badLink = $hero;
        $badLink['settings']['button_link'] = ['kind' => 'url', 'url' => 'javascript:alert(1)'];
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [$badLink]])
            ->assertStatus(422)->assertJsonValidationErrors('sections.0.settings.button_link');
        $missingPage = $hero;
        $missingPage['settings']['button_link'] = ['kind' => 'page', 'page' => 999999];
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [$missingPage]])
            ->assertStatus(422)->assertJsonValidationErrors('sections.0.settings.button_link');
        $empty = $hero;
        $empty['settings']['heading'] = '';
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [$empty]])
            ->assertStatus(422)->assertJsonValidationErrors('sections.0.settings.heading');
        $foreignPicture = $hero;
        $foreignPicture['settings']['image'] = 424242;
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [$foreignPicture]])
            ->assertStatus(422)->assertJsonValidationErrors('sections.0.settings.image');

        $saved = $this->putJson($base.'/pages/'.$home->id, ['sections' => [$hero, $text]])->assertOk();
        $this->assertNotNull($saved->json('saved_at'));
        $stored = $this->getJson($base.'/pages/'.$home->id)->json('sections');
        $this->assertStringNotContainsString('<script>', $stored[1]['settings']['body']);

        // Never published: the public site has nothing yet.
        $this->get($public.'/')->assertNotFound();
        $this->postJson($base.'/publish')->assertOk()->assertJsonPath('theme', true);
        $this->get($public.'/')->assertOk()
            ->assertSee('First words &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('<strong>there</strong>', false)
            ->assertDontSee('alert(2)', false);

        // A new draft stays private until published again.
        $hero['settings']['heading'] = 'Second words';
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [$hero]])->assertOk();
        $this->assertSame('changed', collect($this->getJson($base.'/state')->json('pages'))->firstWhere('kind', 'home')['status']);
        $this->get($public.'/')->assertOk()->assertSee('First words')->assertDontSee('Second words');

        // Other pages: published and visible only.
        $about = $this->postJson($base.'/pages', ['title' => 'Zebra studio', 'slug' => 'zebra-studio'])->assertCreated()->json('page');
        $aboutHero = app(Registry::class)->make('hero');
        $aboutHero['settings']['heading'] = 'About the studio';
        $this->putJson($base.'/pages/'.$about['id'], ['sections' => [$aboutHero]])->assertOk();
        $this->get($public.'/zebra-studio')->assertNotFound();
        $this->postJson($base.'/publish')->assertOk()->assertJsonCount(2, 'pages');
        $this->get($public.'/zebra-studio')->assertOk()->assertSee('About the studio');
        $this->get($public.'/')->assertOk()->assertSee('Second words');
        $this->putJson($base.'/pages/'.$about['id'], ['visible' => false])->assertOk();
        $this->get($public.'/zebra-studio')->assertNotFound();
        $this->get($public.'/no-such-page')->assertNotFound();
        // A customer's page never exists on the central host, also where the platform has a page of its own.
        $this->putJson($base.'/pages/'.$about['id'], ['visible' => true])->assertOk();
        $this->postJson($base.'/publish')->assertOk();
        $this->get($public.'/zebra-studio')->assertOk()->assertSee('About the studio');
        $this->get('http://127.0.0.1/about')->assertOk()->assertDontSee('About the studio');
        $this->get('http://127.0.0.1/zebra-studio')->assertNotFound();
        // Product pages and the cart keep working beside the slug route.
        $this->get($public.'/cart')->assertOk();
    }

    public function test_publish_writes_revisions_keeps_thirty_and_restore_copies_into_the_draft(): void
    {
        $site = $this->provisioned('history-shop');
        $this->actingAs($this->owner);
        $base = 'http://127.0.0.1/sites/'.$site->id.'/editor';
        $home = $this->home($site);
        $hero = app(Registry::class)->make('hero');

        $hero['settings']['heading'] = 'Version one';
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [$hero]])->assertOk();
        $first = $this->postJson($base.'/publish')->assertOk();
        $this->assertContains($home->id, $first->json('pages'));
        $hero['settings']['heading'] = 'Version two';
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [$hero]])->assertOk();
        $this->postJson($base.'/publish')->assertOk()->assertJsonPath('theme', false);
        // Nothing changed: publishing again writes nothing.
        $this->postJson($base.'/publish')->assertOk()->assertJsonPath('pages', [])->assertJsonPath('theme', false);

        $revisions = $this->getJson($base.'/revisions?page='.$home->id)->assertOk()->json('data');
        $this->assertCount(2, $revisions);
        $this->assertSame($this->owner->name, $revisions[0]['by']);
        $this->assertCount(1, $this->getJson($base.'/revisions?page=theme')->json('data'));
        $this->getJson($base.'/revisions?page=abc')->assertStatus(422);

        // Restoring the first version puts it in the draft only.
        $restored = $this->postJson($base.'/revisions/'.$revisions[1]['id'].'/restore')->assertOk();
        $this->assertSame('Version one', $restored->json('sections.0.settings.heading'));
        $this->get('http://'.$site->platform_host.'/')->assertSee('Version two');
        $this->assertSame('changed', collect($this->getJson($base.'/state')->json('pages'))->firstWhere('kind', 'home')['status']);

        // Restoring a theme version.
        $themeRevision = $this->getJson($base.'/revisions?page=theme')->json('data.0.id');
        $this->postJson($base.'/revisions/'.$themeRevision.'/restore')->assertOk()->assertJsonPath('target', 'theme');

        // Only the newest 30 versions of a page are kept.
        $pages = app(SitePageRepository::class);
        for ($i = 3; $i <= 33; $i++) {
            $hero['settings']['heading'] = 'Version '.$i;
            $pages->saveDraft($site, $home->id, [], [$hero]);
            $pages->publishAll($site, $this->owner->id);
        }
        $this->assertSame(SiteRevision::KEEP, $this->inTenant($site, fn () => SiteRevision::query()->where('page_id', $home->id)->count()));
        $this->assertSame('Version 33', $this->inTenant($site, fn () => SiteRevision::query()->where('page_id', $home->id)->orderByDesc('id')->first()->document[0]['settings']['heading']));
    }

    public function test_theme_and_menus_are_validated(): void
    {
        $site = $this->provisioned('theme-shop');
        $this->actingAs($this->owner);
        $base = 'http://127.0.0.1/sites/'.$site->id.'/editor';
        $home = $this->home($site);
        $theme = $this->getJson($base.'/state')->json('theme');
        $link = ['kind' => 'page', 'page' => $home->id, 'url' => null];

        $valid = $theme;
        $valid['accent_token'] = 'plum';
        $valid['sections']['header']['settings']['brand'] = 'North Goods';
        $valid['sections']['announcement']['settings'] = ['enabled' => true, 'text' => 'Free delivery this week', 'link' => ['kind' => 'none']];
        $valid['menus'] = [
            'header' => [['label' => 'Home', 'link' => $link, 'children' => [['label' => 'Contact', 'link' => ['kind' => 'url', 'url' => 'mailto:hello@example.test']]]]],
            'footer' => [['label' => 'Instagram', 'link' => ['kind' => 'url', 'url' => 'https://instagram.com/example']]],
        ];
        $valid['seo'] = ['title' => 'North Goods', 'description' => 'Everyday things.'];
        $saved = $this->putJson($base.'/theme', $valid)->assertOk();
        $this->assertSame('plum', $saved->json('theme.accent_token'));
        $this->assertSame('Contact', $saved->json('theme.menus.header.0.children.0.label'));
        $this->assertMatchesRegularExpression('/^[a-z0-9_-]{4,32}$/', $saved->json('theme.menus.header.0.id'));

        // Only what was sent changes.
        $this->putJson($base.'/theme', ['accent_token' => 'navy'])->assertOk()
            ->assertJsonPath('theme.accent_token', 'navy')->assertJsonPath('theme.sections.header.settings.brand', 'North Goods');

        $cases = [
            'menus.header.0.label' => ['menus' => ['header' => [['label' => str_repeat('x', 61), 'link' => $link]]]],
            'menus.header' => ['menus' => ['header' => array_fill(0, 41, ['label' => 'Item', 'link' => $link])]],
            'menus.footer.0.children' => ['menus' => ['footer' => [['label' => 'A', 'link' => $link, 'children' => [['label' => 'B', 'link' => $link]]]]]],
            'menus.header.0.children.0.children' => ['menus' => ['header' => [['label' => 'A', 'link' => $link, 'children' => [['label' => 'B', 'link' => $link, 'children' => [['label' => 'C', 'link' => $link]]]]]]]],
            'menus.header.0.link' => ['menus' => ['header' => [['label' => 'Bad', 'link' => ['kind' => 'url', 'url' => 'javascript:alert(1)']]]]],
            'menus.footer.0.link' => ['menus' => ['footer' => [['label' => 'Gone', 'link' => ['kind' => 'page', 'page' => 999999]]]]],
            'menus.header.0.label ' => ['menus' => ['header' => [['label' => '  ', 'link' => $link]]]],
            'accent_token' => ['accent_token' => 'url(javascript:alert(1))'],
            'template_key' => ['template_key' => 'dynamic-business-professional'],
            'sections.header.settings.brand' => ['sections' => ['header' => ['settings' => ['brand' => '']]]],
            'seo.title' => ['seo' => ['title' => str_repeat('t', 71)]],
        ];
        foreach ($cases as $path => $payload) {
            $this->putJson($base.'/theme', $payload)->assertStatus(422)->assertJsonValidationErrors(trim($path));
        }
        $this->assertSame('navy', $this->getJson($base.'/state')->json('theme.accent_token'));
    }

    public function test_media_upload_writes_every_size_and_delete_is_refused_while_a_page_uses_it(): void
    {
        if (! \extension_loaded('gd') || ! \function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP is required for image processing.');
        }
        $site = $this->provisioned('media-shop');
        $this->actingAs($this->owner);
        $media = 'http://127.0.0.1/sites/'.$site->id.'/media';

        $item = $this->post($media, ['file' => UploadedFile::fake()->createWithContent('wide.jpg', $this->jpeg(2000, 1000))], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        $this->assertSame(1600, $item['width']);
        $this->assertSame(800, $item['height']);
        $row = $this->inTenant($site, fn () => SiteMedia::query()->findOrFail($item['id']));
        $this->assertSame([400, 800, 1200, 1600], collect(array_keys($row->widths))->map(fn ($w) => (int) $w)->sort()->values()->all());
        $this->assertSame($row->widths[1600], $row->path);
        $this->assertStringStartsWith('sites/'.$site->id.'/media/', $row->path);
        foreach ($row->widths as $width => $path) {
            $this->assertTrue(Storage::disk('public')->exists($path), $path);
            $this->assertSame((int) $width, getimagesizefromstring(Storage::disk('public')->get($path))[0]);
        }
        $this->assertSame($this->owner->id, $row->uploaded_by);
        $this->assertSame('wide.jpg', $item['name']);

        // A small picture is never upscaled.
        $small = $this->post($media, ['file' => UploadedFile::fake()->createWithContent('small.jpg', $this->jpeg(300, 200))], ['Accept' => 'application/json'])->assertCreated()->json();
        $this->assertSame(['300'], array_map('strval', array_keys($this->inTenant($site, fn () => SiteMedia::query()->findOrFail($small['id'])->widths))));

        $this->post($media, ['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->patchJson($media.'/'.$item['id'], ['alt' => 'A wide green field'])->assertOk()->assertJsonPath('alt', 'A wide green field');
        $this->patchJson($media.'/'.$item['id'], ['alt' => str_repeat('a', 201)])->assertStatus(422);
        $listed = $this->getJson($media)->assertOk();
        $this->assertSame([$small['id'], $item['id']], array_column($listed->json('data'), 'id'));
        $this->assertNull($listed->json('next'));

        // Used by the home page draft: deleting is refused with where it is used.
        $home = $this->home($site);
        $hero = app(Registry::class)->make('hero');
        $hero['settings']['image'] = $item['id'];
        $this->putJson('http://127.0.0.1/sites/'.$site->id.'/editor/pages/'.$home->id, ['sections' => [$hero]])->assertOk();
        // The page comes back with the pictures it uses, so the editor needs no library page.
        $this->getJson('http://127.0.0.1/sites/'.$site->id.'/editor/pages/'.$home->id)->assertOk()
            ->assertJsonPath('media.'.$item['id'].'.name', 'wide.jpg')
            ->assertJsonPath('media.'.$item['id'].'.alt', 'A wide green field')
            ->assertJsonPath('media.'.$item['id'].'.width', 1600)
            ->assertJsonMissingPath('media.'.$small['id']);
        $this->deleteJson($media.'/'.$item['id'])->assertStatus(409)->assertJsonPath('used_on', [$home->title]);
        // Used as the logo: also refused.
        $this->putJson('http://127.0.0.1/sites/'.$site->id.'/editor/pages/'.$home->id, ['sections' => []])->assertOk();
        $this->putJson('http://127.0.0.1/sites/'.$site->id.'/editor/theme', ['sections' => ['header' => ['settings' => ['brand' => 'Logo Goods', 'logo' => $item['id']]]]])->assertOk();
        $this->deleteJson($media.'/'.$item['id'])->assertStatus(409)->assertJsonPath('used_on', ['Header, footer or announcement']);
        $this->getJson('http://127.0.0.1/sites/'.$site->id.'/editor/state')->assertOk()
            ->assertJsonPath('media.'.$item['id'].'.thumb', $item['thumb']);
        $this->putJson('http://127.0.0.1/sites/'.$site->id.'/editor/theme', ['sections' => ['header' => ['settings' => ['brand' => 'Logo Goods', 'logo' => null]]]])->assertOk();

        $this->deleteJson($media.'/'.$item['id'])->assertOk();
        foreach ($row->widths as $path) {
            $this->assertFalse(Storage::disk('public')->exists($path), $path);
        }
        $this->assertNull($this->inTenant($site, fn () => SiteMedia::query()->find($item['id'])));
    }

    public function test_editor_api_is_only_for_owners_and_admins_of_the_site(): void
    {
        $site = $this->provisioned('guarded-shop');
        $home = $this->home($site);
        $staff = User::factory()->create(['role' => 'customer_staff']);
        $admin = User::factory()->create(['role' => 'customer_admin']);
        $outsider = User::factory()->create(['role' => 'customer_owner']);
        foreach ([[$staff, 'staff'], [$admin, 'admin']] as [$user, $role]) {
            DB::table('workspace_memberships')->insert([
                'workspace_id' => $site->workspace_id, 'user_id' => $user->id, 'role' => $role,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $base = 'http://127.0.0.1/sites/'.$site->id;
        $pagesBefore = $this->inTenant($site, fn () => SitePage::query()->count());
        $requests = [
            ['GET', $base.'/editor/state'],
            ['GET', $base.'/editor/pages/'.$home->id],
            ['PUT', $base.'/editor/pages/'.$home->id],
            ['POST', $base.'/editor/pages'],
            ['DELETE', $base.'/editor/pages/'.$home->id],
            ['PUT', $base.'/editor/theme'],
            ['POST', $base.'/editor/publish'],
            ['GET', $base.'/editor/revisions'],
            ['GET', $base.'/media'],
            ['POST', $base.'/media'],
            ['DELETE', $base.'/media/1'],
        ];

        foreach ($requests as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized();
        }
        foreach ([[$outsider, 404], [$staff, 403]] as [$user, $status]) {
            $this->actingAs($user);
            foreach ($requests as [$method, $url]) {
                $this->json($method, $url, ['title' => 'x', 'sections' => []])->assertStatus($status);
            }
            $this->get($base.'/preview')->assertStatus($status);
            $this->get($base.'/editor')->assertStatus($status);
            $this->get($base.'/design')->assertStatus($status);
        }
        $this->assertSame($pagesBefore, $this->inTenant($site, fn () => SitePage::query()->count()));

        $this->actingAs($admin)->getJson($base.'/editor/state')->assertOk()->assertJsonPath('site.id', $site->id);
        $this->get($base.'/design')->assertRedirectContains('/sites/'.$site->id.'/editor');
        if (view()->exists('editor.index')) {
            $this->get($base.'/editor')->assertOk();
        }
        // A suspended site is managed by no one.
        $site->update(['status' => 'suspended']);
        $this->getJson($base.'/editor/state')->assertNotFound();
    }

    public function test_preview_shows_the_draft_privately_and_links_pages_to_their_previews(): void
    {
        $site = $this->provisioned('preview-shop');
        $this->actingAs($this->owner);
        $base = 'http://127.0.0.1/sites/'.$site->id.'/editor';
        $home = $this->home($site);
        $about = $this->postJson($base.'/pages', ['title' => 'Zebra studio', 'slug' => 'zebra-studio'])->json('page');
        $hero = app(Registry::class)->make('hero');
        $hero['settings']['heading'] = 'Draft only heading';
        $hero['settings']['button_label'] = 'Read about us';
        $hero['settings']['button_link'] = ['kind' => 'page', 'page' => $about['id']];
        $this->putJson($base.'/pages/'.$home->id, ['sections' => [$hero]])->assertOk();

        $preview = $this->get('http://127.0.0.1/sites/'.$site->id.'/preview')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Draft only heading')
            ->assertSee('/sites/'.$site->id.'/preview/'.$about['id'], false);
        $this->assertStringNotContainsString('data-field=', $preview->getContent());
        $this->get('http://127.0.0.1/sites/'.$site->id.'/preview/'.$home->id.'?editing=1')->assertOk()
            ->assertSee('data-section-id="'.$hero['id'].'"', false)
            ->assertSee('data-field="heading"', false);
        $this->get('http://127.0.0.1/sites/'.$site->id.'/preview/'.$about['id'])->assertOk();
        $this->get('http://127.0.0.1/sites/'.$site->id.'/preview/999999')->assertNotFound();
        $this->get('http://'.$site->platform_host.'/')->assertNotFound();
    }

    public function test_two_sites_keep_their_pages_and_media_apart(): void
    {
        $first = $this->provisioned('first-shop');
        $second = $this->provisioned('second-shop', 'dynamic_website');
        $this->actingAs($this->owner);

        $page = $this->postJson('http://127.0.0.1/sites/'.$first->id.'/editor/pages', ['title' => 'Only on first', 'slug' => 'only-first'])->assertCreated()->json('page');
        $this->assertNotContains('only-first', array_column($this->getJson('http://127.0.0.1/sites/'.$second->id.'/editor/state')->json('pages'), 'slug'));
        // The first site's page id does not open anything on the second site.
        $secondIds = $this->inTenant($second, fn () => SitePage::query()->pluck('id')->all());
        if (! in_array($page['id'], $secondIds, true)) {
            $this->getJson('http://127.0.0.1/sites/'.$second->id.'/editor/pages/'.$page['id'])->assertNotFound();
        }

        if (\extension_loaded('gd') && \function_exists('imagewebp')) {
            $item = $this->post('http://127.0.0.1/sites/'.$first->id.'/media', ['file' => UploadedFile::fake()->createWithContent('a.jpg', $this->jpeg(500, 400))], ['Accept' => 'application/json'])
                ->assertCreated()->json();
            $this->assertSame([], $this->getJson('http://127.0.0.1/sites/'.$second->id.'/media')->json('data'));
            $hero = app(Registry::class)->make('hero');
            $hero['settings']['image'] = $item['id'];
            $this->putJson('http://127.0.0.1/sites/'.$second->id.'/editor/pages/'.$this->home($second)->id, ['sections' => [$hero]])
                ->assertStatus(422)->assertJsonValidationErrors('sections.0.settings.image');
            $this->deleteJson('http://127.0.0.1/sites/'.$second->id.'/media/'.$item['id'])->assertNotFound();
        }

        // Publishing one site leaves the other unpublished.
        $this->postJson('http://127.0.0.1/sites/'.$first->id.'/editor/publish')->assertOk();
        $this->get('http://'.$first->platform_host.'/only-first')->assertOk();
        $this->get('http://'.$second->platform_host.'/only-first')->assertNotFound();
        $this->get('http://'.$second->platform_host.'/')->assertNotFound();
    }

    public function test_sites_migrate_adds_pending_tenant_migrations_to_an_existing_schema(): void
    {
        $site = $this->provisioned('migrate-shop');
        $other = $this->provisioned('migrate-studio', 'dynamic_website');
        // Make the first schema look like one provisioned before the page builder existed.
        $this->inTenant($site, function (): void {
            DB::statement('drop table site_custom_code');
            DB::statement('drop table site_revisions');
            DB::statement('drop table site_media');
            DB::statement('drop table site_pages');
            DB::table('migrations')->where('migration', 'like', '2026_12_04_%')->delete();
            DB::table('migrations')->where('migration', 'like', '2026_12_17_%')->delete();
        });

        [$code, $output] = $this->command('sites:migrate', ['--site' => 'migrate-shop']);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('migrate-shop: 5 migrated', $output);
        $this->inTenant($site, function (): void {
            $this->assertTrue(DB::getSchemaBuilder()->hasTable('site_pages'));
            // Every tenant migration a store has: the shared folder plus the store folder.
            $expected = count(glob(database_path('migrations/tenant/*.php'))) + count(glob(database_path('migrations/tenant/Ecommerce/*.php')));
            $this->assertSame($expected, DB::table('migrations')->count());
        });
        [$code, $output] = $this->command('sites:migrate');
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('migrate-shop: up to date', $output);
        $this->assertStringContainsString('migrate-studio: up to date', $output);
        // Every shared tenant migration plus the website ones (counted from the folders).
        $websiteMigrations = count(glob(database_path('migrations/tenant/*.php'))) + count(glob(database_path('migrations/tenant/Dynamicwebsite/*.php')));
        $this->inTenant($other, fn () => $this->assertSame($websiteMigrations, DB::table('migrations')->count()));
        // The central schema is untouched.
        $this->assertNull(DB::scalar("select to_regclass('site_pages')"));
        $this->assertSame(1, $this->command('sites:migrate', ['--site' => 'no-such-site'])[0]);
    }

    public function test_old_single_page_design_is_converted_into_pages_and_stays_live(): void
    {
        if (! \extension_loaded('gd') || ! \function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP is required for image processing.');
        }
        $site = $this->provisioned('legacy-shop');
        // A site from before the page builder: no pages, an old presentation with pictures.
        $this->inTenant($site, function (): void {
            DB::table('site_pages')->delete();
            DB::table('site_settings')->where('key', 'theme')->delete();
        });
        $images = new ImageProcessor;
        $logo = $images->store(UploadedFile::fake()->createWithContent('logo.png', $this->jpeg(300, 120)), 'sites/'.$site->id.'/design', 600, 240, preserveAlpha: true);
        $heroPath = $images->store(UploadedFile::fake()->createWithContent('hero.jpg', $this->jpeg(1800, 1200)), 'sites/'.$site->id.'/design', 2000, 1400);
        // The row the old design form wrote (draft and live copy).
        $content = [
            'template_key' => 'ecommerce-modern-store', 'template_version' => '1.0.0', 'brand_name' => 'Old Goods',
            'headline' => 'Thrown by hand', 'intro' => 'Stoneware for the table.',
            'about' => "A two-person studio.\n\nWe fire twice.", 'contact_email' => 'hello@old.example',
            'accent_token' => 'sunset', 'show_about' => true, 'show_announcement' => true, 'show_contact' => true,
            'announcement_text' => 'Free delivery over 1500', 'footer_text' => 'Made in Pune.',
            'hero_focus_x' => 20, 'hero_focus_y' => 80, 'hero_height' => 520, 'image_fit' => 'contain',
            'header_style' => 'centered', 'logo_path' => $logo, 'hero_image_path' => $heroPath,
        ];
        $this->inTenant($site, fn () => DB::table('site_settings')->insert(['key' => 'presentation', 'value' => json_encode([
            'draft' => $content, 'draft_saved_at' => now()->toIso8601String(),
            'published' => $content, 'published_at' => now()->toIso8601String(),
        ])]));
        $before = $this->inTenant($site, fn () => DB::table('site_settings')->where('key', 'presentation')->value('value'));
        // The old single-page homepage is gone: nothing is live until the site is converted.
        $this->get('http://'.$site->platform_host.'/')->assertNotFound();

        [$code, $output] = $this->command('sites:convert-to-pages', ['--site' => 'legacy-shop']);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('legacy-shop: converted', $output);

        [$home, $theme, $mediaCount] = $this->inTenant($site, fn () => [
            SitePage::query()->where('kind', 'home')->sole(),
            app(SiteThemeRepository::class)->readCurrentTenant(),
            SiteMedia::query()->count(),
        ]);
        $this->assertSame(2, $mediaCount);
        $this->assertNotNull($home->published);
        $hero = collect($home->published)->firstWhere('type', 'hero')['settings'];
        $this->assertSame('Thrown by hand', $hero['heading']);
        $this->assertSame('Stoneware for the table.', $hero['text']);
        $this->assertIsInt($hero['image']);
        $this->assertSame([20, 80, 520, 'contain'], [$hero['focus_x'], $hero['focus_y'], $hero['height'], $hero['fit']]);
        $about = collect($home->published)->first(fn ($s) => $s['type'] === 'rich-text' && $s['settings']['anchor'] === 'about');
        $this->assertSame('<p>A two-person studio.</p><p>We fire twice.</p>', $about['settings']['body']);
        $this->assertFalse($about['hidden']);
        $published = $theme['published'];
        $this->assertSame('ecommerce-modern-store', $published['template_key']);
        $this->assertSame('sunset', $published['accent_token']);
        $this->assertSame('Old Goods', $published['sections']['header']['settings']['brand']);
        $this->assertSame('centered', $published['sections']['header']['settings']['layout']);
        $this->assertIsInt($published['sections']['header']['settings']['logo']);
        $this->assertTrue($published['sections']['announcement']['settings']['enabled']);
        $this->assertSame('Free delivery over 1500', $published['sections']['announcement']['settings']['text']);
        $this->assertSame('Made in Pune.', $published['sections']['footer']['settings']['text']);
        $this->assertSame('hello@old.example', $published['sections']['footer']['settings']['email']);
        // Only the home page goes live, so the live menus link to its sections (the old site's
        // Shop / About / Contact anchors); the draft menus keep the preset's page links.
        $this->assertSame(['/#shop', '/#about', '/#contact'], array_map(fn ($i) => $i['link']['url'], $published['menus']['header']));
        $this->assertSame(['Shop', 'About', 'Contact'], array_column($published['menus']['footer'], 'label'));
        $this->assertContains('page', array_map(fn ($i) => $i['link']['kind'], $theme['draft']['menus']['header']));
        // The old row is kept as it was, for rollback.
        $this->assertSame($before, $this->inTenant($site, fn () => DB::table('site_settings')->where('key', 'presentation')->value('value')));
        // The live site now renders the converted pages.
        $this->get('http://'.$site->platform_host.'/')->assertOk()->assertSee('Thrown by hand')->assertSee('We fire twice.')
            ->assertSee('href="/#about"', false)->assertSee('--accent:#a23b1e', false)->assertSee('object-position:20% 80%', false);

        // Idempotent: skipped while pages exist; --force rebuilds them and reuses the imported pictures.
        $this->assertStringContainsString('legacy-shop: skipped', $this->command('sites:convert-to-pages', ['--site' => 'legacy-shop'])[1]);
        [$code, $output] = $this->command('sites:convert-to-pages', ['--site' => 'legacy-shop', '--force' => true]);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('legacy-shop: converted', $output);
        $this->assertSame(2, $this->inTenant($site, fn () => SiteMedia::query()->count()));
        $this->assertSame(1, $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->count()));
    }

    public function test_two_kinds_of_site_publish_separately_with_escaped_text_accent_and_draft_state(): void
    {
        $store = $this->provisioned('north-goods');
        $studio = $this->provisioned('field-studio', 'dynamic_website', 'dynamic-creative-portfolio');
        $this->actingAs($this->owner);
        $storeEditor = 'http://127.0.0.1/sites/'.$store->id.'/editor';
        $studioEditor = 'http://127.0.0.1/sites/'.$studio->id.'/editor';
        $storeHome = $this->home($store);
        $hero = app(Registry::class)->make('hero');

        // Draft state: saved but never published.
        $hero['settings']['heading'] = 'Everyday things, thoughtfully made';
        $this->putJson($storeEditor.'/pages/'.$storeHome->id, ['sections' => [$hero]])->assertOk();
        $this->putJson($storeEditor.'/theme', ['sections' => ['header' => ['settings' => ['brand' => 'North Goods']]]])->assertOk();
        $state = $this->getJson($storeEditor.'/state')->assertOk();
        $this->assertSame('draft', $state->json('theme_status'));
        $this->assertNotNull($state->json('theme_saved_at'));
        $this->assertNull($state->json('published_at'));
        $this->get('http://127.0.0.1/sites/'.$store->id.'/preview')->assertOk()
            ->assertSee('Everyday things, thoughtfully made')->assertSee('North Goods')->assertSee('noindex,nofollow', false);
        $this->get('http://'.$store->platform_host.'/')->assertNotFound();

        $this->postJson($storeEditor.'/publish')->assertOk();
        $this->assertSame('live', $this->getJson($storeEditor.'/state')->json('theme_status'));
        $this->get('http://'.$store->platform_host.'/')->assertOk()
            ->assertSee('Everyday things, thoughtfully made')->assertSee('North Goods')->assertDontSee('noindex', false);

        // A new heading and accent stay in the draft until published again.
        $hero['settings']['heading'] = 'A new draft only';
        $this->putJson($storeEditor.'/pages/'.$storeHome->id, ['sections' => [$hero]])->assertOk();
        $this->putJson($storeEditor.'/theme', ['accent_token' => 'plum'])->assertOk();
        $this->assertSame('changed', $this->getJson($storeEditor.'/state')->json('theme_status'));
        $this->get('http://'.$store->platform_host.'/')->assertDontSee('A new draft only')->assertDontSee('#623044', false);
        $this->get('http://127.0.0.1/sites/'.$store->id.'/preview')->assertSee('A new draft only')->assertSee('--accent:#623044', false);
        $this->postJson($storeEditor.'/publish')->assertOk();
        $this->get('http://'.$store->platform_host.'/')->assertSee('A new draft only')->assertSee('--accent:#623044', false);

        // Typed markup is shown as text, never run.
        $studioHome = $this->home($studio);
        $hero['settings']['heading'] = '<script>alert(1)</script> Ideas in motion';
        $this->putJson($studioEditor.'/pages/'.$studioHome->id, ['sections' => [$hero]])->assertOk();
        $this->putJson($studioEditor.'/theme', ['sections' => ['header' => ['settings' => ['brand' => 'Field Studio']]]])->assertOk();
        $this->postJson($studioEditor.'/publish')->assertOk();
        $this->get('http://'.$studio->platform_host.'/')->assertOk()
            ->assertSee('Field Studio')->assertSee('data-template="dynamic-creative-portfolio"', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; Ideas in motion', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get('http://'.$store->platform_host.'/')->assertDontSee('Field Studio');
        $this->get('http://'.$studio->platform_host.'/')->assertDontSee('North Goods');

        // Templates and accents are limited to the site's own kind and the preset list.
        $this->putJson($storeEditor.'/theme', ['template_key' => 'dynamic-creative-portfolio'])->assertStatus(422)->assertJsonValidationErrors('template_key');
        $this->putJson($storeEditor.'/theme', ['accent_token' => 'url(javascript:alert(1))'])->assertStatus(422)->assertJsonValidationErrors('accent_token');
        $this->putJson($storeEditor.'/theme', ['template_key' => 'ecommerce-editorial-boutique'])->assertOk();
        $this->get('http://127.0.0.1/sites/'.$store->id.'/preview')->assertSee('data-template="ecommerce-editorial-boutique"', false);
        $this->get('http://'.$store->platform_host.'/')->assertSee('data-template="ecommerce-modern-store"', false);
    }

    public function test_hero_picture_is_re_encoded_and_its_focal_point_and_accent_reach_preview_and_live_site(): void
    {
        if (! \extension_loaded('gd') || ! \function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP is required for image processing.');
        }
        $site = $this->provisioned('focus-store');
        $this->actingAs($this->owner);
        $editor = 'http://127.0.0.1/sites/'.$site->id.'/editor';
        $bytes = $this->jpeg(2400, 1800)."\xFF\xFESECRET-PAYLOAD-NOT-PIXELS";
        $item = $this->post('http://127.0.0.1/sites/'.$site->id.'/media', ['file' => UploadedFile::fake()->createWithContent('hero.jpg', $bytes)], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        $row = $this->inTenant($site, fn () => SiteMedia::query()->findOrFail($item['id']));
        $this->assertSame('image/webp', $row->mime);
        $this->assertStringEndsWith('.webp', $row->path);
        $stored = Storage::disk('public')->get($row->path);
        $this->assertStringNotContainsString('SECRET-PAYLOAD-NOT-PIXELS', $stored);
        $this->assertSame([1600, 1200], array_slice(getimagesizefromstring($stored), 0, 2));

        $hero = app(Registry::class)->make('hero');
        $hero['settings'] = ['heading' => 'Framed just right', 'image' => $item['id'], 'layout' => 'split', 'focus_x' => 20, 'focus_y' => 80] + $hero['settings'];
        $this->putJson($editor.'/pages/'.$this->home($site)->id, ['sections' => [$hero]])->assertOk();
        $this->putJson($editor.'/theme', ['accent_token' => 'sunset'])->assertOk();

        $this->get('http://127.0.0.1/sites/'.$site->id.'/preview')->assertOk()
            ->assertSee('object-position:20% 80%', false)->assertSee('#a23b1e', false)
            ->assertSee(SiteMedia::urlFor($row->widths[400]).' 400w', false);
        $this->get('http://'.$site->platform_host.'/')->assertNotFound();
        $this->postJson($editor.'/publish')->assertOk();
        $this->get('http://'.$site->platform_host.'/')->assertOk()
            ->assertSee('object-position:20% 80%', false)->assertSee('#a23b1e', false);
    }

    public function test_removing_a_picture_from_the_draft_keeps_it_live_until_published(): void
    {
        if (! \extension_loaded('gd') || ! \function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP is required for image processing.');
        }
        $site = $this->provisioned('logo-store');
        $this->actingAs($this->owner);
        $editor = 'http://127.0.0.1/sites/'.$site->id.'/editor';
        $logo = $this->post('http://127.0.0.1/sites/'.$site->id.'/media', ['file' => UploadedFile::fake()->createWithContent('logo.png', $this->jpeg(300, 120))], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        // Compare by path: the live site and the central host print different hosts.
        $logoPath = (string) parse_url($logo['url'], PHP_URL_PATH);
        $this->putJson($editor.'/theme', ['sections' => ['header' => ['settings' => ['brand' => 'Logo Goods', 'logo' => $logo['id']]]]])->assertOk();
        $this->postJson($editor.'/publish')->assertOk();
        $this->get('http://'.$site->platform_host.'/')->assertOk()->assertSee($logoPath, false);

        // Saving other changes keeps the logo; clearing it changes the draft only.
        $this->putJson($editor.'/theme', ['accent_token' => 'navy'])->assertOk()->assertJsonPath('theme.sections.header.settings.logo', $logo['id']);
        $this->putJson($editor.'/theme', ['sections' => ['header' => ['settings' => ['brand' => 'Logo Goods', 'logo' => null]]]])->assertOk()
            ->assertJsonPath('theme.sections.header.settings.logo', null);
        $this->get('http://'.$site->platform_host.'/')->assertSee($logoPath, false);
        $this->get('http://127.0.0.1/sites/'.$site->id.'/preview')->assertDontSee($logoPath, false);
        // Still live, so it cannot be deleted yet.
        $this->deleteJson('http://127.0.0.1/sites/'.$site->id.'/media/'.$logo['id'])->assertStatus(409);
        $this->postJson($editor.'/publish')->assertOk();
        $this->get('http://'.$site->platform_host.'/')->assertDontSee($logoPath, false);
        $this->deleteJson('http://127.0.0.1/sites/'.$site->id.'/media/'.$logo['id'])->assertOk();
    }

    private function provisioned(string $slug, string $type = 'ecommerce', ?string $template = null): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, array_filter([
            'store_name' => 'Same display name', 'domain' => $slug, 'template_key' => $template,
        ]), $type);
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();

        return Tenant::query()->findOrFail($tenant->id);
    }

    /** Runs an artisan command with its own output buffer (commands here call other commands). @return array{int, string} */
    private function command(string $name, array $parameters = []): array
    {
        $buffer = new \Symfony\Component\Console\Output\BufferedOutput;
        $code = Artisan::call($name, $parameters, $buffer);

        return [$code, $buffer->fetch()];
    }

    private function home(Tenant $site): SitePage
    {
        return $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->sole());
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
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 30, 110, 80));
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
