<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Models\SiteTemplate;
use App\Models\User;
use App\Services\Mcp\McpKeys;
use App\Services\OwnSite;

/**
 * A super admin's AI app designs the platform's own pages and gallery templates, and can only save drafts: a person
 * puts them live. Nobody else reaches them, and no right lets an app publish there.
 */
class McpPlatformDesignTest extends McpSiteTestCase
{
    private const HOST = 'http://127.0.0.1';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['email' => 'admin@brand.test', 'role' => 'super_admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
    }

    public function test_drafts_of_the_own_website_go_live_only_when_a_person_says_so(): void
    {
        $every = array_keys(McpKeys::SCOPES);
        $key = $this->key($this->admin, $every);
        $this->assertFalse($this->tool($key, 'get_studio_website')['exists']);
        $made = $this->tool($key, 'set_up_studio_website');
        $site = $this->provision($made['site_id']);
        app()->forgetScopedInstances();
        $this->assertTrue(app(OwnSite::class)->is($site));
        $id = ['site_id' => $site->id];

        // It is nobody's ordinary site, and it is listed apart.
        $list = $this->tool($key, 'list_sites');
        $this->assertSame([], $list['sites']);
        $this->assertSame([[$site->id, 'studio_website', true]], array_map(static fn (array $s): array => [$s['id'], $s['platform'], $s['drafts_only']], $list['platform_sites']));

        // The app writes a sales page with its search text.
        $page = $this->tool($key, 'create_page', $id + ['title' => 'Spring offer'])['page'];
        $first = $this->tool($key, 'get_page', $id + ['page_id' => $page['id']])['sections'][0]['id'] ?? null;
        $this->tool($key, 'update_page', $id + ['page_id' => $page['id'], 'seo_title' => 'Spring offer: a shop in a day', 'seo_description' => 'Open your shop this spring.',
            'changes' => [['action' => 'add', 'type' => 'rich-text', 'settings' => ['heading' => 'Half price until May']] + ($first ? ['after' => $first] : [])]]);
        $state = $this->tool($key, 'get_studio_website');
        $this->assertSame('draft', collect($state['pages'])->firstWhere('id', $page['id'])['status']);
        $this->assertSame(self::HOST.'/spring-offer', collect($state['pages'])->firstWhere('id', $page['id'])['address']);

        // Not live, and no right of the app makes it live.
        $this->get(self::HOST.'/spring-offer')->assertNotFound();
        $this->assertStringContainsString('only when a person publishes', $this->refused($key, 'publish_site', $id));
        $this->get(self::HOST.'/spring-offer')->assertNotFound();
        $this->get(self::HOST.'/')->assertOk()->assertSee('Create your site');

        // The person looks at the drafts and puts them live.
        $this->actingAs($this->admin)->get(self::HOST.'/platform/website')->assertOk()->assertSee('Spring offer')->assertSee('Put live');
        $this->actingAs($this->admin)->post(self::HOST.'/platform/website/publish')->assertRedirect(self::HOST.'/platform/website');
        $this->app['auth']->forgetGuards();
        app()->forgetScopedInstances();
        $live = $this->get(self::HOST.'/spring-offer')->assertOk()->assertSee('Half price until May')->getContent();
        $this->assertStringContainsString('<title>Spring offer: a shop in a day</title>', $live);
        $this->assertStringContainsString('<meta name="description" content="Open your shop this spring.">', $live);
        $this->assertStringContainsString('<link rel="canonical" href="'.self::HOST.'/spring-offer">', $live);
        $this->assertStringContainsString('<meta property="og:title" content="Spring offer: a shop in a day">', $live);
        $this->assertStringNotContainsString('noindex', $live);
        // The same page at the site's working address names the platform's address.
        $this->assertStringContainsString('<link rel="canonical" href="'.rtrim((string) config('app.url'), '/').'/spring-offer">', $this->live($site, '/spring-offer'));
        $map = $this->get(self::HOST.'/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.self::HOST.'/spring-offer</loc>', $map);
        $this->assertStringContainsString('<loc>'.self::HOST.'/</loc>', $map);

        // Live now, so the app cannot change what visitors see at once, nor take the page away.
        $this->assertStringContainsString('page is live', $this->refused($key, 'update_page', $id + ['page_id' => $page['id'], 'seo_title' => 'Changed']));
        $this->assertStringContainsString('page is live', $this->refused($key, 'delete_page', $id + ['page_id' => $page['id']]));
        $this->tool($key, 'update_page', $id + ['page_id' => $page['id'], 'changes' => [['action' => 'add', 'type' => 'rich-text', 'settings' => ['heading' => 'Only a draft again']]]]);
        $this->assertStringNotContainsString('Only a draft again', $this->get(self::HOST.'/spring-offer')->getContent());

        // The home page stays the built-in one until the person switches.
        $this->get(self::HOST.'/')->assertOk()->assertSee('Create your site');
        $this->actingAs($this->admin)->put(self::HOST.'/platform/website/home', ['on' => 1])->assertRedirect(self::HOST.'/platform/website')->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        app()->forgetScopedInstances();
        $this->assertTrue(app(OwnSite::class)->homeIsOn());
        \Illuminate\Support\Facades\Exceptions::fake();
        $this->get(self::HOST.'/');
        \Illuminate\Support\Facades\Exceptions::assertNothingReported();
        $home = $this->get(self::HOST.'/')->assertOk()->assertDontSee('Create your site')->getContent();
        $this->assertStringContainsString('"@type":"WebSite"', $home);
    }

    public function test_only_a_super_admin_with_the_right_reaches_platform_sites(): void
    {
        $every = array_keys(McpKeys::SCOPES);
        $site = $this->provision(app(OwnSite::class)->setUp($this->admin)->id);
        app()->forgetScopedInstances();
        $id = ['site_id' => $site->id];

        // A customer cannot get the right, whatever they ask for.
        $customer = $this->key($this->owner, $every);
        $this->assertNotContains(McpKeys::PLATFORM, McpKeys::offeredTo($this->owner));
        $this->assertNotContains('get_studio_website', $this->tools($customer));
        $this->assertArrayNotHasKey('platform_sites', $this->tool($customer, 'list_sites'));
        foreach (['get_site', 'publish_site'] as $tool) {
            $this->assertStringContainsString('no site with this id', $this->refused($customer, $tool, $id));
        }
        $this->actingAs($this->owner)->get(self::HOST.'/platform/website')->assertForbidden();
        $this->actingAs($this->owner)->post(self::HOST.'/platform/website/publish')->assertForbidden();
        $this->actingAs($this->owner)->get(self::HOST.'/connect-ai')->assertOk()->assertDontSee(McpKeys::SCOPES[McpKeys::PLATFORM][0]);
        $this->actingAs($this->admin)->get(self::HOST.'/connect-ai')->assertOk()->assertSee(McpKeys::SCOPES[McpKeys::PLATFORM][0]);
        $this->app['auth']->forgetGuards();

        // A super admin without the right: even with the right to publish, the site is not theirs here.
        $plain = $this->key($this->admin, array_values(array_diff($every, [McpKeys::PLATFORM])));
        $this->assertNotContains('get_studio_website', $this->tools($plain));
        $this->assertSame([], $this->tool($plain, 'list_sites')['sites']);
        foreach (['get_site' => [], 'publish_site' => [], 'create_page' => ['title' => 'X']] as $tool => $more) {
            $this->assertStringContainsString('no site with this id', $this->refused($plain, $tool, $id + $more));
        }

        // The right needs the right to edit, and ends when the person is no super admin any more.
        try {
            $this->key($this->admin, [McpKeys::PLATFORM, 'sites:read']);
            $this->fail('A key that designs without editing was made.');
        } catch (\Illuminate\Validation\ValidationException $refused) {
            $this->assertStringContainsString('also needs', $refused->getMessage());
        }
        $key = $this->key($this->admin, $every);
        $this->tool($key, 'get_site', $id);
        $this->admin->forceFill(['role' => 'customer_owner'])->save();
        $this->assertNotContains('get_studio_website', $this->tools($key));
        $this->assertStringContainsString('no site with this id', $this->refused($key, 'get_site', $id));
    }

    public function test_a_gallery_template_is_designed_as_a_draft(): void
    {
        $key = $this->key($this->admin, array_keys(McpKeys::SCOPES));
        $made = $this->tool($key, 'create_platform_template', ['name' => 'Warm bakery', 'key' => 'warm-bakery', 'kind' => 'dynamic_website',
            'style' => (string) array_key_first(\App\Site\TemplateRegistry::STYLES), 'based_on' => 'dynamic-business-professional'])['template'];
        $site = $this->provision($made['workspace']['site_id']);
        $id = ['site_id' => $site->id];
        $template = SiteTemplate::query()->where('key', 'warm-bakery')->firstOrFail();
        $this->assertSame(['draft', 0], [$template->status, (int) $template->version]);

        $listed = collect($this->tool($key, 'list_platform_templates')['templates'])->firstWhere('key', 'warm-bakery');
        $this->assertSame([false, 0, $site->id], [$listed['in_gallery'], $listed['released_version'], $listed['workspace']['site_id']]);
        $this->assertSame('gallery_template', collect($this->tool($key, 'list_sites')['platform_sites'])->firstWhere('id', $site->id)['platform']);

        $home = collect($this->tool($key, 'get_site', $id)['pages'])->firstWhere('kind', 'home')['id'];
        $this->tool($key, 'update_page', $id + ['page_id' => $home, 'changes' => [['action' => 'add', 'type' => 'rich-text', 'settings' => ['heading' => 'Baked at dawn']]]]);
        $this->assertStringContainsString('only when a person publishes', $this->refused($key, 'publish_site', $id));

        // Customers still cannot see or use it.
        $this->assertSame(['draft', 0], [$template->fresh()->status, (int) $template->fresh()->version]);
        $customer = $this->key($this->owner, array_keys(McpKeys::SCOPES));
        $this->assertNotContains('warm-bakery', array_column($this->tool($customer, 'list_gallery_templates', ['kind' => 'dynamic_website'])['templates'], 'key'));
        $this->assertStringContainsString('no site with this id', $this->refused($customer, 'get_site', $id));
        $this->assertNotContains('create_platform_template', $this->tools($customer));
    }
}
