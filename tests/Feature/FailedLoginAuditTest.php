<?php

namespace Tests\Feature;

use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class FailedLoginAuditTest extends TestCase
{
    public function test_repeated_login_attempts_are_limited_before_validation(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/auth/login', ['email' => 'reader@example.test'])->assertUnprocessable();
        }

        $this->postJson('/auth/login', ['email' => 'READER@example.test'])->assertTooManyRequests();
        $this->postJson('/auth/login', ['email' => 'another@example.test'])->assertUnprocessable();
    }

    public function test_failed_login_event_records_only_allowed_metadata(): void
    {
        Log::spy();
        event(new Failed('web', null, ['email' => 'sample@example.test', 'password' => 'test-input']));
        Log::shouldHaveReceived('notice')->once()->withArgs(
            fn ($message, $context) => $message === 'security.login_failed'
                && Str::isUuid($context['event_id'])
                && $context === ['event_id' => $context['event_id'], 'route' => null, 'guard' => 'web', 'account_id' => null]
        );
    }
}
