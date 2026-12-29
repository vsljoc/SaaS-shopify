<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Background polls must not use up a one-time message or save over the session. */
final class ReadOnlySessionTest extends TestCase
{
    private string $dir;

    private ?string $id = null;

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** One request with the browser's session cookie and a freshly loaded session. */
    private function visit(string $method, string $uri)
    {
        // Forget what is in memory (without saving), so the request reads only what the store holds.
        $this->app['session']->driver()->flush();
        if ($this->id) {
            $this->withCookie(config('session.cookie'), $this->id);
        }
        $response = $method === 'POST' ? $this->post($uri) : $this->get($uri);
        $this->id ??= $this->app['session']->driver()->getId();

        return $response;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Like a real server: the session lives in a file and each request loads it fresh.
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ro-session-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        config(['session.driver' => 'file', 'session.files' => $this->dir]);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        Route::middleware('web')->group(function () {
            Route::post('/_t/save', fn () => redirect('/_t/page')->with('status', 'Saved!'));
            Route::get('/_t/page', fn () => response((string) session('status', 'none').'|'.(string) session('touched', 'clean')));
            Route::get('/_t/poll', function () {
                session()->put('touched', 'yes');

                return response()->json(['ok' => true]);
            })->middleware('session.readonly');
            Route::get('/_t/normal', fn () => response()->json(['ok' => true]));
        });
    }

    public function test_a_background_poll_leaves_the_message_for_the_next_page(): void
    {
        $this->visit('GET', '/_t/page')->assertSeeText('none|clean');
        $this->visit('POST', '/_t/save')->assertRedirect('/_t/page');
        $this->visit('GET', '/_t/poll')->assertOk();
        $this->visit('GET', '/_t/poll')->assertOk();
        // The message is still there, and nothing the poll changed was saved.
        $this->visit('GET', '/_t/page')->assertSeeText('Saved!|clean');
        $this->visit('GET', '/_t/page')->assertSeeText('none|clean');
    }

    public function test_an_ordinary_request_in_between_still_uses_the_message_up(): void
    {
        $this->visit('GET', '/_t/page')->assertSeeText('none|clean');
        $this->visit('POST', '/_t/save')->assertRedirect();
        $this->visit('GET', '/_t/normal')->assertOk();
        $this->visit('GET', '/_t/page')->assertSeeText('none|clean');
    }

    public function test_the_balance_and_inbox_polls_are_read_only(): void
    {
        foreach (['ai.balance', 'wallet.balance', 'ai.inbox.count', 'ai.inbox.list', 'ai.inbox.poll'] as $name) {
            $this->assertContains('session.readonly', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }
}
