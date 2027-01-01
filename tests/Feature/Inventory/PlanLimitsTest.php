<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Billing\FeatureCatalog;
use App\Models\Inventory\Channel;
use App\Models\User;
use App\Notifications\WorkspaceInvitationNotification;
use App\Services\Attention;
use App\Services\Billing\PlanLimits;
use App\Services\Inventory\Places;
use App\Services\Inventory\Purchases;
use App\Services\WorkspaceInvitationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CallsMcp;

/** What a plan, an override and no plan at all allow. Products and pictures are in Tests\Feature\PlanLimitsSiteTest. */
final class PlanLimitsTest extends InventoryTestCase
{
    use CallsMcp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mcpTables();
        (require database_path('migrations/2026_11_30_000003_create_workspace_invitations.php'))->up();
        (require database_path('migrations/2027_01_24_000002_invite_people_to_one_site.php'))->up();
        config(['platform_billing.free' => $this->freeAllowance()]);
        $this->actingAs($this->owner);
    }

    /** Puts a workspace on a new plan for a month. @param array<string, int|null|false> $features limit, null = unlimited, false = off */
    private function plan(array $features, ?string $workspace = null): string
    {
        $workspace ??= $this->workspace->id;
        $plan = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $plan, 'code' => 'p-'.$plan, 'name' => 'Plan', 'category' => 'ecommerce', 'version' => 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($features as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => $limit !== false, 'limit_quantity' => $limit === false ? null : $limit]);
        }
        DB::table('billing_subscriptions')->where('workspace_id', $workspace)->delete();
        DB::table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'plan_id' => $plan, 'status' => 'active', 'period_starts_at' => now()->subDay(), 'period_ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);

        return $plan;
    }

    private function limits(): PlanLimits
    {
        return app(PlanLimits::class);
    }

    private function refused(callable $do, string $field, string $words): void
    {
        try {
            $do();
        } catch (ValidationException $e) {
            $this->assertSame([$field], array_keys($e->errors()));
            $this->assertStringContainsString($words, $e->errors()[$field][0]);

            return;
        }
        $this->fail('Nothing stopped it: '.$words);
    }

    public function test_an_override_counts_before_the_plan_and_the_plan_before_what_is_free(): void
    {
        $id = $this->workspace->id;
        $this->assertSame([20, 1, 250 * 1024 ** 2, 0, 1, 0], array_map(fn (string $key) => $this->limits()->limit($id, $key), ['products.count', 'staff.seats', 'storage.media_bytes', 'inventory.marketplaces', 'inventory.places', 'inventory.purchases']));

        $this->plan(['products.count' => 250, 'staff.seats' => null, 'storage.media_bytes' => false]);
        // A plan without pictures still leaves what is free.
        $this->assertSame([250, null, 250 * 1024 ** 2], array_map(fn (string $key) => $this->limits()->limit($id, $key), ['products.count', 'staff.seats', 'storage.media_bytes']));
        $this->assertSame(2, $this->limits()->limit($id, 'sites.count'), 'a plan from before sites were counted was for one site, next to the free one');
        foreach (array_diff(FeatureCatalog::LATER, ['sites.count']) as $key) {
            $this->assertNull($this->limits()->limit($id, $key), 'a plan from before '.$key.' existed does not limit it');
        }

        DB::table('billing_admin_overrides')->insert(['workspace_id' => $id, 'actor_id' => $this->owner->id, 'feature_key' => 'products.count', 'enabled' => true, 'limit_quantity' => 900, 'expires_at' => now()->addDays(3), 'reason' => 'Trial', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(900, $this->limits()->limit($id, 'products.count'));
        $this->travel(4)->days();
        $this->assertSame(250, $this->limits()->limit($id, 'products.count'));
        $this->travel(2)->months();
        $this->assertSame([20, 1], [$this->limits()->limit($id, 'products.count'), $this->limits()->limit($id, 'staff.seats')], 'the plan is over');

        $this->owner->forceFill(['role' => 'super_admin'])->save();
        $this->assertNull($this->limits()->limit($id, 'products.count'), 'the owner of the platform has no limits');
    }

    public function test_marketplaces_need_a_plan_and_stop_at_its_number(): void
    {
        $page = route('inventory.channels.create', ['kind' => 'meesho', 'workspace' => $this->workspace->id]);
        $add = fn (string $kind) => $this->post(route('inventory.channels.store', ['kind' => $kind, 'workspace' => $this->workspace->id]), ['name' => ucfirst($kind)]);

        $this->get($page)->assertOk()->assertSee('Marketplaces need a plan. Choose one to use this.')->assertSee('See plans');
        $add('meesho')->assertSessionHasErrors(['name' => 'Marketplaces need a plan. Choose one to use this.']);
        // By keys: said before Amazon is asked anything.
        $this->post(route('inventory.channels.store', ['kind' => 'amazon', 'workspace' => $this->workspace->id]), [])->assertSessionHasErrors();
        $this->assertSame(0, Channel::query()->count());

        $this->plan(['inventory.marketplaces' => 1, 'inventory.orders' => 500]);
        $this->get($page)->assertOk()->assertDontSee('First fix');
        $add('meesho')->assertSessionHasNoErrors();
        $add('myntra')->assertSessionHasErrors(['name' => 'The plan includes 1 marketplace, and you have 1. Disconnect one, or change the plan.']);
        $this->get(route('inventory.channels.index', ['workspace' => $this->workspace->id]))->assertOk()->assertSee('The plan includes 1 marketplace, and you have 1.');

        // Disconnecting one makes room again.
        Channel::query()->update(['removed_at' => now()]);
        $add('myntra')->assertSessionHasNoErrors();

        // The plan is over: what is connected stays as it is.
        DB::table('billing_subscriptions')->delete();
        $this->assertSame([null, Channel::ACTIVE], array_values(Channel::query()->where('kind', 'myntra')->first(['removed_at', 'status'])->getAttributes()));
        $add('ajio')->assertSessionHasErrors('name');
    }

    public function test_signing_in_at_a_marketplace_is_not_started_without_room(): void
    {
        $this->marketplaceApp('ebay');
        $start = route('inventory.channels.sign-in', ['kind' => 'ebay', 'workspace' => $this->workspace->id]);
        $this->get($start)->assertRedirect(route('inventory.channels.create', ['kind' => 'ebay', 'workspace' => $this->workspace->id]))->assertSessionHasErrors(['sign_in' => 'Marketplaces need a plan. Choose one to use this.']);
        $this->plan(['inventory.marketplaces' => 1]);
        $this->assertStringContainsString('ebay.com', (string) $this->get($start)->assertRedirect()->headers->get('Location'));
    }

    public function test_a_plan_counts_for_everything_its_owner_has(): void
    {
        $second = $this->workspaceFor($this->owner, 'Asha Two');
        $this->plan(['inventory.marketplaces' => 2, 'products.count' => 250], $second->id);
        $this->assertSame([2, 2], [$this->limits()->limit($this->workspace->id, 'inventory.marketplaces'), $this->limits()->limit($second->id, 'inventory.marketplaces')]);
        $this->assertSame(250, $this->limits()->limit($this->workspace->id, 'products.count'));
        $this->channel('meesho');
        $this->channel('myntra', ['workspace_id' => $second->id]);
        $this->assertNotNull($this->limits()->refusal($this->workspace->id, 'inventory.marketplaces'));

        $other = $this->workspaceFor($this->user('Ben', 'ben@example.test'), 'Ben Shop');
        $this->assertSame([0, 0], [$this->limits()->limit($other->id, 'inventory.marketplaces'), $this->limits()->used($other->id, 'inventory.marketplaces')]);
    }

    public function test_orders_above_the_limit_still_count_and_only_stop_another_marketplace(): void
    {
        $this->plan(['inventory.marketplaces' => 5, 'inventory.orders' => 2]);
        $channel = $this->channel('meesho');
        $mug = $this->item('MUG', 10);
        $this->listing($channel, 'MUG', $mug, 10);
        $orders = app(\App\Services\Inventory\OrderBook::class);
        foreach (['A', 'B'] as $id) {
            $orders->record($channel, $this->order($id, [['sku' => 'MUG', 'quantity' => 1]]));
        }
        $this->assertSame([2, null], [$this->limits()->used($this->workspace->id, 'inventory.orders'), $this->limits()->refusal($this->workspace->id, 'inventory.marketplaces')]);

        $orders->record($channel, $this->order('C', [['sku' => 'MUG', 'quantity' => 1]]));
        $this->assertSame(7, $mug->refresh()->on_hand);
        $this->assertStringContainsString('2 marketplace orders a month, and you have 3', (string) $this->limits()->refusal($this->workspace->id, 'inventory.marketplaces'));
        $told = collect(app(Attention::class)->for($this->owner, collect(), true)['items'])->firstWhere('screen', 'billing');
        $this->assertSame('More marketplace orders this month than your plan has', $told['text']);

        $this->travelTo('2027-02-02 06:00:00');
        $this->assertSame(0, $this->limits()->used($this->workspace->id, 'inventory.orders'), 'a new month');
    }

    public function test_one_place_is_free_and_more_need_a_plan(): void
    {
        $add = fn (string $name) => app(Places::class)->add($this->workspace->id, $name, null, 'Shop');
        $page = route('inventory.places.index', ['workspace' => $this->workspace->id]);
        $this->get($page)->assertOk()->assertSee('Without a plan you can have 1 place to keep stock, and you have 1. Choose a plan.');
        $this->refused(fn () => $add('Warehouse'), 'name', 'Choose a plan.');
        $this->assertSame(0, DB::table('inv_places')->count());

        $this->plan(['inventory.places' => 2]);
        $this->get($page)->assertOk()->assertDontSee('First fix');
        $add('Warehouse');
        $this->refused(fn () => $add('Attic'), 'name', 'The plan includes 2 places to keep stock, and you have 2. Remove one, or change the plan.');
    }

    public function test_purchase_orders_need_a_plan_but_open_ones_can_be_finished_without(): void
    {
        $mug = $this->item('MUG', 1);
        $supplier = DB::table('inv_suppliers')->insertGetId(['workspace_id' => $this->workspace->id, 'name' => 'Clay Co', 'created_at' => now(), 'updated_at' => now()]);
        $data = ['supplier_id' => $supplier, 'place_id' => null, 'expected_on' => '2027-01-20', 'note' => null];
        $save = fn ($purchase = null, int $pieces = 5) => app(Purchases::class)->save($this->workspace->id, $purchase, $data, [$mug->id => ['pieces' => $pieces, 'unit_cost_minor' => null]]);
        $new = route('inventory.purchases.create', ['workspace' => $this->workspace->id]);

        $this->refused($save, 'lines', 'Purchase orders need a plan.');
        $this->get($new)->assertOk()->assertSee('Purchase orders need a plan. Choose one to use this.');
        $this->plan(['inventory.purchases' => null]);
        $this->get($new)->assertOk()->assertDontSee('First fix');
        $purchase = $save();

        $this->plan(['inventory.purchases' => false]);
        $this->refused($save, 'lines', 'The plan does not include purchase orders.');
        $this->assertSame(6, (int) $save($purchase, 6)->lines()->sum('pieces'));
    }

    public function test_connect_ai_follows_the_plan_at_every_use(): void
    {
        $this->site($this->owner, 'Asha Studio');
        $key = $this->key($this->owner);
        $this->rpc($key, 'tools/list')->assertOk();

        config(['platform_billing.free' => ['mcp.connect' => 0] + $this->freeAllowance()]);
        $this->rpc($key, 'tools/list')->assertForbidden()->assertSee('Connect AI needs a plan.');
        $this->actingAs($this->owner)->get(route('mcp.index'))->assertOk()->assertSee('Connect AI needs a plan. Choose one to use this.')->assertDontSee('Create key');
        $this->refused(fn () => $this->key($this->owner), 'plan', 'Connect AI needs a plan.');

        $this->plan(['mcp.connect' => false]);
        $this->rpc($key, 'tools/list')->assertForbidden()->assertSee('The plan does not include Connect AI.');
        $this->plan(['mcp.connect' => null]);
        $this->rpc($key, 'tools/list')->assertOk();
    }

    public function test_a_second_site_needs_a_plan(): void
    {
        $this->assertNull($this->limits()->siteRefusal($this->owner));
        $this->site($this->owner, 'Broken', ['status' => 'provisioning_failed']);
        $this->assertNull($this->limits()->siteRefusal($this->owner), 'one that could not be set up does not count');
        $first = $this->site($this->owner, 'Asha Studio');
        $this->assertSame('You can have 1 site without a plan. Choose a plan, then you can start another one.', $this->limits()->siteRefusal($this->owner));
        $this->assertSame(route('billing.checkout', ['workspace' => app(\App\Services\Accounts::class)->of($this->owner)->id]), $this->limits()->missingForSite($this->owner)[0]['fix'][1]);

        $this->plan(['products.count' => 250], $first->workspace_id);
        $this->assertNull($this->limits()->siteRefusal($this->owner));
        $this->site($this->owner, 'Asha Two');
        $this->assertSame('Your plan includes 2 sites, and you have 2. Change the plan, then you can start another one.', $this->limits()->siteRefusal($this->owner));
        // A plan that says how many counts as it is written; a second plan of the same person adds to it.
        $this->plan(['sites.count' => 3, 'products.count' => 100], $first->workspace_id);
        $this->assertSame(3, $this->limits()->limit($first->workspace_id, 'sites.count'));
        $this->assertNull($this->limits()->siteRefusal($this->owner));
        $other = (string) DB::table('tenants')->where('store_name', 'Asha Two')->value('workspace_id');
        $this->plan(['sites.count' => 1, 'products.count' => 50], $other);
        $this->assertSame([4, 150], [$this->limits()->limit($other, 'sites.count'), $this->limits()->limit($first->workspace_id, 'products.count')]);
        $this->owner->forceFill(['role' => 'super_admin'])->save();
        $this->assertNull($this->limits()->siteRefusal($this->owner));
    }

    public function test_the_team_has_room_for_as_many_as_the_plan_says_invitations_included(): void
    {
        Notification::fake();
        $site = $this->site($this->owner, 'Asha Studio');
        $invite = fn (string $email) => app(WorkspaceInvitationService::class)->invite($site, $this->owner, $email, 'staff');
        $team = route('sites.team', $site->id);

        $this->get($team)->assertOk()->assertSee('Without a plan you can have 1 person on the team, and you have 1. Choose a plan.');
        $this->refused(fn () => $invite('mira@example.test'), 'email', 'Choose a plan.');

        $this->plan(['staff.seats' => 2], $site->workspace_id);
        $invite('mira@example.test');
        $invite('Mira@example.test');
        $this->refused(fn () => $invite('noor@example.test'), 'email', 'The plan includes 2 people on the team, and you have 2. Remove someone or withdraw an invitation, or change the plan.');
        $token = Notification::sent(new \Illuminate\Notifications\AnonymousNotifiable, WorkspaceInvitationNotification::class)->last()?->token;
        $this->assertNotNull($token);

        // The plan became smaller while the invitation was on its way.
        $mira = $this->user('Mira', 'mira@example.test');
        $this->plan(['staff.seats' => 1], $site->workspace_id);
        $open = route('invitations.show', ['token' => $token]);
        $this->actingAs($mira)->from($open)->post(route('invitations.accept', ['token' => $token]))->assertRedirect($open)->assertSessionHasErrors('invitation');
        $this->get($open)->assertOk()->assertSee('The team of Asha Studio has no room for another person.');
        $this->assertSame(1, DB::table('site_members')->where('tenant_id', $site->id)->count());

        $this->plan(['staff.seats' => 2], $site->workspace_id);
        $this->post(route('invitations.accept', ['token' => $token]))->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('site_members')->where('tenant_id', $site->id)->count());
        // Somebody on two sites of one account takes one place.
        $two = $this->site($this->owner, 'Asha Two', ['workspace_id' => $site->workspace_id]);
        app(WorkspaceInvitationService::class)->invite($two, $this->owner, 'mira@example.test', 'staff');
        $this->assertSame(2, $this->limits()->used($site->workspace_id, 'staff.seats'));
    }
}
