<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RecordFailedLogin
{
    public function handle(Failed $event): void
    {
        Log::notice('security.login_failed', [
            'event_id' => (string) Str::uuid(),
            'route' => request()->route()?->getName(),
            'guard' => $event->guard,
            'account_id' => $event->user?->getAuthIdentifier(),
        ]);
    }
}
