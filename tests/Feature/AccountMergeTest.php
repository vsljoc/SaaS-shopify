<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Calendar\BookingPage;
use App\Services\AccountMerge;
use App\Services\Accounts;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiPlans;
use App\Services\Billing\PlanLimits;
use App\Support\SiteMembers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\MakesStores;
use Tests\TestCase;

/** Everything of a person comes together in one account, nothing gets lost, and it can be taken back. */
final class AccountMergeTest extends TestCase
{
    use MakesStores;

    private string $a;

    private string $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStores();
        $this->a = app(Accounts::class)->of($this->owner)->id;
        $this->b = (string) Str::uuid();
        DB::table('workspaces')->insert(['id' => $this->b, 'owner_id' => $this->owner->id, 'name' => 'Second'] + $this->now());
        $this->member($this->b, $this->owner->id, 'owner');
    }

    private function now(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }

    private function member(string $workspace, int $user, string $role): void
    {
        DB::table('workspace_memberships')->insert(['workspace_id' => $workspace, 'user_id' => $user, 'role' => $role] + $this->now());
    }

    /** The same things in a workspace, so all that can clash does. @return array<string, mixed> */
    private function fill(string $ws, string $name, int $pieces): array
    {
        $t = $this->now();
        $o = $this->owner->id;
        $r = ['ws' => $ws];
        $r['hours'] = DB::table('cal_schedules')->insertGetId(['workspace_id' => $ws, 'user_id' => $o, 'name' => $name, 'timezone' => 'UTC', 'weekly' => '{}', 'overrides' => '[]', 'is_default' => true] + $t);
        $r['type'] = DB::table('cal_event_types')->insertGetId(['workspace_id' => $ws, 'slug' => 'intro', 'title' => 'Intro '.$name, 'kind' => 'one_on_one', 'durations' => '[30]', 'location' => 'phone', 'questions' => '[]', 'is_active' => true, 'created_by' => $o] + $t);
        DB::table('cal_event_type_hosts')->insert(['event_type_id' => $r['type'], 'user_id' => $o, 'weight' => 1, 'is_active' => true]);
        $r['page'] = DB::table('cal_booking_pages')->insertGetId(['workspace_id' => $ws, 'slug' => 'page-'.Str::lower($name), 'title' => $name, 'is_active' => true] + $t);
        $r['contact'] = DB::table('cal_contacts')->insertGetId(['workspace_id' => $ws, 'email' => 'guest@example.test', 'name' => 'Guest', 'notes' => 'Notes '.$name] + $t);
        $r['booking'] = DB::table('cal_bookings')->insertGetId(['workspace_id' => $ws, 'event_type_id' => $r['type'], 'host_id' => $o, 'uid' => (string) Str::uuid(), 'title' => 'Intro', 'status' => 'confirmed', 'starts_at' => now()->addDays($pieces), 'ends_at' => now()->addDays($pieces)->addHour(), 'location' => 'phone'] + $t);
        $r['attendee'] = DB::table('cal_booking_attendees')->insertGetId(['booking_id' => $r['booking'], 'contact_id' => $r['contact'], 'seat' => 1, 'name' => 'Guest', 'email' => 'guest@example.test', 'timezone' => 'UTC', 'status' => 'confirmed', 'manage_key' => Str::random(48), 'idempotency_key' => (string) Str::uuid()] + $t);
        $r['feed'] = bin2hex(random_bytes(24));
        DB::table('cal_calendar_feeds')->insert(['workspace_id' => $ws, 'user_id' => $o, 'feed_key' => $r['feed']] + $t);
        $r['pay'] = (string) Str::uuid();
        DB::table('cal_payment_accounts')->insert(['id' => $r['pay'], 'workspace_id' => $ws, 'provider' => 'stripe', 'credentials' => 'x', 'live' => false, 'active' => true, 'created_by' => $o] + $t);
        $r['bot'] = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $r['bot'], 'workspace_id' => $ws, 'name' => 'Desk', 'purpose' => 'Help', 'created_by' => $o] + $t);
        DB::table('ai_chat_teams')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $ws, 'name' => 'Sales'] + $t);
        app(AiCredits::class)->grant($ws, AiCredits::units((string) $pieces), $o, (string) Str::uuid(), 'Bought');
        $r['place'] = DB::table('inv_places')->insertGetId(['workspace_id' => $ws, 'name' => 'Shop '.$name, 'is_main' => true] + $t);
        $r['item'] = DB::table('inv_items')->insertGetId(['workspace_id' => $ws, 'sku' => 'CUP', 'name' => 'Cup '.$name, 'on_hand' => $pieces] + $t);
        DB::table('inv_settings')->insert(['workspace_id' => $ws, 'lead_days' => 7, 'cover_days' => 30] + $t);

        return $r;
    }

    private function plan(string $ws, array $features): string
    {
        $plan = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $plan, 'code' => 'p-'.$plan, 'name' => 'Plan', 'category' => 'all', 'version' => 1, 'active' => true] + $this->now());
        foreach ($features as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }
        $id = (string) Str::uuid();
        DB::table('billing_subscriptions')->insert(['id' => $id, 'workspace_id' => $ws, 'plan_id' => $plan, 'status' => 'active', 'period_starts_at' => now()->subDay(), 'period_ends_at' => now()->addDays(20), 'auto_renew' => true] + $this->now());

        return $id;
    }

    /** All rows a move may touch, to compare before and after undoing. */
    private function picture(): array
    {
        $out = [];
        foreach (['workspaces', 'workspace_memberships', 'tenants', 'cal_schedules', 'cal_event_types', 'cal_booking_pages', 'cal_contacts', 'cal_bookings', 'cal_booking_attendees', 'cal_calendar_feeds', 'cal_payment_accounts', 'ai_assistants', 'ai_chat_teams', 'ai_accounts',
            'ai_credit_grants', 'ai_ledger', 'inv_places', 'inv_items', 'inv_place_stock', 'inv_settings', 'billing_subscriptions', 'cal_old_links'] as $table) {
            $out[$table] = DB::table($table)->get()->map(static fn (object $r): string => json_encode(array_diff_key((array) $r, ['updated_at' => 1, 'last_used_at' => 1, 'suspended' => 1, 'id' => $table === 'workspace_memberships' ? 1 : null])))->sort()->values()->all();
        }

        return $out;
    }

    public function test_two_workspaces_become_one_account_and_come_apart_again(): void
    {
        $one = $this->fill($this->a, 'One', 3);
        $two = $this->fill($this->b, 'Two', 5);
        $site = $this->site('merge-site');
        DB::table('tenants')->where('id', $site->id)->update(['workspace_id' => $this->b]);
        $first = $this->plan($this->a, ['ai.assistants' => 1, 'ai.monthly_credits' => 10, 'calendar.event_types' => 1]);
        $second = $this->plan($this->b, ['ai.assistants' => 1, 'ai.monthly_credits' => 20, 'calendar.event_types' => 1]);
        app(AiPlans::class)->sync($this->a);
        app(AiPlans::class)->sync($this->b);
        $both = $this->person();
        $half = $this->person();
        $this->member($this->a, $both->id, 'admin');
        $this->member($this->b, $both->id, 'staff');
        $this->member($this->a, $half->id, 'admin');
        SiteMembers::put($site, $half->id, 'staff');
        $before = $this->picture();
        $merge = app(AccountMerge::class);

        // Trying changes nothing.
        $trial = $merge->run($this->owner, false);
        $this->assertSame(1, $trial['merged']);
        $this->assertNotSame([], $trial['notes']);
        $this->assertSame($before, $this->picture());

        $this->assertSame($trial, $merge->run($this->owner, true));
        $this->assertSame([], $merge->waiting($this->owner->id));
        $this->assertSame(0, $merge->run($this->owner, true)['merged'], 'A second time there is nothing left to do.');
        $this->assertSame($this->a, $site->refresh()->workspace_id);

        // Calendar: every address leads where it led, and its hours and money stay the same.
        $type = DB::table('cal_event_types')->find($two['type']);
        $this->assertSame([$this->a, 'intro-2', $two['hours'], $two['pay']], [$type->workspace_id, $type->slug, $type->schedule_id, $type->payment_account_id]);
        $this->assertSame($two['type'], BookingPage::query()->find($two['page'])->typeAt('intro')->id);
        $this->assertSame($two['type'], BookingPage::query()->find($two['page'])->typeAt('intro-2')->id);
        $this->assertSame($one['type'], BookingPage::query()->find($one['page'])->typeAt('intro')->id);
        $this->assertSame(1, DB::table('cal_schedules')->where(['workspace_id' => $this->a, 'is_default' => true])->count());
        $this->assertSame($one['contact'], DB::table('cal_booking_attendees')->where('id', $two['attendee'])->value('contact_id'));
        $this->assertSame("Notes One\n\nNotes Two", DB::table('cal_contacts')->where('id', $one['contact'])->value('notes'));
        foreach ([$one, $two] as $r) {
            $this->assertSame(2, substr_count($this->get(route('calendar.feed', $r['feed']))->assertOk()->getContent(), 'BEGIN:VEVENT'), 'Both feeds show the whole calendar.');
        }

        // Credits: 3 + 5 bought, 10 + 20 of the plans; the plan that stayed behind still gives its own next month.
        $account = DB::table('ai_accounts')->where('workspace_id', $this->a)->first();
        $this->assertSame(AiCredits::units('38'), (int) $account->balance);
        $this->assertSame(0, (int) DB::table('ai_accounts')->where('workspace_id', $this->b)->value('balance'));
        app(AiPlans::class)->sync($this->a);
        app(AiPlans::class)->sync($this->b);
        $this->assertSame(AiCredits::units('38'), (int) DB::table('ai_accounts')->where('id', $account->id)->value('balance'), 'No month is given twice.');
        $this->assertSame([2, 2, 30], array_map(fn (string $key): int => app(AiPlans::class)->limit($this->a, $key), ['ai.assistants', 'calendar.event_types', 'ai.monthly_credits']));
        $this->assertSame([true, false], [(bool) DB::table('billing_subscriptions')->where('id', $first)->value('auto_renew'), (bool) DB::table('billing_subscriptions')->where('id', $second)->value('auto_renew')]);

        // Stock: two cups stay two products, and each piece is where it was.
        $this->assertSame(['CUP' => 3, 'CUP-2' => 5], DB::table('inv_items')->where('workspace_id', $this->a)->orderBy('sku')->pluck('on_hand', 'sku')->all());
        $this->assertSame([$two['place'] => 5], DB::table('inv_place_stock')->where('item_id', $two['item'])->pluck('on_hand', 'place_id')->all());
        $this->assertSame([$one['place']], DB::table('inv_places')->where(['workspace_id' => $this->a, 'is_main' => true])->pluck('id')->all());

        // Nobody sees more than before.
        $this->assertSame('staff', DB::table('workspace_memberships')->where(['workspace_id' => $this->a, 'user_id' => $both->id])->value('role'));
        $this->assertFalse(DB::table('workspace_memberships')->where(['workspace_id' => $this->a, 'user_id' => $half->id])->exists());
        $this->assertSame('staff', SiteMembers::role($half->id, $site));
        // An old link opens the account.
        $this->assertSame($this->a, app(AiCredits::class)->workspace($this->owner, $this->b)->id);

        $this->assertSame(1, $merge->undo($this->owner));
        $this->assertSame($before, $this->picture());
        $this->assertSame(0, $merge->undo($this->owner));
    }

    public function test_the_only_plan_comes_along_and_one_person_never_touches_another(): void
    {
        config(['platform_billing.free' => ['sites.count' => 1] + $this->freeAllowance()]);
        $sub = $this->plan($this->b, ['products.count' => 50, 'sites.count' => 3]);
        DB::table('workspaces')->where('id', $this->a)->update(['account_user_id' => $this->owner->id]);
        $other = $this->person();
        $theirs = app(Accounts::class)->of($other)->id;
        $this->fill($theirs, 'Other', 2);
        $mine = $this->fill($this->b, 'Two', 5);
        $left = DB::table('cal_event_types')->where('workspace_id', $theirs)->get()->toJson();
        config(['platform_billing.free_credits' => 20]);
        $had = (int) DB::table('ai_accounts')->where('workspace_id', $theirs)->value('balance');
        app(AiPlans::class)->sync($theirs);
        app(AiPlans::class)->sync($theirs);
        $this->assertSame($had + AiCredits::units('20'), (int) DB::table('ai_accounts')->where('workspace_id', $theirs)->value('balance'), 'free credits come once');
        config(['platform_billing.free_credits' => 0]);
        app(AccountMerge::class)->run($this->owner, true);
        $this->assertSame([$this->a, true], [DB::table('billing_subscriptions')->where('id', $sub)->value('workspace_id'), (bool) DB::table('billing_subscriptions')->where('id', $sub)->value('auto_renew')]);
        $this->assertSame(3, app(PlanLimits::class)->limit($this->a, 'sites.count'));
        $this->assertSame([$this->a, 'intro', null], array_values((array) DB::table('cal_event_types')->where('id', $mine['type'])->first(['workspace_id', 'slug', 'payment_account_id'])));
        $this->assertSame($this->a, DB::table('cal_payment_accounts')->where('id', $mine['pay'])->value('workspace_id'));
        $this->assertSame($left, DB::table('cal_event_types')->where('workspace_id', $theirs)->get()->toJson());
        $this->assertSame($theirs, app(Accounts::class)->find($other->id)->id);
    }

    public function test_the_command_only_tries_unless_it_is_told_to(): void
    {
        $this->fill($this->a, 'One', 3);
        $this->fill($this->b, 'Two', 5);
        $this->artisan('accounts:merge')->expectsOutputToContain('Trial only, nothing was changed. 1 person, 0 not possible.')->assertSuccessful();
        $this->assertNull(DB::table('workspaces')->where('id', $this->b)->value('merged_into'));
        $this->artisan('accounts:merge', ['--really' => true])->expectsOutputToContain('maintenance')->assertFailed();
        $this->artisan('accounts:merge', ['--undo' => true])->assertFailed();
        $this->assertNull(DB::table('workspaces')->where('id', $this->b)->value('merged_into'));
    }
}
