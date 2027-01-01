<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The second step of signing in: a code from an app on the person's phone, or one of ten codes kept for when it is lost. */
final class TwoStepSignIn
{
    public const PENDING = 'two_step_sign_in';

    private const CODES = 10;

    public function __construct(private readonly AuditLog $audit) {}

    public function on(User $user): bool
    {
        return $user->getAttribute('two_step_on_at') !== null && $user->getAttribute('two_step_secret') !== null;
    }

    /** The platform owner has to use it, on the live site. */
    public function missing(?User $user): bool
    {
        return $user !== null && $user->isSuperAdmin() && (bool) config('platform.two_step_required') && ! $this->on($user);
    }

    /** @return list<string> the codes to keep, shown once */
    public function turnOn(User $user, string $secret, string $code): array
    {
        $slot = Totp::slot($secret, $this->tidy($code));
        if ($slot === null) {
            throw ValidationException::withMessages(['code' => 'This code is not right. Check that the clock of your phone is set by itself, then type the newest code.']);
        }
        [$codes, $kept] = $this->make();
        $user->forceFill(['two_step_secret' => encrypt($secret), 'two_step_codes' => $kept, 'two_step_on_at' => now(), 'two_step_slot' => $slot])->save();
        $this->audit->add('account.two-step.on', 'Turned on two-step sign-in', user: $user);

        return $codes;
    }

    public function turnOff(User $user, string $how = 'Turned off two-step sign-in'): void
    {
        $user->forceFill(['two_step_secret' => null, 'two_step_codes' => null, 'two_step_on_at' => null, 'two_step_slot' => null])->save();
        $this->audit->add('account.two-step.off', $how, user: $user);
    }

    /** @return list<string> */
    public function newCodes(User $user): array
    {
        [$codes, $kept] = $this->make();
        $user->forceFill(['two_step_codes' => $kept])->save();
        $this->audit->add('account.two-step.codes', 'Made new recovery codes', user: $user);

        return $codes;
    }

    public function codesLeft(User $user): int
    {
        return count($this->kept($user));
    }

    /** @throws ValidationException when it is wrong, was used before, or somebody tries too often */
    public function check(User $user, string $code): void
    {
        $key = 'two-step:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Wait '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minutes, then try again.']);
        }
        RateLimiter::hit($key, 900);
        $code = $this->tidy($code);
        $right = DB::connection($user->getConnectionName())->transaction(function () use ($user, $code): bool {
            // Locked, so the same code cannot be used by two requests at once.
            $fresh = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            if ($fresh === null || ! $this->on($fresh)) {
                return false;
            }
            if (preg_match('/^\d{6}$/', $code) === 1) {
                $slot = Totp::slot((string) decrypt($fresh->two_step_secret), $code, $fresh->two_step_slot === null ? null : (int) $fresh->two_step_slot);
                if ($slot !== null) {
                    $fresh->forceFill(['two_step_slot' => $slot])->save();
                }

                return $slot !== null;
            }
            $kept = $this->kept($fresh);
            foreach ($kept as $i => $hash) {
                if (hash_equals($hash, $this->hash($code))) {
                    unset($kept[$i]);
                    $fresh->forceFill(['two_step_codes' => json_encode(array_values($kept))])->save();
                    $this->audit->add('account.two-step.recovery', 'Signed in with a recovery code; '.count($kept).' left', user: $fresh);

                    return true;
                }
            }

            return false;
        });
        if (! $right) {
            throw ValidationException::withMessages(['code' => 'This code is not right, or it was used before. Type the newest one from your app.']);
        }
        RateLimiter::clear($key);
        $user->refresh();
    }

    public function needPassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->getAuthPassword())) {
            throw ValidationException::withMessages(['password' => 'This is not your password.']);
        }
    }

    private function tidy(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }

    /** They are long and random, so a keyed hash is enough. */
    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    /** @return array{0: list<string>, 1: string} */
    private function make(): array
    {
        $codes = array_map(static fn (): string => strtoupper(Str::random(5).'-'.Str::random(5)), range(1, self::CODES));

        return [$codes, json_encode(array_map(fn (string $code): string => $this->hash($this->tidy($code)), $codes), JSON_THROW_ON_ERROR)];
    }

    /** @return list<string> */
    private function kept(User $user): array
    {
        return array_values(array_filter((array) json_decode((string) $user->getAttribute('two_step_codes'), true), is_string(...)));
    }
}
