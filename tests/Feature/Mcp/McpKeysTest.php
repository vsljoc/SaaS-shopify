<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Mcp\SiteBuilderServer;
use App\Mcp\Tools\Records;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Mcp\McpKeys;
use App\Services\Mcp\PictureDownload;
use App\Services\Mcp\ToolProblem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;
use Tests\Concerns\CallsMcp;
use Tests\Feature\Inventory\InventoryTestCase;

/** The AI connector's lock: keys, rights, and that one person never reaches another's things. No site is built here. */
class McpKeysTest extends InventoryTestCase
{
    use CallsMcp;

    private User $other;

    private Tenant $mine;

    private Tenant $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mcpTables();
        $this->other = $this->user('Ben', 'ben@example.test');
        $this->mine = $this->site($this->owner, 'Asha Studio');
        $this->theirs = $this->site($this->other, 'Ben Studio');
    }

    public function test_only_a_working_key_opens_the_connector(): void
    {
        $key = $this->key($this->owner);
        $this->rpc($key, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'x', 'version' => '1']])
            ->assertOk()->assertJsonPath('result.serverInfo.name', 'Site builder');
        $this->assertStringNotContainsString($key, json_encode(DB::table('mcp_keys')->get()), 'only its hash is stored');

        foreach ([null, 'nonsense', substr($key, 0, -1).(str_ends_with($key, 'A') ? 'B' : 'A'), 'mcp_'.str_repeat('a', 10).'_'.str_repeat('a', 43)] as $wrong) {
            $this->rpc($wrong, 'tools/list')->assertUnauthorized()->assertHeader('WWW-Authenticate');
        }
        // A signed-in browser is not a key, and the key is not accepted in the address.
        $this->actingAs($this->owner)->postJson('http://127.0.0.1/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
        $this->postJson('http://127.0.0.1/mcp?key='.$key.'&access_token='.$key, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
        // Not on a customer's own domain, and not for a web page somewhere else.
        $this->postJson('http://asha-studio.localhost/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => 'Bearer '.$key])->assertNotFound();
        $this->rpc($key, 'tools/list', [], ['Origin' => 'https://evil.example'])->assertForbidden();
    }

    public function test_a_key_ends_when_removed_over_or_the_password_changes(): void
    {
        $keys = app(McpKeys::class);
        $removed = $this->key($this->owner);
        $id = (int) DB::table('mcp_keys')->value('id');
        $this->assertFalse($keys->revoke($this->other, $id), 'nobody removes another person\'s key');
        $this->rpc($removed, 'tools/list')->assertOk();
        $this->assertTrue($keys->revoke($this->owner, $id));
        $this->rpc($removed, 'tools/list')->assertUnauthorized();

        $short = $this->key($this->owner, days: 7);
        $this->travel(6)->days();
        $this->rpc($short, 'tools/list')->assertOk();
        $this->travel(2)->days();
        $this->rpc($short, 'tools/list')->assertUnauthorized();

        $key = $this->key($this->owner);
        $this->owner->forceFill(['password' => Hash::make('another one')])->save();
        $this->rpc($key, 'tools/list')->assertUnauthorized();
        $this->assertSame('Stopped: password changed', $keys->list($this->owner)->first()->stopped);

        $unverified = $this->key($this->other);
        $this->other->forceFill(['email_verified_at' => null])->save();
        $this->rpc($unverified, 'tools/list')->assertUnauthorized();
    }

    public function test_guessing_is_slowed_down(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->rpc('mcp_guess', 'tools/list')->assertUnauthorized();
        }
        $this->rpc('mcp_guess', 'tools/list')->assertStatus(429)->assertHeader('Retry-After');
        // Hosted AI apps share their addresses, so one person's wrong key must not stop anybody else.
        $this->rpc($this->key($this->owner), 'tools/list')->assertOk();
        $this->rpc(null, 'tools/list')->assertUnauthorized();
        $this->rpc('mca_'.str_repeat('a', 43), 'tools/list')->assertUnauthorized();
    }

    public function test_a_key_is_shown_only_the_tools_of_its_rights(): void
    {
        $all = $this->tools($this->key($this->owner));
        $this->assertCount(32, $all);
        $this->assertSame(['list_sites', 'list_orders', 'get_order'], $this->tools($this->key($this->owner, ['orders:read'])));
        $this->assertSame(['get_wallet'], $this->tools($wallet = $this->key($this->owner, ['wallet:read'])));
        $this->assertNotContains('publish_site', $this->tools($this->key($this->owner, McpKeys::SUGGESTED)));
        // Not shown is also not callable.
        $this->refused($wallet, 'list_inventory');
        $this->refused($wallet, 'publish_site', ['site_id' => $this->mine->id]);

        $key = $this->key($this->owner);
        $this->switches(['inventory', 'wallet']);
        $this->assertSame(['list_inventory', 'get_inventory_item', 'get_wallet'], array_values(array_diff($all, $this->tools($key))));
        $this->switches(['mcp']);
        $this->rpc($key, 'tools/list')->assertNotFound();
    }

    /** Orders, inventory, wallet and products: nothing in the list may change them. */
    public function test_records_are_read_only(): void
    {
        $tools = (new ReflectionClass(SiteBuilderServer::class))->getDefaultProperties()['tools'];
        $scopes = static fn (string $class): array => (new ReflectionClass($class))->getConstant('SCOPES');
        foreach ($tools as $class) {
            $readOnly = (new ReflectionClass($class))->getAttributes(IsReadOnly::class) !== [];
            $record = array_filter($scopes($class), static fn (string $s): bool => preg_match('/^(orders|inventory|wallet):/', $s) === 1) !== [];
            $this->assertTrue($readOnly || ! $record, $class.' must be read only');
            $this->assertNotSame([], $scopes($class), $class.' needs a right');
            $this->assertSame($readOnly, array_filter($scopes($class), static fn (string $s): bool => ! str_ends_with($s, ':read')) === [] || $class === \App\Mcp\Tools\Templates\ListGalleryTemplates::class, $class.' has the right of its kind');
        }
        // The last one is for super admins and saves drafts only (McpPlatformDesignTest).
        $this->assertSame(['orders:read', 'orders:customers', 'inventory:read', 'wallet:read', McpKeys::PLATFORM], array_values(array_filter(array_keys(McpKeys::SCOPES), static fn (string $s): bool => ! preg_match('/^(sites|templates):/', $s))));

        // What the record tools ask of the database, whatever they are sent: reads.
        $item = $this->item('MUG', 5);
        $key = $this->key($this->owner);
        $writes = [];
        DB::listen(static function ($query) use (&$writes): void {
            if (! preg_match('/^\s*(select|insert into "mcp_activity"|update "mcp_keys" set "last_used_at")/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $this->tool($key, 'list_inventory');
        $this->tool($key, 'get_inventory_item', ['item_id' => $item->id]);
        $this->tool($key, 'get_wallet');
        $this->assertSame([], $writes);
        $this->assertCount(6, glob(app_path('Mcp/Tools/Records/*.php')) ? array_filter($tools, static fn (string $c): bool => str_starts_with($c, (new ReflectionClass(Records\GetWallet::class))->getNamespaceName())) : []);
    }

    public function test_nobody_reaches_another_persons_sites(): void
    {
        $key = $this->key($this->owner);
        $this->assertSame([$this->mine->id], array_column($this->tool($key, 'list_sites')['sites'], 'id'));
        $gone = $this->refused($key, 'get_site', ['site_id' => (string) Str::uuid()]);
        $calls = [
            ['get_site', []], ['get_page', ['page_id' => 1]], ['create_page', ['title' => 'x']], ['update_page', ['page_id' => 1, 'title' => 'x']], ['delete_page', ['page_id' => 1]],
            ['update_design', ['accent' => 'template']], ['apply_template', ['template' => 'noir', 'mode' => 'replace']], ['undo_template', []], ['list_pictures', []],
            ['add_picture', ['url' => 'https://example.com/a.png', 'alt' => 'x']], ['list_versions', []], ['restore_version', ['version_id' => 1]], ['publish_site', []],
            ['list_products', []], ['list_orders', []], ['get_order', ['order_id' => 1]],
        ];
        foreach ($calls as [$name, $arguments]) {
            $this->assertSame($gone, $this->refused($key, $name, ['site_id' => $this->theirs->id] + $arguments), $name.' must not tell that the site exists');
        }
        $this->assertStringNotContainsString($this->theirs->id, json_encode(DB::table('mcp_activity')->get()));
        $this->refused($key, 'create_my_template', ['name' => 'x', 'from' => 'site', 'source' => $this->theirs->id]);

        // A colleague who may only look at a workspace gets nothing through a key; an admin of it does.
        $this->member($this->owner, $this->theirs->workspace_id, 'staff');
        $this->assertSame($gone, $this->refused($key, 'publish_site', ['site_id' => $this->theirs->id]));
        DB::table('workspace_memberships')->where(['workspace_id' => $this->theirs->workspace_id, 'user_id' => $this->owner->id])->update(['role' => 'admin']);
        $this->assertCount(2, $this->tool($key, 'list_sites')['sites']);
    }

    public function test_a_super_admin_gets_only_their_own_and_never_a_template_workspace(): void
    {
        $boss = $this->user('Root', 'root@example.test', 'super_admin');
        $workspace = $this->site($boss, 'Gallery workspace');
        // Without the right to design the platform's own pages, which opens template workspaces for drafts (McpPlatformDesignTest).
        $key = $this->key($boss, array_values(array_diff(array_keys(McpKeys::SCOPES), [McpKeys::PLATFORM])));
        $this->assertCount(1, $this->tool($key, 'list_sites')['sites']);
        $this->refused($key, 'publish_site', ['site_id' => $this->mine->id]);
        DB::table('site_templates')->insert(['key' => 'noir', 'workspace_tenant_id' => $workspace->id]);
        $this->assertSame([], $this->tool($key, 'list_sites')['sites']);
        $this->assertStringContainsString('no site with this id', $this->refused($key, 'publish_site', ['site_id' => $workspace->id]));
    }

    public function test_a_key_for_chosen_sites_stays_there(): void
    {
        $second = $this->site($this->owner, 'Asha Second');
        $key = $this->key($this->owner, null, [$second->id]);
        $this->assertSame([$second->id], array_column($this->tool($key, 'list_sites')['sites'], 'id'));
        $this->assertStringContainsString('no site with this id', $this->refused($key, 'publish_site', ['site_id' => $this->mine->id]));
        $this->assertStringContainsString('chosen sites only', $this->refused($key, 'create_site', ['name' => 'New one', 'address' => 'new-one', 'kind' => 'ecommerce', 'template' => 'noir']));
        // The stock of the workspace the key was not given.
        $this->item('MUG', 5);
        $this->assertSame(0, $this->tool($key, 'list_inventory')['total']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->key($this->owner, null, [$this->theirs->id]);
    }

    public function test_inventory_is_read_only_and_ones_own(): void
    {
        $item = $this->item('MUG', 5, ['low_at' => 8, 'cost_minor' => 12000]);
        $this->item('CUP', 0);
        $key = $this->key($this->owner, ['inventory:read']);
        $this->assertSame(['CUP', 'MUG'], array_column($this->tool($key, 'list_inventory')['items'], 'sku'));
        $this->assertSame(['MUG'], array_column($this->tool($key, 'list_inventory', ['show' => 'low'])['items'], 'sku'));
        $this->assertSame(['CUP'], array_column($this->tool($key, 'list_inventory', ['show' => 'out'])['items'], 'sku'));
        $this->assertSame(['CUP'], array_column($this->tool($key, 'list_inventory', ['search' => 'cup'])['items'], 'sku'));
        $one = $this->tool($key, 'get_inventory_item', ['item_id' => $item->id]);
        $this->assertSame(5, $one['item']['in_stock']);
        $this->assertSame(5, $one['changes'][0]['left']);

        $their = $this->key($this->other, ['inventory:read']);
        $this->assertSame(0, $this->tool($their, 'list_inventory')['total']);
        $this->assertStringContainsString('nothing with this id', $this->refused($their, 'get_inventory_item', ['item_id' => $item->id]));
        $this->assertStringContainsString('no argument "workspace_id"', $this->refused($their, 'list_inventory', ['workspace_id' => $this->workspace->id]));
    }

    public function test_the_wallet_is_ones_own_and_never_shows_where_money_goes(): void
    {
        foreach ([[$this->owner, 500000, 'secret iban 1'], [$this->other, 90000, 'secret iban 2']] as [$user, $balance, $payout]) {
            DB::table('wallet_accounts')->insert(['user_id' => $user->id, 'currency' => 'INR', 'balance_minor' => $balance, 'security_fee_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('wallet_ledger')->insert(['user_id' => $user->id, 'delta_minor' => $balance, 'balance_after_minor' => $balance, 'source_type' => 'deposit', 'source_id' => (string) Str::uuid(), 'created_at' => now()]);
            DB::table('wallet_withdrawals')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'amount_minor' => 1000, 'payout_details_encrypted' => Crypt::encryptString($payout), 'created_at' => now(), 'updated_at' => now()]);
        }
        $answer = $this->tool($this->key($this->owner, ['wallet:read']), 'get_wallet');
        $this->assertStringContainsString('5,000', $answer['balance']);
        $this->assertCount(1, $answer['history']);
        $this->assertCount(1, $answer['open_withdrawals']);
        $this->assertStringNotContainsString('payout', json_encode($answer));
        $this->assertStringNotContainsString('900', json_encode($answer));

        $new = $this->user('Cara', 'cara@example.test');
        $this->tool($this->key($new, ['wallet:read']), 'get_wallet');
        $this->assertSame(0, DB::table('wallet_accounts')->where('user_id', $new->id)->count(), 'looking does not make a wallet');
    }

    public function test_pictures_come_only_from_public_https_addresses(): void
    {
        Http::fake(['https://pics.example.com/move' => Http::response('', 302, ['Location' => 'https://inside.example.com/x.png'])]);
        foreach (['http://pics.example.com/a.png', 'https://inside.example.com/a.png', 'https://pics.example.com:8443/a.png', 'https://user:pw@pics.example.com/a.png',
            'file:///etc/passwd', 'https://127.0.0.1/a.png', 'https://169.254.169.254/latest/meta-data', 'https://[::1]/a.png', 'https://pics.example.com/move'] as $url) {
            try {
                app(PictureDownload::class)->get($this->owner, $url);
                $this->fail($url.' was fetched');
            } catch (ToolProblem) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNotSent(static fn ($request): bool => ! str_contains($request->url(), 'pics.example.com') && ! str_contains($request->url(), '93.184.216.34'));
    }

    public function test_errors_do_not_leak_and_use_is_written_down_without_content(): void
    {
        $key = $this->key($this->owner);
        // This site has no database of its own here, so opening it breaks inside.
        $text = $this->refused($key, 'get_page', ['site_id' => $this->mine->id, 'page_id' => 1]);
        $this->assertSame('Something went wrong on our side. Try again in a moment.', $text);
        $this->tool($key, 'list_sites');
        $log = app(McpKeys::class)->activity($this->owner);
        $this->assertSame([['list_sites', true, null], ['get_page', false, $this->mine->id]], $log->map(fn ($a): array => [$a->tool, (bool) $a->ok, $a->site_id])->all());
        $this->assertCount(0, app(McpKeys::class)->activity($this->other));

        $this->travel(McpKeys::ACTIVITY_DAYS + 1)->days();
        $this->artisan('mcp:prune')->assertSuccessful();
        $this->assertSame(0, DB::table('mcp_activity')->count());
    }

    public function test_the_page_makes_shows_once_and_removes_keys(): void
    {
        $form = ['name' => 'My laptop', 'scopes' => ['sites:read', 'sites:write'], 'reach' => 'some', 'sites' => [$this->mine->id], 'days' => 30, 'current_password' => 'password'];
        $this->post('http://127.0.0.1/connect-ai/keys', $form)->assertRedirect();
        $this->assertSame(0, DB::table('mcp_keys')->count(), 'signed out');

        $this->actingAs($this->owner);
        $this->get('http://127.0.0.1/connect-ai')->assertOk()->assertSee('Asha Studio')->assertDontSee('Ben Studio')->assertSee('http://127.0.0.1/mcp', false);
        foreach ([['current_password' => 'wrong'], ['scopes' => []], ['scopes' => ['everything']], ['sites' => [$this->theirs->id]], ['sites' => []], ['days' => 9999]] as $wrong) {
            $this->post('http://127.0.0.1/connect-ai/keys', array_replace($form, $wrong))->assertSessionHasErrors();
        }
        $this->assertSame(0, DB::table('mcp_keys')->count());

        $address = $this->post('http://127.0.0.1/connect-ai/keys', $form)->assertSessionHasNoErrors()->headers->get('Location');
        $this->actingAs($this->other)->get($address)->assertOk()->assertDontSee('Your new key');
        $this->actingAs($this->owner)->get($address)->assertOk()->assertSee('Your new key')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($address)->assertOk()->assertDontSee('Your new key');

        $id = (int) DB::table('mcp_keys')->value('id');
        $this->actingAs($this->other)->delete('http://127.0.0.1/connect-ai/keys/'.$id)->assertNotFound();
        $this->actingAs($this->owner)->delete('http://127.0.0.1/connect-ai/keys/'.$id)->assertRedirect();
        $this->assertNotNull(DB::table('mcp_keys')->value('revoked_at'));
        $this->switches(['mcp']);
        $this->get('http://127.0.0.1/connect-ai')->assertNotFound();
    }
}
