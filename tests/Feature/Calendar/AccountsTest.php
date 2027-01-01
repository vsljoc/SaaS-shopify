<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Services\Accounts;
use App\Services\Ai\AiCredits;
use Illuminate\Support\Facades\DB;

/** Everybody has one account, and it stays the same one whatever sites they add. */
final class AccountsTest extends CalendarTestCase
{
    public function test_adding_or_renaming_a_site_never_changes_what_opens(): void
    {
        $open = fn (): string => app(AiCredits::class)->workspace($this->owner)->id;
        $this->assertSame($this->workspace->id, $open());
        // Before, the first name in the alphabet opened.
        $site = $this->site($this->owner, 'AAA first in the list');
        DB::table('workspaces')->where('id', $this->workspace->id)->update(['name' => 'zzz last in the list']);
        $this->assertSame($this->workspace->id, $open());
        $this->actingAs($this->owner)->get(route('calendar.bookings.index'))->assertOk()->assertViewHas('workspace', fn (object $w): bool => $w->id === $this->workspace->id);
        // What is in another workspace can still be opened by choosing it.
        $this->assertSame($site->workspace_id, app(AiCredits::class)->workspace($this->owner, $site->workspace_id)->id);
    }

    public function test_the_workspace_with_a_plan_becomes_the_account_then_the_one_in_use_then_the_oldest(): void
    {
        $accounts = app(Accounts::class);
        $ben = $this->user('Ben', 'ben@example.test');
        $old = $this->site($ben, 'Old')->workspace_id;
        DB::table('workspaces')->where('id', $old)->update(['created_at' => now()->subYear()]);
        $used = $this->site($ben, 'Used')->workspace_id;
        $this->assertSame($old, $accounts->choose($ben->id)->id);
        $this->eventType(workspace: (object) ['id' => $used]);
        $this->assertSame($used, $accounts->choose($ben->id)->id);
        $paid = $this->workspaceFor($ben, 'Paid', 2)->id;
        $this->assertSame($paid, $accounts->choose($ben->id)->id);
        $this->assertNull($accounts->find($ben->id), 'Looking does not write anything.');
        $this->assertSame($paid, $accounts->of($ben)->id);
        DB::table('billing_subscriptions')->where('workspace_id', $paid)->delete();
        $this->assertSame($paid, $accounts->of($ben)->id, 'Once chosen it stays.');
    }

    public function test_a_new_person_gets_an_account_and_a_helper_sees_the_one_they_help_in(): void
    {
        $new = $this->user('Mia', 'mia@example.test');
        $account = app(AiCredits::class)->workspace($new);
        $this->assertSame(['Mia', $new->id, $new->id], [$account->name, (int) $account->owner_id, (int) $account->account_user_id]);
        $this->assertSame($account->id, app(AiCredits::class)->workspace($new)->id);
        $this->assertSame('owner', DB::table('workspace_memberships')->where(['workspace_id' => $account->id, 'user_id' => $new->id])->value('role'));

        $helper = $this->user('Ravi', 'ravi@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $helper->id, 'role' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame($this->workspace->id, app(AiCredits::class)->workspace($helper)->id);
        $this->assertNull(app(Accounts::class)->find($helper->id));
    }

    public function test_the_report_lists_who_has_more_than_one_and_writes_nothing(): void
    {
        $site = $this->site($this->owner, 'Shop');
        $this->eventType(['slug' => 'same']);
        $this->eventType(['slug' => 'same'], workspace: (object) ['id' => $site->workspace_id]);
        foreach (['2027_01_07_000001_create_inventory_tables'] as $m) {
            (require database_path('migrations/'.$m.'.php'))->up();
        }
        $before = DB::table('workspaces')->orderBy('id')->get()->toJson();
        $this->artisan('accounts:report')->expectsTable(['Person', 'Workspaces', 'Sites', 'Current plans', 'Team members', 'Names used twice', 'Account'],
            [[$this->owner->id, 2, 1, 1, 0, 1, $this->workspace->id]])->assertSuccessful();
        $this->assertSame($before, DB::table('workspaces')->orderBy('id')->get()->toJson());
    }
}
