<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AiCredits;
use App\Services\Ai\WebChats;
use App\Services\SiteConnections;
use App\Support\SiteMembers;
use Illuminate\Support\Facades\DB;

/** Being on the team of one site opens that site and nothing else of its owner. */
final class SiteTeamTest extends CalendarTestCase
{
    private Tenant $a;

    private Tenant $b;

    private User $mia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        (require database_path('migrations/2026_11_30_000003_create_workspace_invitations.php'))->up();
        (require database_path('migrations/2027_01_24_000002_invite_people_to_one_site.php'))->up();
        DB::table('workspaces')->where('id', $this->workspace->id)->update(['account_user_id' => $this->owner->id]);
        $this->a = $this->site($this->owner, 'Site A', ['workspace_id' => $this->workspace->id]);
        $this->b = $this->site($this->owner, 'Site B', ['workspace_id' => $this->workspace->id]);
        $this->mia = $this->user('Mia', 'mia@example.test');
        SiteMembers::put($this->a, $this->mia->id, 'admin');
    }

    public function test_an_admin_of_one_site_sees_neither_the_other_site_nor_the_account(): void
    {
        $this->assertTrue($this->mia->can('manage', $this->a));
        $this->assertFalse($this->mia->can('manage', $this->b));
        $this->assertSame([$this->a->id], app(SiteConnections::class)->sites($this->mia)->pluck('id')->all());
        $this->assertTrue($this->owner->can('manage', $this->b));

        $mine = ['workspace' => $this->workspace->id];
        $this->actingAs($this->mia);
        foreach (['calendar.bookings.index', 'calendar.event-types.index', 'calendar.pages.index', 'calendar.contacts.index', 'ai.assistants.index', 'ai.inbox.index', 'billing.index', 'billing.checkout', 'inventory.stock'] as $route) {
            $this->get(route($route, $mine))->assertNotFound();
        }
        $this->assertTrue(app(WebChats::class)->teamWorkspaces($this->mia)->isEmpty());
        // Without a choice they get an account of their own, never the one of the site's owner.
        $this->assertNotSame($this->workspace->id, app(AiCredits::class)->workspace($this->mia)->id);
    }

    public function test_the_owner_decides_for_each_person_about_the_account(): void
    {
        $this->actingAs($this->owner)->get(route('sites.team', $this->a->id))->assertOk()->assertSee('Calendar, chats and stock')->assertSee('No access');
        $set = fn (string $access) => $this->post(route('sites.team.account', [$this->a->id, $this->mia->id]), ['access' => $access]);
        $set('boss')->assertSessionHasErrors('access');
        $set('staff')->assertSessionHasNoErrors();
        $role = fn () => DB::table('workspace_memberships')->where(['workspace_id' => $this->workspace->id, 'user_id' => $this->mia->id])->value('role');
        $this->assertSame('staff', $role());
        $this->actingAs($this->mia)->get(route('calendar.bookings.index', ['workspace' => $this->workspace->id]))->assertOk();
        // Nobody can give it to themselves.
        $set('admin')->assertNotFound();
        $this->assertSame('staff', $role());
        $this->actingAs($this->owner)->post(route('sites.team.account', [$this->a->id, $this->owner->id]), ['access' => 'none'])->assertNotFound();
        $set('none')->assertSessionHasNoErrors();
        $this->assertNull($role());

        // Who is on a second site keeps it until they leave that one too.
        $set('admin');
        SiteMembers::put($this->b, $this->mia->id, 'staff');
        $this->post(route('sites.team.remove', [$this->a->id, $this->mia->id]))->assertSessionHasNoErrors();
        $this->assertSame('admin', $role());
        $this->post(route('sites.team.remove', [$this->b->id, $this->mia->id]))->assertSessionHasNoErrors();
        $this->assertNull($role());
        $this->assertNotNull(DB::table('workspace_memberships')->where(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id])->value('role'));
    }
}
