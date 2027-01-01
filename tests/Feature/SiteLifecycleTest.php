<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant;
use App\Notifications\SiteNews;
use App\Services\SiteLifecycle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesStores;
use Tests\TestCase;

/** Taking a site offline, deleting it, bringing it back, removing it for good, and giving it to somebody else. */
final class SiteLifecycleTest extends TestCase
{
    use MakesStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStores();
        Notification::fake();
    }

    public function test_the_platform_takes_a_site_and_a_person_offline(): void
    {
        $site = $this->site('life-offline');
        $boss = $this->person('super_admin');
        $people = 'http://127.0.0.1/platform/people';
        $this->actingAs($this->owner)->get($people)->assertForbidden();
        $this->actingAs($boss)->get($people)->assertOk()->assertSee($this->owner->email);
        $this->get($people.'?q=NOBODYHERE')->assertOk()->assertSee('Nobody found');
        $this->get($people.'/sites?q=LIFE-off')->assertOk()->assertSee('Varnam Test');
        $this->get($people.'/'.$this->owner->id)->assertOk()->assertSee('life-offline');
        $this->post($people.'/sites/'.$site->id.'/offline', [])->assertSessionHasErrors('reason');
        $this->post($people.'/sites/'.$site->id.'/offline', ['reason' => 'Sells copies'])->assertSessionHasNoErrors();
        $this->get($this->host($site).'/')->assertStatus(503)->assertSee('not available')->assertDontSee('Sells copies');
        $this->actingAs($this->owner)->get('http://127.0.0.1/sites')->assertOk()->assertSee('Sells copies');
        $this->get('http://127.0.0.1/sites/'.$site->id.'/products')->assertNotFound();
        Notification::assertSentTo($this->owner, SiteNews::class, fn (SiteNews $n) => str_contains(implode(' ', $n->lines), 'Sells copies'));
        $this->actingAs($boss)->post($people.'/sites/'.$site->id.'/online')->assertSessionHasNoErrors();
        $this->get($this->host($site).'/')->assertOk();

        $this->post($people.'/'.$this->owner->id.'/lock', ['reason' => 'Chargebacks', 'sites' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('suspended', $site->refresh()->status);
        $this->post($people.'/'.$boss->id.'/lock', ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->owner->refresh())->get('http://127.0.0.1/sites')->assertRedirect('http://127.0.0.1/auth/login');
        $this->assertGuest();
        $this->post('http://127.0.0.1/auth/login', ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHasErrors(['email' => 'This account is locked. Write to us if you think it is a mistake.']);
        $this->actingAs($boss)->post($people.'/'.$this->owner->id.'/unlock')->assertSessionHasNoErrors();
        $this->assertNull($this->owner->refresh()->suspended_at);
        $this->assertTrue(DB::table('audit_log')->where('action', 'platform.people.sites.suspend')->where('tenant_id', $site->id)->exists());
    }

    public function test_a_deleted_site_can_come_back_and_is_gone_after_a_month(): void
    {
        Storage::fake('public');
        $keep = $this->site('life-keep');
        $site = $this->site('life-delete');
        $page = 'http://127.0.0.1/sites/'.$site->id.'/ownership';
        $this->actingAs($this->person())->get($page)->assertNotFound();
        $this->actingAs($this->owner)->get($page)->assertOk();
        $this->delete($page, ['name' => 'Something', 'password' => 'password'])->assertSessionHasErrors('name');
        $this->delete($page, ['name' => 'varnam test', 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertSame('active', $site->refresh()->status);
        $this->delete($page, ['name' => 'varnam test', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->get($this->host($site).'/')->assertNotFound();
        $this->get('http://127.0.0.1/sites')->assertOk()->assertSee('Bring it back');
        $this->actingAs($this->person())->post($page.'/restore')->assertNotFound();
        $this->actingAs($this->owner)->post($page.'/restore')->assertSessionHasNoErrors();
        $this->get($this->host($site).'/')->assertOk();

        $this->delete($page, ['name' => 'Varnam Test', 'password' => 'password'])->assertSessionHasNoErrors();
        Storage::disk('public')->put('sites/'.$site->id.'/media/a.txt', 'x');
        Storage::disk('public')->put('sites/'.$keep->id.'/media/a.txt', 'x');
        $life = app(SiteLifecycle::class);
        Carbon::setTestNow(now()->addDays(29));
        $this->assertSame([], $life->purgeDue());
        Carbon::setTestNow(now()->addDays(2));
        $this->assertSame([$site->platform_host], $life->purgeDue());
        $this->assertNull(Tenant::query()->find($site->id));
        $this->assertFalse((bool) DB::scalar('select exists (select 1 from information_schema.schemata where schema_name = ?)', [$site->schema_name]));
        $this->assertSame(0, DB::table('domains')->where('tenant_id', $site->id)->count());
        Storage::disk('public')->assertMissing('sites/'.$site->id.'/media/a.txt');
        // The other site is untouched, and the address is free again.
        Storage::disk('public')->assertExists('sites/'.$keep->id.'/media/a.txt');
        $this->get($this->host($keep).'/')->assertOk();
        $this->assertSame('active', $this->site('life-delete')->status);
    }

    public function test_a_site_goes_to_the_person_it_was_offered_to_and_nobody_else(): void
    {
        $site = $this->site('life-give');
        $new = $this->person();
        $other = $this->person();
        $page = 'http://127.0.0.1/sites/'.$site->id.'/ownership';
        $this->actingAs($this->owner)->post($page.'/offer', ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post($page.'/offer', ['email' => strtoupper($new->email), 'password' => 'password', 'stays' => '1'])->assertSessionHasNoErrors();
        $link = null;
        Notification::assertSentOnDemand(SiteNews::class, function (SiteNews $n) use (&$link): bool {
            $link = $n->action[1];

            return true;
        });
        $this->get($page)->assertOk()->assertSee('Withdraw the offer');
        $this->actingAs($other)->get($link)->assertOk()->assertSee('This offer can’t be used')->assertDontSee('Varnam Test');
        $this->post($link)->assertNotFound();
        $this->actingAs($new)->get($link)->assertOk()->assertSee('Take over Varnam Test');
        $this->post($link)->assertRedirect();
        $site->refresh();
        $this->assertSame($new->id, (int) $site->owner_id);
        $this->assertSame($new->id, (int) DB::table('workspaces')->where('id', $site->workspace_id)->value('owner_id'));
        $this->assertSame(['admin', 'owner'], DB::table('workspace_memberships')->where('workspace_id', $site->workspace_id)->orderBy('role')->pluck('role')->all());
        $this->assertTrue($new->can('invite', $site));
        $this->assertFalse($this->owner->can('invite', $site));
        $this->assertTrue($this->owner->can('manage', $site));
        $this->post($link)->assertNotFound();
        $this->actingAs($this->owner)->get($page)->assertNotFound();
    }
}
