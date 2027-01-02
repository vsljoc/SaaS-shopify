<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Signing in with a Google account: who is it, and which account here belongs to them. */
final class GoogleSignIn
{
    public function __construct(private readonly GoogleApp $app, private readonly AuditLog $audit) {}

    public function url(string $state, string $back): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->app->keys()['id'], 'redirect_uri' => $back, 'response_type' => 'code', 'scope' => 'openid email profile', 'state' => $state, 'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{sub: string, email: string, name: string} */
    public function who(string $code, string $back): array
    {
        $keys = $this->app->keys();
        try {
            $answer = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $back, 'client_id' => $keys['id'], 'client_secret' => $keys['secret'],
            ]);
            $token = $answer->json('access_token');
            if (! is_string($token)) {
                // Only Google's own word for it, never the keys or the code.
                Log::warning('Google sign-in refused', ['status' => $answer->status(), 'error' => $answer->json('error')]);
            }
            $me = is_string($token) ? Http::timeout(10)->withToken($token)->get('https://openidconnect.googleapis.com/v1/userinfo') : null;
        } catch (Throwable $e) {
            Log::warning('Google sign-in could not reach Google', ['exception_type' => $e::class]);
            $me = null;
        }
        if (! $me?->successful() || ! is_string($me->json('sub')) || ! is_string($me->json('email'))) {
            throw $this->no('Google did not confirm the sign-in. Please try again.');
        }
        // Without this, somebody could claim an address that is not theirs.
        if (! in_array($me->json('email_verified'), [true, 'true'], true)) {
            throw $this->no('Google has not confirmed the email address of this account. Confirm it at Google, or log in with your password.');
        }
        $email = mb_strtolower(trim($me->json('email')));

        return ['sub' => $me->json('sub'), 'email' => $email, 'name' => mb_substr(trim((string) $me->json('name')) ?: Str::before($email, '@'), 0, 255)];
    }

    /** The account of this person, made when they are new. @param array{sub: string, email: string, name: string} $who */
    public function account(array $who): User
    {
        return DB::connection((new User)->getConnectionName())->transaction(function () use ($who): User {
            $user = User::query()->where('google_id', $who['sub'])->lockForUpdate()->first();
            if ($user === null && ($user = User::query()->whereRaw('lower(email) = ?', [$who['email']])->lockForUpdate()->first()) !== null) {
                if ($user->getAttribute('google_id') !== null) {
                    throw $this->no('This account uses another Google account. Choose that one, or log in with your password.');
                }
                if (! $user->hasVerifiedEmail()) {
                    $this->handOver($user);
                }
                $user->forceFill(['google_id' => $who['sub']])->save();
                $this->audit->add('account.google', 'Connected Google sign-in', user: $user);
            }
            if ($user === null) {
                $user = User::create(['name' => $who['name'], 'email' => $who['email'], 'password' => Str::password(40), 'role' => 'customer_owner']);
                \App\Services\Push\Alerts::platform('New customer', $user->name.' made an account.', '/dashboard', 'signup-'.$user->id);
                $user->forceFill(['google_id' => $who['sub'], 'email_verified_at' => now()])->save();
                event(new Verified($user));
            }
            // Said only to the person themselves.
            if ($user->getAttribute('suspended_at') !== null) {
                throw $this->no(AuthService::LOCKED);
            }

            return $user;
        });
    }

    /**
     * Somebody signed up with this address and never confirmed it. It may have been a stranger who knows the password, so
     * everything they could come back with ends now that the real owner is here.
     */
    private function handOver(User $user): void
    {
        $user->forceFill(['password' => Str::password(40), 'remember_token' => Str::random(60), 'email_verified_at' => now(),
            'two_step_secret' => null, 'two_step_codes' => null, 'two_step_on_at' => null, 'two_step_slot' => null])->save();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }
        event(new Verified($user));
    }

    private function no(string $why): ValidationException
    {
        return ValidationException::withMessages(['google' => $why]);
    }
}
