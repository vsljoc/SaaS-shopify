<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiCredits
{
    use AiDatabase;

    public static function units(string|int $value): int
    {
        if (! preg_match('/\A\d{1,7}(?:\.\d{1,6})?\z/', (string) $value)) {
            throw ValidationException::withMessages(['credits' => 'Use a positive amount with at most six decimal places.']);
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $value), 2, '');

        return (int) $whole * 1000000 + (int) str_pad($fraction, 6, '0');
    }

    public static function display(int $units): string
    {
        return rtrim(rtrim(sprintf('%d.%06d', intdiv($units, 1000000), abs($units % 1000000)), '0'), '.');
    }

    public static function charge(array $rate, int $input, int $cached, int $output): int
    {
        if ($input < 0 || $cached < 0 || $cached > $input || $output < 0 || $input > 1000000 || $output > 1000000) {
            throw new \InvalidArgumentException('Invalid provider usage.');
        }
        $sum = bcmul((string) ($input - $cached), (string) $rate['input_rate'], 0);
        $sum = bcadd($sum, bcmul((string) $cached, (string) $rate['cached_rate'], 0), 0);
        $sum = bcadd($sum, bcmul((string) $output, (string) $rate['output_rate'], 0), 0);

        return (int) bcdiv(bcadd($sum, '999999', 0), '1000000', 0);
    }

    public function workspaces(User $user)
    {
        $q = $this->db()->table('workspaces');
        if (! $user->isSuperAdmin()) {
            $q->where(function ($q) use ($user) {
                $q->where('owner_id', $user->id)->orWhereIn('id', $this->db()->table('workspace_memberships')->select('workspace_id')->where('user_id', $user->id));
            });
        }

        return $q->orderBy('name')->get();
    }

    public function workspace(User $user, ?string $id = null): object
    {
        if ($id !== null) {
            $workspace = $this->workspaces($user)->firstWhere('id', $id);
            abort_unless($workspace, 404);

            return $workspace;
        }
        $existing = $this->workspaces($user)->firstWhere('owner_id', $user->id) ?? $this->workspaces($user)->first();
        if ($existing) {
            return $existing;
        }

        return $this->db()->transaction(function () use ($user) {
            $this->db()->table('users')->where('id', $user->id)->lockForUpdate()->firstOrFail();
            $existing = $this->db()->table('workspaces')->where('owner_id', $user->id)->first();
            if ($existing) {
                return $existing;
            }
            $id = (string) Str::uuid();
            $this->db()->table('workspaces')->insert(['id' => $id, 'owner_id' => $user->id, 'name' => mb_substr($user->name.' workspace', 0, 120), 'created_at' => now(), 'updated_at' => now()]);
            $this->db()->table('workspace_memberships')->insert(['workspace_id' => $id, 'user_id' => $user->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);

            return $this->db()->table('workspaces')->where('id', $id)->first();
        });
    }

    public function account(string $workspace): object
    {
        $this->db()->table('ai_accounts')->insertOrIgnore(['id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'balance' => 0, 'reserved' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return $this->db()->table('ai_accounts')->where('workspace_id', $workspace)->first();
    }

    public function grant(string $workspace, int $amount, int $actor, string $reference, string $reason, ?string $expires = null, ?string $source = null): void
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['credits' => 'Credits must be greater than zero.']);
        }
        $account = $this->account($workspace);
        $this->db()->transaction(function () use ($account, $amount, $actor, $reference, $reason, $expires, $source) {
            $a = $this->db()->table('ai_accounts')->where('id', $account->id)->lockForUpdate()->firstOrFail();
            if ($this->db()->table('ai_ledger')->where(['account_id' => $a->id, 'kind' => 'grant', 'reference' => $reference])->exists()) {
                return;
            }
            if ($source && $this->db()->table('ai_credit_grants')->where(['account_id' => $a->id, 'source' => $source])->exists()) {
                return;
            }
            $this->db()->table('ai_credit_grants')->insert(['id' => (string) Str::uuid(), 'account_id' => $a->id, 'kind' => $expires ? 'included' : 'grant', 'source' => $source ?? 'grant:'.$reference, 'remaining' => $amount, 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
            $balance = (int) $a->balance + $amount;
            $this->db()->table('ai_accounts')->where('id', $a->id)->update(['balance' => $balance, 'updated_at' => now()]);
            $this->db()->table('ai_ledger')->insert(['account_id' => $a->id, 'actor_id' => $actor, 'kind' => 'grant', 'reference' => $reference, 'delta' => $amount, 'balance_after' => $balance, 'reason' => $reason, 'created_at' => now()]);
        });
    }

    public function reserve(object $account, int $actor, ?string $site, string $key, string $hash, int $maximum, string $action = 'editor.header_link'): object
    {
        return $this->db()->transaction(function () use ($account, $actor, $site, $key, $hash, $maximum, $action) {
            $a = $this->db()->table('ai_accounts')->where('id', $account->id)->lockForUpdate()->firstOrFail();
            $this->expireLocked($a);
            $a = $this->db()->table('ai_accounts')->where('id', $a->id)->firstOrFail();
            $old = $this->db()->table('ai_requests')->where(['account_id' => $a->id, 'user_id' => $actor, 'idempotency_key' => $key])->first();
            if ($old) {
                abort_unless(hash_equals($old->payload_hash, $hash), 409, 'This request identifier was already used for different content.');

                return $old;
            }
            if ((int) $a->balance - (int) $a->reserved < $maximum) {
                throw ValidationException::withMessages(['message' => 'Not enough AI credits. Ask your workspace owner to add credits.']);
            }
            $id = (string) Str::uuid();
            $this->db()->table('ai_accounts')->where('id', $a->id)->update(['reserved' => (int) $a->reserved + $maximum, 'updated_at' => now()]);
            $this->db()->table('ai_requests')->insert(['id' => $id, 'account_id' => $a->id, 'user_id' => $actor, 'site_id' => $site, 'idempotency_key' => $key, 'payload_hash' => $hash, 'action' => $action, 'status' => 'reserved', 'reserved' => $maximum, 'created_at' => now(), 'updated_at' => now()]);
            $left = $maximum;
            $grants = $this->db()->table('ai_credit_grants')->where('account_id', $a->id)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')->orderBy('expires_at')->orderBy('created_at')->orderBy('id')->get();
            foreach ($grants as $grant) {
                $amount = min($left, (int) $grant->remaining - (int) $grant->reserved);
                if ($amount <= 0) {
                    continue;
                }
                $this->db()->table('ai_credit_grants')->where('id', $grant->id)->increment('reserved', $amount);
                $this->db()->table('ai_credit_allocations')->insert(['request_id' => $id, 'grant_id' => $grant->id, 'amount' => $amount]);
                $left -= $amount;
                if ($left === 0) {
                    break;
                }
            }
            if ($left !== 0) {
                throw new \RuntimeException('AI grant balance needs reconciliation.');
            }

            return $this->db()->table('ai_requests')->where('id', $id)->firstOrFail();
        });
    }

    public function finish(string $id, ?array $result = null, array $usage = [], array $rates = [], ?string $model = null): void
    {
        $this->db()->transaction(function () use ($id, $result, $usage, $rates, $model) {
            $request = $this->db()->table('ai_requests')->where('id', $id)->firstOrFail();
            $a = $this->db()->table('ai_accounts')->where('id', $request->account_id)->lockForUpdate()->firstOrFail();
            $r = $this->db()->table('ai_requests')->where('id', $id)->lockForUpdate()->firstOrFail();
            if (! in_array($r->status, ['reserved', 'running'], true)) {
                return;
            }
            $cost = $result === null ? 0 : self::charge($rates, $usage['input'], $usage['cached'], $usage['output']);
            // An unexpectedly larger provider bill is absorbed, never charged beyond the reservation.
            $cost = min($cost, (int) $r->reserved);
            $balance = (int) $a->balance - $cost;
            $left = $cost;
            foreach ($this->db()->table('ai_credit_allocations')->where('request_id', $id)->orderBy('id')->get() as $allocation) {
                $grant = $this->db()->table('ai_credit_grants')->where('id', $allocation->grant_id)->firstOrFail();
                $consume = min($left, (int) $allocation->amount);
                $this->db()->table('ai_credit_grants')->where('id', $grant->id)->update(['remaining' => (int) $grant->remaining - $consume, 'reserved' => (int) $grant->reserved - (int) $allocation->amount, 'updated_at' => now()]);
                $left -= $consume;
            }
            $this->db()->table('ai_accounts')->where('id', $a->id)->update(['balance' => $balance, 'reserved' => (int) $a->reserved - (int) $r->reserved, 'updated_at' => now()]);
            $this->db()->table('ai_requests')->where('id', $id)->update(['status' => $result === null ? 'failed' : 'completed', 'charged' => $cost, 'result' => $result === null ? null : (in_array($r->action, ['chat.playground', 'chat.visitor'], true) ? Crypt::encryptString(json_encode($result, JSON_THROW_ON_ERROR)) : json_encode($result, JSON_THROW_ON_ERROR)), 'rates' => json_encode($rates), 'model' => $model, 'input_tokens' => $usage['input'] ?? 0, 'cached_tokens' => $usage['cached'] ?? 0, 'output_tokens' => $usage['output'] ?? 0, 'updated_at' => now()]);
            $this->db()->table('ai_ledger')->insert(['account_id' => $a->id, 'actor_id' => $r->user_id, 'kind' => $result === null ? 'release' : 'usage', 'reference' => $id, 'delta' => -$cost, 'balance_after' => $balance, 'reason' => $result === null ? 'AI request failed; reservation released' : (str_starts_with($r->action, 'chat.') ? ($r->action === 'chat.visitor' ? 'Visitor chatbot answer' : 'Chatbot playground answer') : 'Editor AI suggestion'), 'created_at' => now()]);
            $this->expireLocked($this->db()->table('ai_accounts')->where('id', $a->id)->firstOrFail());
        });
    }

    public function recover(): int
    {
        $ids = $this->db()->table('ai_requests')->whereIn('status', ['reserved', 'running'])->where('created_at', '<', now()->subMinutes(5))->pluck('id');
        foreach ($ids as $id) {
            $this->finish($id);
        }
        foreach ($this->db()->table('ai_credit_grants')->where('expires_at', '<=', now())->where('remaining', '>', 0)->distinct()->pluck('account_id') as $accountId) {
            $this->expire($accountId);
        }

        return $ids->count();
    }

    public function expire(string $accountId): void
    {
        $this->db()->transaction(fn () => $this->expireLocked($this->db()->table('ai_accounts')->where('id', $accountId)->lockForUpdate()->firstOrFail()));
    }

    private function expireLocked(object $a): void
    {
        foreach ($this->db()->table('ai_credit_grants')->where('account_id', $a->id)->where('expires_at', '<=', now())->where('remaining', '>', 0)->get() as $grant) {
            $amount = (int) $grant->remaining - (int) $grant->reserved;
            if ($amount <= 0) {
                continue;
            }
            $a->balance -= $amount;
            $this->db()->table('ai_credit_grants')->where('id', $grant->id)->update(['remaining' => $grant->reserved, 'updated_at' => now()]);
            $this->db()->table('ai_accounts')->where('id', $a->id)->update(['balance' => $a->balance, 'updated_at' => now()]);
            $this->db()->table('ai_ledger')->insert(['account_id' => $a->id, 'actor_id' => null, 'kind' => 'expiry', 'reference' => (string) Str::uuid(), 'delta' => -$amount, 'balance_after' => $a->balance, 'reason' => 'Unused included credits expired', 'created_at' => now()]);
        }
    }
}
