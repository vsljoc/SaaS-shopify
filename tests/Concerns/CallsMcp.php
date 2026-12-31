<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\User;
use App\Services\Mcp\McpKeys;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** Speaks to POST /mcp as an AI app does. */
trait CallsMcp
{
    /** Tables of the connector on SQLite, on top of those of InventoryTestCase. */
    protected function mcpTables(): void
    {
        foreach (['2026_12_20_000002_create_wallet_tables', '2027_01_08_000001_create_mcp_tables'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        // Its own migration adds checks that SQLite cannot.
        Schema::create('site_templates', function (Blueprint $t): void {
            $t->id();
            $t->string('key');
            $t->string('workspace_tenant_id')->nullable();
        });
    }

    /** @param list<string>|null $scopes null = every right */
    protected function key(User $user, ?array $scopes = null, ?array $sites = null, int $days = 30): string
    {
        return app(McpKeys::class)->create($user, 'Test app', $scopes ?? array_keys(McpKeys::SCOPES), $sites, $days);
    }

    protected function rpc(?string $key, string $method, array $params = [], array $headers = []): TestResponse
    {
        app()->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->postJson('http://127.0.0.1/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params],
            ['Accept' => 'application/json, text/event-stream'] + ($key === null ? [] : ['Authorization' => 'Bearer '.$key]) + $headers);
    }

    /** Names of the tools this key is shown. @return list<string> */
    protected function tools(string $key): array
    {
        return array_column($this->rpc($key, 'tools/list')->assertOk()->json('result.tools'), 'name');
    }

    /** The answer of a tool that worked. */
    protected function tool(string $key, string $name, array $arguments = []): array
    {
        $result = $this->rpc($key, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments])->assertOk()->json('result');
        $this->assertNotNull($result, $name.' was not found');
        $this->assertFalse($result['isError'] ?? false, $name.': '.($result['content'][0]['text'] ?? ''));

        return json_decode($result['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
    }

    /** The words of a tool that refused. */
    protected function refused(string $key, string $name, array $arguments = []): string
    {
        $answer = $this->rpc($key, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments])->json();
        $this->assertTrue(isset($answer['error']) || ($answer['result']['isError'] ?? false), $name.' was not refused: '.json_encode($answer));

        return $answer['error']['message'] ?? $answer['result']['content'][0]['text'];
    }
}
