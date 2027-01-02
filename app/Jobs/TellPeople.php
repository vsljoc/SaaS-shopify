<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Push\Alerts;
use App\Support\SiteMembers;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Finds the people something concerns and sends each of them one notification (App\Services\Push\Alerts). */
class TellPeople implements ShouldQueue
{
    use Queueable;

    /** A busy day must not ring a phone without end. */
    private const MOST = 30;

    private const MINUTES = 10;

    public int $tries = 1;

    /** @param array<string, mixed> $to @param array{title: string, body: string, url: string, tag: string} $message */
    public function __construct(public readonly array $to, public readonly string $kind, public readonly array $message, public readonly ?int $except = null) {}

    public function handle(): void
    {
        try {
            foreach (Alerts::listening($this->ids(), $this->kind) as $id) {
                if ($id === $this->except) {
                    continue;
                }
                $n = RateLimiter::hit('push-alerts:'.$id, self::MINUTES * 60);
                if ($n <= self::MOST) {
                    SendWebPush::dispatch($id, $this->message)->onConnection($this->connection);
                } elseif ($n === self::MOST + 1) {
                    SendWebPush::dispatch($id, ['title' => 'A lot is happening', 'body' => 'Open your home screen to see everything. Notifications pause for a few minutes.', 'url' => '/dashboard', 'tag' => 'busy'])->onConnection($this->connection);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return list<int> */
    private function ids(): array
    {
        $central = (string) config('tenancy.database.central_connection');
        $db = DB::connection($central);
        $people = User::on($central)->whereNotNull('email_verified_at');
        if (isset($this->to['users'])) {
            return $people->whereIn('id', $this->to['users'])->pluck('id')->map(intval(...))->all();
        }
        if (isset($this->to['platform'])) {
            return $people->where('role', 'super_admin')->pluck('id')->map(intval(...))->all();
        }
        if (isset($this->to['site'])) {
            $site = Tenant::query()->find($this->to['site']);

            return $site === null ? [] : $people->where(fn ($q) => $q->whereIn('id', SiteMembers::of($site)->select('user_id'))->orWhere('id', $site->owner_id))->get()
                ->filter(static fn (User $u): bool => (int) $u->id === (int) $site->owner_id || $u->can('manage', $site))->pluck('id')->map(intval(...))->values()->all();
        }
        $workspace = (string) ($this->to['owner'] ?? $this->to['account']);
        $owner = $db->table('workspaces')->where('id', $workspace)->select('owner_id');

        return $people->where(fn ($q) => $q->whereIn('id', $owner)->when(isset($this->to['account']), fn ($w) => $w
            ->orWhereIn('id', $db->table('workspace_memberships')->where('workspace_id', $workspace)->whereIn('role', ['owner', 'admin'])->select('user_id'))))->pluck('id')->map(intval(...))->all();
    }
}
