<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Services\Mcp\McpKeys;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** The whole sign-in of an app on PostgreSQL, which refuses values that the light database of McpSignInTest lets through. */
class McpSignInDatabaseTest extends McpSiteTestCase
{
    private const HOST = 'http://127.0.0.1';

    private const PUBLISHED = 'https://chatgpt.com/oauth/client.json';

    private const BACK = 'https://chatgpt.com/connector_platform_oauth_redirect';

    public function test_published_and_registered_apps_get_in_stay_in_and_get_out(): void
    {
        $site = $this->site($this->owner, 'oak-signin');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::PUBLISHED => Http::response(['client_id' => self::PUBLISHED, 'client_name' => 'ChatGPT', 'redirect_uris' => [self::BACK],
            'token_endpoint_auth_method' => 'private_key_jwt', 'token_endpoint_auth_methods_supported' => ['none', 'private_key_jwt']])]);
        $registered = $this->postJson(self::HOST.'/oauth/register', ['client_name' => 'Desk App', 'redirect_uris' => [self::BACK]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);

        foreach ([self::PUBLISHED => 'ChatGPT', $registered => 'Desk App'] as $app => $name) {
            $ask = self::HOST.'/oauth/authorize?'.http_build_query(['client_id' => $app, 'redirect_uri' => self::BACK, 'response_type' => 'code', 'state' => 'abc',
                'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
                'resource' => self::HOST.'/mcp', 'scope' => implode(' ', array_keys(McpKeys::SCOPES))]);
            $this->actingAs($this->owner->fresh())->get($ask)->assertOk()->assertSee('Connect '.$name);
            $to = $this->post($ask, ['decision' => 'approve', 'scopes' => ['sites:read', 'orders:read', 'wallet:read'], 'reach' => 'all', 'days' => 30, 'current_password' => 'password'])
                ->assertStatus(303)->assertSessionHasNoErrors()->headers->get('Location');
            $this->assertStringStartsWith(self::BACK.'?', $to);
            parse_str((string) parse_url($to, PHP_URL_QUERY), $answer);
            $this->assertSame(['abc', self::HOST], [$answer['state'], $answer['iss']]);

            $tokens = $this->post(self::HOST.'/oauth/token', ['grant_type' => 'authorization_code', 'code' => $answer['code'], 'client_id' => $app, 'redirect_uri' => self::BACK,
                'code_verifier' => $verifier, 'resource' => self::HOST.'/mcp'])->assertOk()->json();
            $this->assertSame([(string) $site->id], array_column($this->tool($tokens['access_token'], 'list_sites')['sites'], 'id'));
            $this->assertNotContains('create_site', $this->tools($tokens['access_token']));
            $tokens = $this->post(self::HOST.'/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $app])->assertOk()->json();
            $this->tool($tokens['access_token'], 'get_wallet');
            $this->actingAs($this->owner->fresh())->get(self::HOST.'/connect-ai')->assertOk()->assertSee($name);

            $this->post(self::HOST.'/oauth/revoke', ['token' => $tokens['refresh_token'], 'client_id' => $app])->assertOk();
            $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();
        }
        $this->assertNotNull(DB::table('mcp_clients')->where('id', $registered)->value('connected_at'));
        $this->assertSame(1, DB::table('mcp_clients')->count());
    }
}
