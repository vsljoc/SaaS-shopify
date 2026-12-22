<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class AdminSecurityAlerts
{
    public function report(Throwable $error): void
    {
        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
        $path = substr(request()->path(), 0, 200);
        $suspiciousPath = preg_match('~(?:^|/)(?:webhooks|\.env|\.git|wp-admin|phpmyadmin|vendor/phpunit)(?:/|$)~i', $path) === 1;
        if (! in_array($status, [403, 419, 429], true) && $status < 500
            && ! ($suspiciousPath && in_array($status, [400, 404], true))) {
            return;
        }

        $request = request();
        $fingerprint = hash('sha256', $status.'|'.$path.'|'.$request->ip());
        if (! Cache::add('admin-security-alert:'.$fingerprint, true, now()->addMinutes(15))) {
            return;
        }

        $recipients = User::query()->where('role', 'super_admin')->whereNotNull('email_verified_at')->pluck('email')->all();
        if ($recipients === []) {
            return;
        }

        // Keep query strings, request bodies, headers and exception messages out of alert email.
        $body = implode("\n", [
            'A platform request needs review.',
            'HTTP status: '.$status,
            'Method: '.$request->method(),
            'Path: /'.$path,
            'Exception: '.get_class($error),
            'User ID: '.($request->user()?->getAuthIdentifier() ?? 'guest'),
            'Time: '.now()->toIso8601String(),
        ]);

        rescue(fn () => Mail::raw($body, fn ($message) => $message
            ->to($recipients)->subject('Studio security or error alert: '.$status)));
    }
}
