<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Models\UserTemplate;
use Illuminate\Support\Facades\Storage;

/** A person's own templates: copied from the gallery or a site, changed, used for sites, and seen by nobody else. */
class McpTemplatesTest extends McpSiteTestCase
{
    public function test_a_gallery_template_is_copied_changed_and_used_for_a_new_site(): void
    {
        $key = $this->key($this->owner);
        $gallery = collect($this->tool($key, 'list_gallery_templates', ['kind' => 'dynamic_website'])['templates']);
        $this->assertTrue($gallery->firstWhere('key', 'dynamic-business-professional')['can_be_copied']);
        $this->assertFalse($gallery->firstWhere('key', 'hotel-grand-atlas')['can_be_copied']);
        $this->refused($key, 'create_my_template', ['name' => 'Hotel', 'from' => 'gallery', 'source' => 'hotel-grand-atlas']);
        $original = $this->tool($key, 'get_template', ['template' => 'dynamic-business-professional', 'page' => 'home']);

        $made = $this->tool($key, 'create_my_template', ['name' => 'Oak look', 'from' => 'gallery', 'source' => 'dynamic-business-professional']);
        $mine = ['my_template_id' => $made['my_template_id']];
        $this->assertSame([$made['my_template_id']], array_column($this->tool($key, 'list_my_templates')['my_templates'], 'my_template_id'));

        $first = $this->tool($key, 'get_template', $mine + ['page' => 'home'])['page']['sections'][0]['id'];
        $picture = $this->tool($key, 'add_my_template_picture', $mine + ['url' => 'https://pics.example.com/oak.png', 'alt' => 'Oak table'])['picture'];
        $saved = $this->tool($key, 'save_my_template_page', $mine + ['page' => 'home', 'changes' => [['action' => 'add', 'type' => 'rich-text', 'after' => $first, 'settings' => ['heading' => 'Made from oak']]]]);
        $this->assertSame('Made from oak', $saved['changed'][0]['settings']['heading']);
        $this->assertSame('our-wood', $this->tool($key, 'save_my_template_page', $mine + ['title' => 'Our wood', 'changes' => [['action' => 'add', 'type' => 'rich-text', 'settings' => ['heading' => 'Where it grows']]]])['page']['page']);
        $this->tool($key, 'update_my_template_design', $mine + ['announcement' => ['settings' => ['text' => 'Oak week', 'enabled' => true]], 'menus' => ['header' => [['label' => 'Wood', 'link' => ['kind' => 'page', 'page' => 'our-wood']]]]]);
        $this->tool($key, 'update_my_template', $mine + ['name' => 'Oak and ash']);
        $this->assertSame($original['page'], $this->tool($key, 'get_template', ['template' => 'dynamic-business-professional', 'page' => 'home'])['page'], 'the gallery template stays as it is');

        // The owner sees it in the browser; nobody else finds it.
        $preview = 'http://127.0.0.1/connect-ai/templates/'.$made['my_template_id'];
        $this->get($preview)->assertRedirect();
        $this->actingAs($this->owner)->get($preview)->assertOk()->assertSee('Made from oak')->assertSee('Oak week')->assertSee('Oak and ash')->assertSee($made['my_template_id'].'?page=our-wood', false);
        $this->get($preview.'?page=our-wood')->assertOk()->assertSee('Where it grows');
        $this->get('http://127.0.0.1/connect-ai')->assertOk()->assertSee('Oak and ash');
        $this->actingAs($this->other)->get($preview)->assertNotFound();
        $this->delete($preview)->assertNotFound();
        $theirs = $this->key($this->other);
        $this->assertSame([], $this->tool($theirs, 'list_my_templates')['my_templates']);
        $gone = $this->refused($theirs, 'get_template', ['my_template_id' => '0190c9f0-0000-7000-8000-000000000000']);
        foreach ([['get_template', []], ['update_my_template', ['name' => 'x']], ['save_my_template_page', ['title' => 'x']], ['delete_my_template_page', ['page' => 'about']], ['update_my_template_design', ['accent' => 'template']],
            ['add_my_template_picture', ['url' => 'https://pics.example.com/a.png', 'alt' => 'x']], ['delete_my_template', []]] as [$name, $arguments]) {
            $this->assertSame($gone, $this->refused($theirs, $name, $mine + $arguments), $name);
        }
        $this->refused($theirs, 'create_my_template', ['name' => 'x', 'from' => 'my_template', 'source' => $made['my_template_id']]);
        $this->refused($theirs, 'create_site', ['name' => 'Copy cat', 'address' => 'copy-cat', 'kind' => 'dynamic_website'] + $mine);

        // A new site made with it, then the look changed on a site that exists.
        $id = $this->tool($key, 'create_site', ['name' => 'Oak Shop', 'address' => 'oak-shop', 'kind' => 'dynamic_website'] + $mine)['site']['id'];
        $site = $this->provision($id);
        $state = $this->tool($key, 'get_site', ['site_id' => $id]);
        $this->assertContains('our-wood', array_column($state['pages'], 'slug'));
        $this->assertSame('Oak week', $state['design']['announcement']['settings']['text']);
        $this->tool($key, 'publish_site', ['site_id' => $id]);
        $this->assertStringContainsString('Made from oak', $this->live($site));
        $this->assertStringContainsString('Where it grows', $this->live($site, '/our-wood'));

        // Another person cannot put it on their own site either.
        $their = $this->site($this->other, 'other-site');
        $this->refused($theirs, 'apply_template', ['site_id' => $their->id, 'mode' => 'replace'] + $mine);

        // Deleting it takes its pictures along and leaves the site alone.
        $folder = UserTemplate::query()->findOrFail($made['my_template_id'])->folder();
        $files = static fn (): array => array_filter(Storage::disk('public')->allFiles(), static fn (string $f): bool => str_contains($f, $folder));
        $this->assertNotEmpty($files(), $picture['name'] ?? '');
        $this->tool($key, 'delete_my_template', $mine);
        $this->assertSame([], $files());
        $this->assertStringContainsString('Made from oak', $this->live($site));
    }

    public function test_a_site_becomes_a_template_for_another_site(): void
    {
        $key = $this->key($this->owner);
        $source = $this->site($this->owner, 'oak-first');
        $target = $this->site($this->owner, 'oak-second');
        $home = collect($this->tool($key, 'get_site', ['site_id' => $source->id])['pages'])->firstWhere('kind', 'home')['id'];
        $this->tool($key, 'update_page', ['site_id' => $source->id, 'page_id' => $home, 'changes' => [['action' => 'add', 'type' => 'rich-text', 'after' => 'start', 'settings' => ['heading' => 'From the first site']]]]);
        $made = $this->tool($key, 'create_my_template', ['name' => 'First', 'from' => 'site', 'source' => $source->id]);
        $copy = $this->tool($key, 'create_my_template', ['name' => 'Second', 'from' => 'my_template', 'source' => $made['my_template_id']]);
        $empty = $this->tool($key, 'create_my_template', ['name' => 'Empty', 'from' => 'empty', 'source' => 'dynamic-creative-portfolio']);
        $this->assertSame(['home'], $empty['pages']);

        // The copy stands on its own.
        $this->tool($key, 'delete_my_template', ['my_template_id' => $made['my_template_id']]);
        $this->tool($key, 'delete_my_template_page', ['my_template_id' => $copy['my_template_id'], 'page' => 'about']);
        $this->refused($key, 'delete_my_template_page', ['my_template_id' => $copy['my_template_id'], 'page' => 'home']);
        $this->tool($key, 'apply_template', ['site_id' => $target->id, 'my_template_id' => $copy['my_template_id'], 'mode' => 'replace']);
        $there = collect($this->tool($key, 'get_site', ['site_id' => $target->id])['pages'])->firstWhere('kind', 'home')['id'];
        $this->assertSame('From the first site', $this->tool($key, 'get_page', ['site_id' => $target->id, 'page_id' => $there])['sections'][0]['settings']['heading']);
        $this->tool($key, 'undo_template', ['site_id' => $target->id]);

        // The wrong kind of site, and a store copied as a template.
        $store = $this->site($this->owner, 'oak-store', 'ecommerce');
        $this->refused($key, 'apply_template', ['site_id' => $store->id, 'my_template_id' => $copy['my_template_id'], 'mode' => 'replace']);
        $shop = $this->tool($key, 'create_my_template', ['name' => 'Shop', 'from' => 'site', 'source' => $store->id]);
        $this->assertSame('ecommerce', $shop['kind']);
        $this->actingAs($this->owner)->get('http://127.0.0.1/connect-ai/templates/'.$shop['my_template_id'])->assertOk();
        // A key without the right to read sites cannot copy one.
        $this->assertStringContainsString('may not look at sites', $this->refused($this->key($this->owner, ['templates:read', 'templates:write']), 'create_my_template', ['name' => 'x', 'from' => 'site', 'source' => $store->id]));
    }
}
