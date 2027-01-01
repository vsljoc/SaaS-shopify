<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant\SitePage;
use App\Notifications\SiteNews;
use App\Services\DomainProbe;
use App\Services\SiteDomains;
use App\Services\SitePageService;
use App\Services\SitePublishing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MakesStores;
use Tests\TestCase;

/** The blog, moved pages, publishing at a planned time, visitor numbers and own addresses. */
final class SiteLiveTest extends TestCase
{
    use MakesStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStores();
    }

    public function test_a_post_comes_out_on_its_day_and_its_text_is_safe(): void
    {
        $site = $this->site('varnam-blog', 'dynamic_website');
        $site->update(['timezone' => 'Asia/Kolkata']);
        $this->get($this->host($site).'/blog')->assertNotFound();
        $url = $this->tool($site, '/posts');
        $this->get($url)->assertOk()->assertSee('Write your first post');
        $this->get($url.'/new')->assertOk();
        $this->post($url, ['title' => '', 'body' => 'x', 'status' => 'published'])->assertSessionHasErrors('title');
        Carbon::setTestNow('2027-03-01 06:00:00');
        $this->post($url, ['title' => 'Our kiln', 'body' => "## Heat\n\n**1200** degrees <script>alert(1)</script> [bad](javascript:alert(1))", 'status' => 'published', 'when' => '2027-03-01T12:00'])->assertSessionHasNoErrors();
        $this->post($url, ['title' => 'Our kiln', 'body' => 'x', 'status' => 'draft'])->assertSessionHasErrors('title');
        $this->get($this->host($site).'/blog/our-kiln')->assertNotFound();
        $this->get($url)->assertSee('Waiting for its day')->assertSee('1 Mar 2027, 12:00');
        Carbon::setTestNow('2027-03-01 06:31:00'); // 12:01 in India
        $this->get($this->host($site).'/blog')->assertOk()->assertSee('Our kiln');
        $this->get($this->host($site).'/blog/our-kiln')->assertOk()->assertSee('<h2>Heat</h2>', false)->assertSee('<strong>1200</strong>', false)->assertDontSee('<script>alert(1)', false)->assertDontSee('javascript:alert', false);
        $this->get($this->host($site).'/sitemap.xml')->assertOk()->assertSee('/blog/our-kiln');
        $id = $this->in($site, fn () => \App\Models\Tenant\SitePost::query()->value('id'));
        $this->get($this->tool($site, '/posts/'.$id))->assertOk()->assertSee('2027-03-01T12:00');
        $this->actingAs($this->person())->get('http://127.0.0.1/sites/'.$site->id.'/posts/'.$id)->assertForbidden();
        $this->delete($this->tool($site, '/posts/'.$id))->assertRedirect();
        $this->get($this->host($site).'/blog/our-kiln')->assertNotFound();
    }

    public function test_moved_pages_lead_on_and_never_in_a_circle(): void
    {
        $site = $this->site('varnam-moved');
        $url = $this->tool($site, '/live');
        $this->get($url)->assertOk()->assertSee('Moved pages');
        $this->post($url.'/redirects', ['from' => 'https://old.example.com/Catalog/Lamps.html', 'to' => '/shop'])->assertSessionHasNoErrors();
        $this->get($this->host($site).'/catalog/lamps.html?utm=1')->assertStatus(301)->assertRedirect($this->host($site).'/shop?utm=1');
        $this->get($this->host($site).'/catalog/other.html')->assertNotFound();
        $this->post($url.'/redirects', ['from' => '/a', 'to' => '/b']);
        $this->post($url.'/redirects', ['from' => '/b', 'to' => '/a'])->assertSessionHasErrors('to');
        foreach (['//evil.example', 'javascript:alert(1)', 'http://x.example'] as $bad) {
            $this->post($url.'/redirects', ['from' => '/c', 'to' => $bad])->assertSessionHasErrors('to');
        }
        // A page that is there always wins.
        $this->post($url.'/redirects', ['from' => '/shop', 'to' => '/b']);
        $this->get($this->host($site).'/shop')->assertOk();
        // A page that gets another address keeps its old one alive.
        $page = app(SitePageService::class);
        $this->in($site, fn () => SitePage::query()->create(['title' => 'Care', 'slug' => 'care', 'kind' => SitePage::KIND_PAGE, 'visible' => true, 'draft' => [], 'published' => [], 'published_at' => now(), 'sort_order' => 9]));
        $id = $this->in($site, fn () => SitePage::query()->where('slug', 'care')->value('id'));
        $page->save($this->owner, $site, (int) $id, ['slug' => 'washing']);
        $this->get($this->host($site).'/care')->assertRedirect($this->host($site).'/washing');
        $this->get('http://127.0.0.1/no/such/page')->assertNotFound();
    }

    public function test_changes_go_out_at_the_planned_time_or_the_planner_hears_why_not(): void
    {
        Notification::fake();
        $site = $this->site('varnam-later');
        $url = $this->tool($site, '/live');
        $id = $this->in($site, function (): int {
            $page = SitePage::query()->where('kind', 'home')->sole();
            $page->update(['draft' => array_slice($page->draft, 0, 1)]);

            return (int) $page->id;
        });
        $status = fn (): string => $this->in($site, fn () => SitePage::query()->findOrFail($id)->status());
        $this->assertNotSame('live', $status());
        $this->post($url.'/plan', ['publish_at' => '2020-01-01T10:00'])->assertSessionHasErrors('publish_at');
        $this->post($url.'/plan', ['publish_at' => now('Asia/Kolkata')->addHours(2)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Planned for');
        $publishing = app(SitePublishing::class);
        $this->assertSame(0, $publishing->due());
        Carbon::setTestNow(now()->addHours(3));
        $this->assertSame([1, 0], [$publishing->due(), $publishing->due()]);
        $this->assertSame('live', $status());
        $this->assertNull($site->refresh()->publish_at);
        // Planned by somebody who may not do it any more.
        $gone = $this->person();
        $site->update(['publish_at' => now()->subMinute(), 'publish_by' => $gone->id]);
        $this->assertSame(0, $publishing->due());
        Notification::assertSentTo($gone, SiteNews::class);
    }

    public function test_visits_are_counted_without_keeping_who_came(): void
    {
        $site = $this->site('varnam-visits');
        $phone = ['User-Agent' => 'Mozilla/5.0 (iPhone) Mobile', 'Referer' => 'https://www.google.com/search'];
        $this->withHeaders($phone)->get($this->host($site).'/')->assertOk();
        $this->withHeaders($phone)->get($this->host($site).'/shop')->assertOk();
        $this->flushHeaders()->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0)'])->get($this->host($site).'/')->assertOk();
        $this->flushHeaders()->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get($this->host($site).'/');
        $this->flushHeaders()->withHeaders(['User-Agent' => 'Mozilla/5.0 (Mac)', 'DNT' => '1'])->get($this->host($site).'/');
        $this->flushHeaders()->withHeaders(['User-Agent' => 'Mozilla/5.0 (Mac)'])->get($this->host($site).'/account/login');
        $rows = $this->in($site, fn () => DB::connection('tenant')->table('site_visits')->get()->mapWithKeys(fn ($r) => [$r->kind.':'.$r->name => [(int) $r->views, (int) $r->visitors]])->all());
        ksort($rows);
        $this->assertSame(['all:' => [3, 2], 'device:Computer' => [1, 1], 'device:Phone' => [1, 1], 'page:/' => [2, 2], 'page:/shop' => [1, 0], 'source:' => [1, 1], 'source:google.com' => [2, 1]], $rows);
        $this->flushHeaders();
        $this->get($this->tool($site, '/visitors?days=7'))->assertOk()->assertSee('google.com')->assertSee('Most opened pages');
        $this->actingAs($this->person())->get('http://127.0.0.1/sites/'.$site->id.'/visitors')->assertForbidden();
    }

    public function test_an_own_address_works_only_after_it_is_proved(): void
    {
        $site = $this->site('varnam-own');
        $other = $this->site('varnam-rival');
        $world = new class extends DomainProbe
        {
            public array $txt = [];

            public array $ips = [];

            public bool $safe = false;

            public function txt(string $name): array
            {
                return $this->txt[$name] ?? [];
            }

            public function addresses(string $name): array
            {
                return $this->ips[$name] ?? [];
            }

            public function secure(string $name): bool
            {
                return $this->safe;
            }
        };
        $this->app->instance(DomainProbe::class, $world);
        config(['platform.server_ips' => '203.0.113.9']);
        $url = $this->tool($site, '/live');
        foreach (['localhost', 'varnam-rival.localhost', 'not a name', '203.0.113.9', 'https://x.com/path'] as $bad) {
            $this->post($url.'/domains', ['domain' => $bad])->assertSessionHasErrors('domain');
        }
        $this->post($url.'/domains', ['domain' => 'https://WWW.Varnam.example/'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('_site-check.www.varnam.example')->assertSee('203.0.113.9');
        $row = DB::table('site_domains')->sole();
        $check = $url.'/domains/'.$row->id.'/check';
        // It leads here already, and still nobody gets it without the proof.
        $world->ips['www.varnam.example'] = ['203.0.113.9'];
        $this->post($check)->assertSessionHas('status', fn (string $s) => str_contains($s, 'TXT record is not there'));
        $this->get('http://www.varnam.example/')->assertNotFound();
        $world->txt['_site-check.www.varnam.example'] = ['something', $row->token];
        $this->post($check);
        $this->get('http://www.varnam.example/')->assertOk();
        $this->assertSame(['www.varnam.example'], app(SiteDomains::class)->leadingHere());
        $this->put($url.'/domains/main', ['domain_id' => $row->id])->assertSessionHasErrors('domain');
        $world->safe = true;
        $this->post($check);
        $this->put($url.'/domains/main', ['domain_id' => $row->id])->assertSessionHasNoErrors();
        $this->assertStringContainsString('//www.varnam.example/shop', $site->refresh()->publicUrl('/shop'));
        $this->get($this->host($site).'/shop?x=1')->assertRedirect('https://www.varnam.example/shop?x=1');
        // Taken: nobody else can have it, and nobody else can touch it.
        $this->post($this->tool($other, '/live').'/domains', ['domain' => 'www.varnam.example'])->assertSessionHasErrors('domain');
        $this->delete($this->tool($other, '/live').'/domains/'.$row->id)->assertNotFound();
        $this->delete($url.'/domains/'.$row->id)->assertSessionHasNoErrors();
        $this->assertNull($site->refresh()->main_domain);
        $this->get('http://www.varnam.example/')->assertNotFound();
        $this->get($this->host($site).'/shop')->assertOk();
    }
}
