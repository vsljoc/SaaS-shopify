<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Site admin behaviour added with the admin pages: create pages, typed prices, pending
 * invitations, the owner-only team page and account settings messages (draft and publish state
 * of the site's pages is covered by PageBuilderTest). Same disposable PostgreSQL setup as
 * TenantProvisioningTest.
 */
class SiteAdminTest extends TestCase
{
    private array $schemas = [];
    private User $owner;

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
        } finally {
            parent::tearDown();
        }
    }

    public function test_create_pages_and_prices_typed_with_thousands_commas(): void
    {
        $store = $this->provisioned('price-store');
        $studio = $this->provisioned('price-studio', 'dynamic_website');
        $this->actingAs($this->owner);
        $products = 'http://127.0.0.1/sites/'.$store->id.'/products';

        $this->get($products.'/create')->assertOk()->assertSee('Add product');
        $this->get('http://127.0.0.1/sites/'.$studio->id.'/products/create')->assertNotFound();
        $this->get('http://127.0.0.1/sites/'.$studio->id.'/projects/create')->assertOk()->assertSee('Add project');
        $this->get('http://127.0.0.1/sites/'.$store->id.'/projects/create')->assertNotFound();

        $projects = 'http://127.0.0.1/sites/'.$studio->id.'/projects';
        $this->post($projects, ['title' => 'Old shop', 'summary' => 'A shop.', 'body' => 'We drew it.', 'status' => 'published'])->assertSessionHasNoErrors();
        $project = app(\App\Repositories\SiteProjectRepository::class)->all($studio)->sole();
        $this->get($projects.'/'.$project->id.'/edit')->assertOk()->assertSee('Delete this project');
        $this->delete($projects.'/'.$project->id)->assertRedirect($projects)->assertSessionHas('status', 'Old shop deleted.');
        $this->assertCount(0, app(\App\Repositories\SiteProjectRepository::class)->all($studio));

        $base = ['description' => 'Stoneware.', 'stock_quantity' => 3, 'status' => 'draft'];
        foreach ([['Sand bud vase', '1,450.50', 145050], ['Moon vase', '₹2,400', 240000], ['Long table', '1,00,000', 10000000], ['Shelf', '12,500', 1250000]] as [$name, $typed, $paise]) {
            $this->post($products, ['name' => $name, 'price' => $typed] + $base)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($paise, app(\App\Repositories\SiteProductRepository::class)->all($store)->firstWhere('name', $name)->price_minor);
        }
        foreach (['1,45', '4.999', '1,450.505', '12.5.0'] as $typed) {
            $this->post($products, ['name' => 'Bad '.$typed, 'price' => $typed] + $base)
                ->assertSessionHasErrors(['price' => 'Enter the price in rupees, like 1450 or 1,450.50, with at most 2 decimal places.']);
        }
        $this->post($products, ['name' => 'Sand bud vase', 'price' => '10'] + $base)->assertSessionHasErrors('name');

        $outsider = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($outsider)->get($products.'/create')->assertNotFound();
        $this->get('http://127.0.0.1/sites/'.$studio->id.'/projects/create')->assertNotFound();
    }

    public function test_owner_sees_and_withdraws_pending_invitations_and_other_members_get_the_owner_only_page(): void
    {
        Notification::fake();
        $tenant = $this->reserve('pending-site');
        $tenant->update(['status' => 'active']);
        $admin = User::factory()->create(['role' => 'customer_admin']);
        $staff = User::factory()->create(['role' => 'customer_staff']);
        $outsider = User::factory()->create(['role' => 'customer_owner']);
        foreach ([[$admin, 'admin'], [$staff, 'staff']] as [$user, $role]) {
            DB::table('workspace_memberships')->insert([
                'workspace_id' => $tenant->workspace_id, 'user_id' => $user->id, 'role' => $role,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $team = route('sites.team', ['tenantId' => $tenant->id]);

        $this->actingAs($this->owner)->post(route('sites.invitations.store', ['tenantId' => $tenant->id]), [
            'email' => 'New.Person@Example.test', 'role' => 'staff',
        ])->assertRedirect()->assertSessionHas('status', 'Invitation sent to new.person@example.test. The link works for 7 days.');
        $token = null;
        Notification::assertSentOnDemand(WorkspaceInvitationNotification::class, function ($notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $invitationId = (int) DB::table('workspace_invitations')->value('id');
        $this->get($team)->assertOk()->assertSee('Invitations waiting')->assertSee('new.person@example.test');
        $revoke = route('sites.invitations.revoke', ['tenantId' => $tenant->id, 'invitationId' => $invitationId]);

        // Members who are not the owner see why, and cannot withdraw; outsiders learn nothing.
        $this->actingAs($admin)->get($team)->assertForbidden()
            ->assertSee('Only the owner can manage the team')->assertDontSee('new.person@example.test');
        $this->post($revoke)->assertForbidden();
        $this->actingAs($staff)->get($team)->assertForbidden()->assertSee('Staff accounts can see this site');
        $this->actingAs($outsider)->get($team)->assertNotFound();
        $this->post($revoke)->assertForbidden();
        $this->assertSame(1, DB::table('workspace_invitations')->count());

        $this->actingAs($this->owner)->post($revoke)->assertRedirect()
            ->assertSessionHas('status', 'Invitation withdrawn. Its link no longer works.');
        $this->assertSame(0, DB::table('workspace_invitations')->count());
        $this->post($revoke)->assertNotFound();
        $this->get($team)->assertOk()->assertSee('No open invitations');

        // A withdrawn link no longer joins the workspace.
        $recipient = User::factory()->create(['email' => 'new.person@example.test', 'role' => 'customer_owner']);
        $this->actingAs($recipient)->post(route('invitations.accept', ['token' => $token]))->assertNotFound();
        $this->assertSame(0, DB::table('workspace_memberships')->where('user_id', $recipient->id)->count());
    }

    public function test_account_settings_show_plain_messages_and_keep_password_errors_apart(): void
    {
        $user = User::factory()->create(['role' => 'customer_owner']);
        $this->actingAs($user)->get('/settings')->assertOk()->assertSee('Account settings')->assertSee($user->email);

        $this->from('/settings')->put('/settings/profile', ['name' => ''])
            ->assertRedirect('/settings')->assertSessionHasErrors(['name' => 'Enter your name.']);
        $this->from('/settings')->put('/settings/password', [
            'current_password' => 'not-the-password', 'password' => 'lowercaseonly1', 'password_confirmation' => 'lowercaseonly1',
        ])->assertRedirect('/settings')
            ->assertSessionHasErrorsIn('password', ['current_password' => 'That is not your current password.'])
            ->assertSessionHasErrorsIn('password', ['password']);
        $errors = session('errors')->getBag('password');
        $this->assertContains('Use both upper and lower case letters.', $errors->get('password'));
        $this->assertContains('Add at least one symbol, such as ! or #.', $errors->get('password'));
        $this->assertFalse(session('errors')->getBag('default')->has('current_password'));

        $this->from('/settings')->put('/settings/password', [
            'current_password' => 'password', 'password' => 'Kiln-Fired-2026', 'password_confirmation' => 'Kiln-Fired-2026',
        ])->assertRedirect('/settings')->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Kiln-Fired-2026', $user->fresh()->password));
    }

    private function provisioned(string $slug, string $type = 'ecommerce'): Tenant
    {
        $tenant = $this->reserve($slug, $type);
        (new ProvisionTenant($tenant->id))->handle();

        return $tenant->refresh();
    }

    private function reserve(string $slug, string $type = 'ecommerce'): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Same display name', 'domain' => $slug, 'schema_name' => 'public', 'owner_id' => 0,
        ], $type);
        $this->schemas[] = $tenant->schema_name;

        return $tenant;
    }
}
