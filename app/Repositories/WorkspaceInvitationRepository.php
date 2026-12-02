<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class WorkspaceInvitationRepository
{
    public function members(Tenant $site): Collection
    {
        return DB::connection(config('tenancy.database.central_connection'))
            ->table('workspace_memberships as memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.workspace_id', $site->workspace_id)
            ->orderByRaw("case memberships.role when 'owner' then 0 when 'admin' then 1 else 2 end")
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email', 'memberships.role']);
    }

    public function removeMember(Tenant $site, int $memberId): bool
    {
        return DB::connection(config('tenancy.database.central_connection'))
            ->table('workspace_memberships')
            ->where('workspace_id', $site->workspace_id)
            ->where('user_id', $memberId)
            ->whereIn('role', ['admin', 'staff'])
            ->delete() === 1;
    }

    public function create(Tenant $site, User $actor, string $email, string $role): string
    {
        $token = bin2hex(random_bytes(32));
        WorkspaceInvitation::create([
            'workspace_id' => $site->workspace_id,
            'invited_by' => $actor->id,
            'email' => strtolower(trim($email)),
            'role' => $role,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);

        return $token;
    }

    public function accept(User $user, string $token): bool
    {
        if (! ctype_xdigit($token) || strlen($token) !== 64) {
            return false;
        }

        return DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($user, $token): bool {
            $invitation = WorkspaceInvitation::query()->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()->first();
            if (! $invitation || $invitation->accepted_at || $invitation->expires_at->isPast()
                || $invitation->email !== strtolower($user->email) || ! $user->hasVerifiedEmail()) {
                return false;
            }

            DB::connection(config('tenancy.database.central_connection'))->table('workspace_memberships')->insertOrIgnore([
                'workspace_id' => $invitation->workspace_id,
                'user_id' => $user->id,
                'role' => $invitation->role,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $invitation->update(['accepted_at' => now()]);

            return true;
        });
    }
}
