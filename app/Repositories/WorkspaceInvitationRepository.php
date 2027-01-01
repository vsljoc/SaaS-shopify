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

    /** The signed-in user's role in this site's workspace, or null when they are not a member. */
    public function roleOf(Tenant $site, int $userId): ?string
    {
        $role = DB::connection(config('tenancy.database.central_connection'))
            ->table('workspace_memberships')
            ->where('workspace_id', $site->workspace_id)
            ->where('user_id', $userId)
            ->value('role');

        return is_string($role) ? $role : null;
    }

    /** Name and email of the workspace owner, for the owner-only notice. */
    public function owner(Tenant $site): ?object
    {
        return DB::connection(config('tenancy.database.central_connection'))
            ->table('workspace_memberships as memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.workspace_id', $site->workspace_id)
            ->where('memberships.role', 'owner')
            ->first(['users.name', 'users.email']);
    }

    /** Invitations not yet accepted and not expired, newest first. */
    public function pending(Tenant $site): Collection
    {
        return WorkspaceInvitation::query()
            ->leftJoin('users', 'users.id', '=', 'workspace_invitations.invited_by')
            ->where('workspace_invitations.workspace_id', $site->workspace_id)
            ->whereNull('workspace_invitations.accepted_at')
            ->where('workspace_invitations.expires_at', '>', now())
            ->orderByDesc('workspace_invitations.created_at')
            ->orderByDesc('workspace_invitations.id')
            ->get([
                'workspace_invitations.id', 'workspace_invitations.email', 'workspace_invitations.role',
                'workspace_invitations.expires_at', 'workspace_invitations.created_at', 'users.name as inviter_name',
            ])
            ->toBase();
    }

    /** Has this address an open invitation, or is this person on the team already? */
    public function expects(Tenant $site, string $email): bool
    {
        $email = strtolower(trim($email));

        return $this->pending($site)->contains(static fn (object $i): bool => strtolower($i->email) === $email)
            || $this->members($site)->contains(static fn (object $m): bool => strtolower($m->email) === $email);
    }

    /** Deleting the row invalidates its token; accepted invitations are history and stay. */
    public function revoke(Tenant $site, int $invitationId): bool
    {
        return WorkspaceInvitation::query()
            ->whereKey($invitationId)
            ->where('workspace_id', $site->workspace_id)
            ->whereNull('accepted_at')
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

    public function findByToken(string $token): ?WorkspaceInvitation
    {
        if (! ctype_xdigit($token) || strlen($token) !== 64) {
            return null;
        }

        return WorkspaceInvitation::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /** The site a workspace runs, for the invitation review page. */
    public function siteForWorkspace(string $workspaceId): ?Tenant
    {
        return Tenant::query()->where('workspace_id', $workspaceId)->orderBy('created_at')
            ->first(['id', 'workspace_id', 'store_name', 'platform_host', 'site_type']);
    }

    public function inviterName(WorkspaceInvitation $invitation): ?string
    {
        return User::query()->whereKey($invitation->invited_by)->value('name');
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
