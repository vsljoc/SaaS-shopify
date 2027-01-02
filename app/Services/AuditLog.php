<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Like;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Who changed what, and when. App\Http\Middleware\AuditTrail writes a line for every change made on a screen; what is
 * not a screen (signing in, a command) calls add() itself. Never put what somebody typed in here, only what was done.
 */
final class AuditLog
{
    public const KEEP_DAYS = 365;

    public function add(string $action, string $summary, ?Tenant $site = null, ?User $user = null): void
    {
        // A line that can't be written must never undo the work it is about.
        rescue(fn () => $this->table()->insert([
            'at' => now(), 'user_id' => $user?->getKey(), 'who' => $user === null ? null : Str::limit($user->name.' ('.$user->email.')', 250),
            'tenant_id' => $site?->getKey(), 'site' => $site === null ? null : Str::limit((string) $site->store_name, 250),
            'action' => Str::limit($action, 95, ''), 'summary' => Str::limit(trim($summary), 490), 'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]));
        if ($user !== null && in_array($action, ['account.sign-in.failed', 'account.two-step.on', 'account.two-step.off', 'account.two-step.recovery'], true)) {
            \App\Services\Push\Alerts::people([(int) $user->getKey()], 'security', 'Your sign-in', $summary, \App\Services\Push\Alerts::path('settings.edit'), $action);
        }
    }

    /** @param array{q?: ?string, from?: ?string, to?: ?string} $find */
    public function lines(array $find, ?Tenant $site = null, ?int $user = null): LengthAwarePaginator
    {
        $words = trim((string) ($find['q'] ?? ''));
        $like = Like::has(mb_strtolower($words));
        $zone = app(\App\Support\Clock::class)->zone();

        return $this->table()
            ->when($site !== null, fn (Builder $q) => $q->where('tenant_id', $site->getKey()))
            ->when($user !== null, fn (Builder $q) => $q->where('user_id', $user))
            ->when($words !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereRaw("lower(summary) like ? escape '!'", [$like])->orWhereRaw("lower(who) like ? escape '!'", [$like])->orWhereRaw("lower(site) like ? escape '!'", [$like])))
            ->when($find['from'] ?? null, fn (Builder $q, string $day) => $q->where('at', '>=', \Illuminate\Support\Carbon::parse($day, $zone)->startOfDay()->utc()))
            ->when($find['to'] ?? null, fn (Builder $q, string $day) => $q->where('at', '<=', \Illuminate\Support\Carbon::parse($day, $zone)->endOfDay()->utc()))
            ->orderByDesc('id')->paginate(10)->withQueryString();
    }

    public function prune(): int
    {
        return $this->table()->where('at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    private function table(): Builder
    {
        return DB::connection(config('tenancy.database.central_connection'))->table('audit_log');
    }
}
