<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Pages can only be framed by this site, unless a response sets its own framing policy. */
final class SecurityHeadersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->group(function () {
            Route::get('/_h/plain', fn () => response('ok'));
            Route::get('/_h/widget', fn () => response('ok')->header('Content-Security-Policy', "default-src 'none'; frame-ancestors https://shop.example"));
            Route::get('/_h/strict', fn () => response('ok')->header('Content-Security-Policy', "default-src 'self'"));
            Route::get('/_h/own', fn () => response('ok')->header('X-Frame-Options', 'DENY'));
        });
    }

    public function test_pages_get_safe_defaults(): void
    {
        $this->get('/_h/plain')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_a_response_with_its_own_framing_policy_keeps_it(): void
    {
        $this->get('/_h/widget')->assertHeaderMissing('X-Frame-Options')->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors https://shop.example");
        $this->get('/_h/own')->assertHeader('X-Frame-Options', 'DENY');
        // A page policy without frame rules is left as it is; the frame header still protects it.
        $this->get('/_h/strict')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Content-Security-Policy', "default-src 'self'");
    }
}
