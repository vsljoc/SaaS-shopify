<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Mcp\McpKeys;
use App\Services\Mcp\McpSignIn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CallsMcp;
use Tests\Feature\Inventory\InventoryTestCase;

/** Connecting an AI app by sign-in: the whole way an app takes, and the ways it must not work. */
class McpSignInTest extends InventoryTestCase
{
    use CallsMcp;

    private const HOST = 'http://127.0.0.1';

    /** An app that publishes its details on its own website, as Claude does. */
    private const APP = 'https://app.example.com/oauth/client.json';

    private const BACK = 'https://app.example.com/callback';

    private const VERIFIER = 'a-verifier-that-only-the-app-knows-0123456789-abc';

    private User $other;

    private Tenant $mine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mcpTables();
        $this->other = $this->user('Ben', 'ben@example.test');
        $this->mine = $this->site($this->owner, 'Asha Studio');
        Http::fake([self::APP => Http::response(['client_id' => self::APP, 'client_name' => 'Example App', 'redirect_uris' => [self::BACK, 'http://localhost/callback'], 'token_endpoint_auth_method' => 'none'])]);
    }

    public function test_an_app_finds_the_way_and_gets_in(): void
    {
        // Told by the first refusal where to look.
        $header = $this->rpc(null, 'initialize')->assertUnauthorized()->headers->get('WWW-Authenticate');
        $this->assertSame(1, preg_match('/resource_metadata="([^"]+)"/', $header, $m));
        $this->assertStringNotContainsString('error=', $header);
        $resource = $this->get($m[1])->assertOk()->json();
        $this->assertSame(self::HOST.'/mcp', $resource['resource']);
        $this->assertSame($resource, $this->get(self::HOST.'/.well-known/oauth-protected-resource')->json());
        $server = $this->get($resource['authorization_servers'][0].'/.well-known/oauth-authorization-server')->assertOk()->json();
        $this->assertSame($resource['authorization_servers'][0], $server['issuer']);
        $this->assertSame([['S256'], ['none'], true, true], [$server['code_challenge_methods_supported'], $server['token_endpoint_auth_methods_supported'], $server['client_id_metadata_document_supported'], $server['authorization_response_iss_parameter_supported']]);

        // The person signs in first and then comes back to the same page.
        $url = $this->ask([], $server['authorization_endpoint']);
        $this->get($url)->assertRedirect()->assertSessionHas('url.intended', fn (string $to): bool => str_contains($to, '/oauth/authorize?') && str_contains($to, 'state=abc'));
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Connect Example App?')->assertSee('Published by app.example.com')->assertSee('asha@example.test')->assertSee('Asha Studio')
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")->assertHeader('Referrer-Policy', 'no-referrer');

        $answer = $this->approve();
        $this->assertSame(['code', 'state', 'iss'], array_keys($answer));
        $this->assertSame(['abc', $server['issuer']], [$answer['state'], $answer['iss']]);
        $tokens = $this->trade($answer['code'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertSame(['Bearer', 3600, 'sites:read templates:read'], [$tokens['token_type'], $tokens['expires_in'], $tokens['scope']]);

        $this->assertSame([$this->mine->id], array_column($this->tool($tokens['access_token'], 'list_sites')['sites'], 'id'));
        $this->refused($tokens['access_token'], 'publish_site', ['site_id' => $this->mine->id]);
        $this->refused($tokens['access_token'], 'get_wallet');
        // A refresh token opens nothing itself, and nothing usable is stored.
        $this->rpc($tokens['refresh_token'], 'tools/list')->assertUnauthorized();
        $stored = json_encode([DB::table('mcp_tokens')->get(), DB::table('mcp_codes')->get(), DB::table('mcp_keys')->get()]);
        foreach ([$answer['code'], $tokens['access_token'], $tokens['refresh_token'], self::VERIFIER] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }

    public function test_an_app_can_register_itself_and_use_any_port_of_this_computer(): void
    {
        $app = $this->postJson(self::HOST.'/oauth/register', ['client_name' => "Desk\u{202E}top\nApp <b>", 'redirect_uris' => ['http://127.0.0.1:1234/callback'], 'scope' => 'x'])->assertCreated()
            ->assertJsonPath('client_name', 'Desk top App <b>')->assertJsonPath('token_endpoint_auth_method', 'none')->assertJsonMissing(['client_secret'])->json();
        $request = ['client_id' => $app['client_id'], 'redirect_uri' => 'http://127.0.0.1:50321/callback'];
        $this->actingAs($this->owner)->get($this->ask($request))->assertOk()->assertSee('an app on this computer')->assertSee('Nobody checked it')->assertSee('App &lt;b&gt;', false)->assertDontSee('App <b>', false);
        $answer = $this->approve($request);
        $tokens = $this->trade($answer['code'], $request)->assertOk()->json();
        $this->rpc($tokens['access_token'], 'tools/list')->assertOk();

        foreach (['http://localhost:50321/callback', 'http://127.0.0.1:50321/other', 'http://127.0.0.1.evil.example/callback', 'http://127.0.0.1:1@evil.example/callback'] as $wrong) {
            $this->actingAs($this->owner)->get($this->ask(['redirect_uri' => $wrong] + $request))->assertStatus(400)->assertDontSee('evil.example');
        }
        foreach ([[], ['http://evil.example/cb'], ['javascript:alert(1)'], ['https://ok.example/cb', 'file:///x'], ['https://ok.example/#x'], ['https://a:b@ok.example/'], 'https://ok.example/cb', array_fill(0, 11, 'https://ok.example/cb')] as $wrong) {
            $this->postJson(self::HOST.'/oauth/register', ['redirect_uris' => $wrong])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        }
        $this->assertSame(1, DB::table('mcp_clients')->count());
    }

    public function test_a_wrong_request_shows_a_page_and_sends_nobody_anywhere(): void
    {
        $this->actingAs($this->owner);
        // Not the app's own address: that address is not even shown as a link.
        foreach ([['redirect_uri' => 'https://evil.example/cb'], ['redirect_uri' => self::BACK.'/x'], ['redirect_uri' => null], ['client_id' => null], ['client_id' => 'c9b1a7de-3f0c-4a55-9d0a-111111111111']] as $wrong) {
            foreach (['get', 'post'] as $method) {
                $this->{$method}($this->ask($wrong), ['decision' => 'approve'])->assertStatus(400)->assertHeaderMissing('Location')->assertDontSee('evil.example')->assertDontSee('error=');
            }
        }
        $this->travel(2)->minutes(); // The form may be sent ten times a minute.
        // Its own address, but not a safe request: a link tells the app, nothing happens by itself.
        foreach ([['code_challenge' => null], ['code_challenge' => 'short'], ['code_challenge_method' => 'plain'], ['code_challenge_method' => null], ['response_type' => 'token'], ['resource' => 'https://other.example/mcp']] as $wrong) {
            $this->get($this->ask($wrong))->assertStatus(400)->assertHeaderMissing('Location')->assertSee('cannot be connected')->assertSee(self::BACK.'?error=', false);
            $this->post($this->ask($wrong), $this->form())->assertStatus(400)->assertHeaderMissing('Location');
        }
        $this->assertSame(0, DB::table('mcp_codes')->count());
    }

    public function test_chatgpt_connects_although_it_prefers_signed_requests(): void
    {
        // As published on 1 January 2027.
        $app = 'https://chatgpt.com/oauth/client.json';
        $back = 'https://chatgpt.com/connector_platform_oauth_redirect';
        Http::fake([$app => Http::response(['client_id' => $app, 'client_name' => 'ChatGPT', 'redirect_uris' => [$back], 'token_endpoint_auth_method' => 'private_key_jwt',
            'token_endpoint_auth_methods_supported' => ['none', 'private_key_jwt'], 'jwks_uri' => 'https://chatgpt.com/oauth/jwks.json'])]);
        $request = ['client_id' => $app, 'redirect_uri' => $back];
        $this->actingAs($this->owner)->get($this->ask($request))->assertOk()->assertSee('ChatGPT')->assertSee('chatgpt.com');
        $answer = $this->approve($request);
        $this->assertSame('http://127.0.0.1', $answer['iss'] ?? null);
        $tokens = $this->trade($answer['code'], $request)->assertOk()->json();
        $this->assertNotEmpty($tokens['access_token']);
        // Only to the address it published.
        $this->get($this->ask(['client_id' => $app, 'redirect_uri' => 'https://chatgpt.com/other']))->assertStatus(400)->assertHeaderMissing('Location');
    }

    public function test_the_details_of_an_app_are_only_read_from_its_own_public_website(): void
    {
        $good = ['client_name' => 'X', 'redirect_uris' => [self::BACK]];
        Http::fake([
            'https://liar.example.com/*' => Http::response(['client_id' => self::APP] + $good),
            'https://moved.example.com/*' => Http::response('', 302, ['Location' => self::APP]),
            'https://secret.example.com/*' => Http::response(['client_id' => 'https://secret.example.com/a', 'token_endpoint_auth_method' => 'client_secret_basic'] + $good),
            'https://signed.example.com/*' => Http::response(['client_id' => 'https://signed.example.com/a', 'token_endpoint_auth_method' => 'private_key_jwt', 'token_endpoint_auth_methods_supported' => ['private_key_jwt']] + $good),
            'https://empty.example.com/*' => Http::response(['client_id' => 'https://empty.example.com/a', 'client_name' => 'X', 'redirect_uris' => ['http://evil.example/cb']]),
            'https://nameless.example.com/*' => Http::response(['client_id' => 'https://nameless.example.com/a', 'client_name' => "\u{200B} "] + $good),
        ]);
        $this->actingAs($this->owner);
        foreach (['https://liar.example.com/a', 'https://moved.example.com/a', 'https://secret.example.com/a', 'https://signed.example.com/a', 'https://empty.example.com/a', 'https://nameless.example.com/a', 'https://inside.example.com/a', 'https://127.0.0.1/a',
            'http://app.example.com/a', 'https://app.example.com', 'https://app.example.com:8443/a', 'https://app.example.com/a/../b', 'https://x:y@app.example.com/a', 'file:///etc/passwd'] as $id) {
            $this->get($this->ask(['client_id' => $id]))->assertStatus(400)->assertDontSee(self::BACK);
        }
        Http::assertNotSent(static fn ($request): bool => preg_match('~inside|127\.0\.0\.1|8443|x:y@|^http:~', $request->url()) === 1);
        // Signed out, an address in a link makes us fetch nothing.
        $sent = count(Http::recorded());
        app('auth')->forgetGuards();
        $this->flushSession();
        $this->get($this->ask(['client_id' => 'https://liar.example.com/b']))->assertRedirect();
        $this->assertCount($sent, Http::recorded());
    }

    public function test_only_what_the_person_left_ticked_and_never_more_than_was_asked(): void
    {
        $this->actingAs($this->owner)->get($this->ask(['scope' => 'sites:write offline_access nonsense']))->assertOk()->assertSee('value="sites:read"', false)->assertSee('value="sites:write"', false)
            ->assertDontSee('value="sites:publish"', false)->assertDontSee('value="wallet:read"', false);
        // Sent by hand, although the page does not offer them.
        $answer = $this->approve(['scope' => 'sites:write'], ['scopes' => ['sites:read', 'sites:publish', 'wallet:read']]);
        $this->assertSame('sites:read', $this->trade($answer['code'])->json('scope'));

        // Without a wish of the app all are offered, but publishing, customers and money are not ticked.
        $page = $this->actingAs($this->owner)->get($this->ask(['scope' => null]))->assertOk()->getContent();
        preg_match_all('/name="scopes\[\]" value="([^"]+)"([^>]*)>/', $page, $m, PREG_SET_ORDER);
        $this->assertSame(McpKeys::offeredTo($this->owner), array_column($m, 1));
        $this->assertNotContains(McpKeys::PLATFORM, array_column($m, 1));
        $this->assertSame(McpKeys::SUGGESTED, array_values(array_column(array_filter($m, static fn (array $box): bool => str_contains($box[2], 'checked')), 1)));

        $theirs = $this->site($this->other, 'Ben Studio');
        foreach ([['current_password' => 'wrong'], ['current_password' => null], ['scopes' => []], ['scopes' => ['everything']], ['scopes' => ['sites:write']], ['days' => 9999], ['reach' => 'some', 'sites' => [$theirs->id]], ['reach' => 'some']] as $wrong) {
            $this->post($this->ask(), array_replace($this->form(), $wrong))->assertRedirect($this->ask())->assertSessionHasErrors();
        }
        $this->assertSame(1, DB::table('mcp_codes')->count());

        $second = $this->site($this->owner, 'Asha Second');
        $tokens = $this->trade($this->approve([], ['reach' => 'some', 'sites' => [$second->id]])['code'])->json();
        $this->assertSame([$second->id], array_column($this->tool($tokens['access_token'], 'list_sites')['sites'], 'id'));
    }

    public function test_saying_no_connects_nothing(): void
    {
        foreach ([['decision' => 'deny'], []] as $form) {
            $to = $this->actingAs($this->owner)->post($this->ask(), $form)->assertStatus(303)->headers->get('Location');
            $this->assertSame(self::BACK.'?error=access_denied&state=abc&iss='.rawurlencode(self::HOST), $to);
        }
        $this->assertSame([0, 0], [DB::table('mcp_codes')->count(), DB::table('mcp_keys')->count()]);
    }

    public function test_a_code_works_once_and_only_for_the_app_that_asked(): void
    {
        $verifier = str_repeat('x', 43);
        foreach ([['code_verifier' => $verifier], ['code_verifier' => null], ['client_id' => 'https://other.example.com/a'], ['redirect_uri' => self::BACK.'2']] as $wrong) {
            $code = $this->approve()['code'];
            $this->trade($code, $wrong)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
            $this->trade($code)->assertStatus(400);
        }
        $code = $this->approve()['code'];
        $this->trade($code, ['resource' => 'https://other.example/mcp'])->assertStatus(400)->assertJsonPath('error', 'invalid_target');
        $this->travel(McpSignIn::CODE_SECONDS + 1)->seconds();
        $this->trade($code)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $code = $this->approve()['code'];
        $this->owner->forceFill(['password' => Hash::make('password')])->save();
        $this->trade($code)->assertStatus(400);
        $this->assertSame(0, DB::table('mcp_keys')->count());

        // Seen twice, somebody has a copy: what the first use gave ends as well.
        $code = $this->approve()['code'];
        $tokens = $this->trade($code)->assertOk()->json();
        $this->rpc($tokens['access_token'], 'tools/list')->assertOk();
        $this->trade($code)->assertStatus(400);
        $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();
        $this->refresh($tokens['refresh_token'])->assertStatus(400);

        // Codes and tokens in an address end up in logs, so they do not count there.
        $code = $this->approve()['code'];
        $this->post(self::HOST.'/oauth/token?'.http_build_query($this->grant($code)))->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');
        $this->trade($code)->assertOk();
    }

    public function test_tokens_are_renewed_and_a_copied_one_ends_the_connection(): void
    {
        $first = $this->trade($this->approve()['code'])->json();
        $this->travel(61)->minutes();
        $this->assertStringContainsString('error="invalid_token"', $this->rpc($first['access_token'], 'tools/list')->assertUnauthorized()->headers->get('WWW-Authenticate'));
        $this->refresh($first['refresh_token'], ['client_id' => 'https://other.example.com/a'])->assertStatus(400);
        $second = $this->refresh($first['refresh_token'])->assertOk()->json();
        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);
        $this->rpc($second['access_token'], 'tools/list')->assertOk();
        // The answer got lost on the way: asking again at once is fine.
        $this->travel(20)->seconds();
        $third = $this->refresh($first['refresh_token'])->assertOk()->json();
        // Much later it can only be a copy.
        $this->travel(5)->minutes();
        $this->refresh($first['refresh_token'])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        foreach ([$second, $third] as $tokens) {
            $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();
            $this->refresh($tokens['refresh_token'])->assertStatus(400);
        }
        // An access token cannot be used to get more.
        $this->refresh($this->trade($this->approve()['code'])->json('access_token'))->assertStatus(400);
    }

    public function test_a_connection_ends_when_removed_over_signed_out_or_the_password_changes(): void
    {
        $tokens = $this->trade($this->approve([], ['days' => 7])['code'])->json();
        $id = (int) DB::table('mcp_keys')->value('id');
        $this->actingAs($this->owner)->get(self::HOST.'/connect-ai')->assertOk()->assertSee('Connected apps')->assertSee('Example App')->assertSee('app.example.com');
        $this->actingAs($this->other)->get(self::HOST.'/connect-ai')->assertOk()->assertDontSee('Example App');
        $this->delete(self::HOST.'/connect-ai/keys/'.$id)->assertNotFound();
        $this->rpc($tokens['access_token'], 'tools/list')->assertOk();
        $this->actingAs($this->owner)->delete(self::HOST.'/connect-ai/keys/'.$id)->assertRedirect();
        $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();
        $this->refresh($tokens['refresh_token'])->assertStatus(400);

        // Renewing does not make it last longer than the person chose.
        $tokens = $this->trade($this->approve([], ['days' => 7])['code'])->json();
        $this->travel(7 * 24 * 60 - 10)->minutes();
        $tokens = $this->refresh($tokens['refresh_token'])->assertOk()->json();
        $this->assertSame(600, $tokens['expires_in']);
        $this->travel(11)->minutes();
        $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();
        $this->refresh($tokens['refresh_token'])->assertStatus(400);

        $tokens = $this->trade($this->approve()['code'])->json();
        $this->post(self::HOST.'/oauth/revoke', ['token' => 'mcr_unknown'])->assertOk();
        $this->rpc($tokens['access_token'], 'tools/list')->assertOk();
        $this->post(self::HOST.'/oauth/revoke', ['token' => $tokens['refresh_token']])->assertOk();
        $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();

        $tokens = $this->trade($this->approve()['code'])->json();
        $this->owner->forceFill(['password' => Hash::make('another one')])->save();
        $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();
        $this->refresh($tokens['refresh_token'])->assertStatus(400);
    }

    public function test_it_is_gone_while_switched_off_and_on_customer_domains(): void
    {
        $paths = [['get', '/.well-known/oauth-protected-resource/mcp'], ['get', '/.well-known/oauth-authorization-server'], ['post', '/oauth/register'], ['post', '/oauth/token'], ['post', '/oauth/revoke'], ['get', '/oauth/authorize']];
        $this->actingAs($this->owner);
        foreach ($paths as [$method, $path]) {
            $this->{$method}('http://asha-studio.localhost'.$path)->assertNotFound();
        }
        $this->switches(['mcp']);
        foreach ($paths as [$method, $path]) {
            $this->{$method}(self::HOST.$path)->assertNotFound();
        }
    }

    public function test_old_records_are_cleared_and_working_ones_kept(): void
    {
        $this->postJson(self::HOST.'/oauth/register', ['redirect_uris' => ['https://ok.example/cb']])->assertCreated();
        $used = $this->postJson(self::HOST.'/oauth/register', ['redirect_uris' => [self::BACK]])->json('client_id');
        $this->trade($this->approve(['client_id' => $used])['code'], ['client_id' => $used])->assertOk();
        $tokens = $this->trade($this->approve()['code'])->json();
        $this->travel(8)->days();
        $this->artisan('mcp:prune')->assertSuccessful();
        $this->assertSame([[$used], 0, ['refresh', 'refresh']], [DB::table('mcp_clients')->pluck('id')->all(), DB::table('mcp_codes')->count(), DB::table('mcp_tokens')->pluck('kind')->all()]);
        $this->refresh($tokens['refresh_token'])->assertOk();
    }

    public function test_there_is_a_limit_to_connected_apps(): void
    {
        for ($i = 0; $i < McpSignIn::MAX_APPS; $i++) {
            DB::table('mcp_keys')->insert(['user_id' => $this->owner->id, 'name' => 'App', 'client_id' => 'x', 'password_stamp' => 'x', 'scopes' => '[]', 'expires_at' => now()->addDay()]);
        }
        $this->actingAs($this->owner)->post($this->ask(), $this->form())->assertRedirect($this->ask())->assertSessionHasErrors('scopes');
        // Keys have their own limit.
        $this->assertNotSame('', $this->key($this->owner));
    }

    /** Address the app opens in the person's browser. A null leaves that part out. */
    private function ask(array $with = [], string $page = self::HOST.'/oauth/authorize'): string
    {
        return $page.'?'.http_build_query(array_filter(array_replace([
            'client_id' => self::APP, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
            'redirect_uri' => self::BACK, 'resource' => self::HOST.'/mcp', 'response_type' => 'code', 'scope' => implode(' ', array_keys(McpKeys::SCOPES)), 'state' => 'abc',
        ], $with), static fn (mixed $v): bool => $v !== null), '', '&', PHP_QUERY_RFC3986);
    }

    private function form(array $with = []): array
    {
        return array_replace(['decision' => 'approve', 'scopes' => ['sites:read', 'templates:read'], 'reach' => 'all', 'days' => 30, 'current_password' => 'password'], $with);
    }

    /** The person says yes. @return array<string, string> what the app is sent */
    private function approve(array $request = [], array $form = []): array
    {
        $to = $this->actingAs($this->owner->fresh())->post($this->ask($request), $this->form($form))->assertStatus(303)->assertSessionHasNoErrors()->headers->get('Location');
        $this->assertStringStartsWith(($request['redirect_uri'] ?? self::BACK).'?', $to);
        parse_str((string) parse_url($to, PHP_URL_QUERY), $answer);

        return $answer;
    }

    private function grant(string $code, array $with = []): array
    {
        return array_filter(array_replace(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => self::APP, 'redirect_uri' => self::BACK, 'code_verifier' => self::VERIFIER, 'resource' => self::HOST.'/mcp'], $with), static fn (mixed $v): bool => $v !== null);
    }

    private function trade(string $code, array $with = []): TestResponse
    {
        return $this->post(self::HOST.'/oauth/token', $this->grant($code, $with));
    }

    private function refresh(string $token, array $with = []): TestResponse
    {
        return $this->post(self::HOST.'/oauth/token', array_replace(['grant_type' => 'refresh_token', 'refresh_token' => $token, 'client_id' => self::APP], $with));
    }
}
