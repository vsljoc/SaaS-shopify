<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\WorkspaceInvitationNotification;
use App\Repositories\WorkspaceInvitationRepository;
use App\Services\Billing\PlanLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Collection;

class WorkspaceInvitationService
{
    public function __construct(private readonly WorkspaceInvitationRepository $invitations, private readonly PlanLimits $limits) {}

    public function invite(Tenant $site, User $actor, string $email, string $role): void
    {
        abort_unless($actor->can('invite', $site), 403);
        if (! in_array($role, ['admin', 'staff'], true)) {
            throw ValidationException::withMessages(['role' => 'Choose Admin or Staff.']);
        }
        $email = strtolower(trim($email));
        // A second invitation to the same person, or one to another site of the same account, takes no second place.
        $token = $this->limits->adding((string) $site->workspace_id, 'staff.seats', 'email', fn (): string => $this->invitations->create($site, $actor, $email, $role), $this->limits->hasSeat((string) $site->workspace_id, $email) ? 0 : 1);
        Notification::route('mail', $email)->notify(new WorkspaceInvitationNotification($site->store_name, $token));
    }

    public function members(Tenant $site, User $actor): Collection
    {
        abort_unless($actor->can('invite', $site), 404);

        return $this->invitations->members($site);
    }

    public function removeMember(Tenant $site, User $actor, int $memberId): void
    {
        abort_unless($actor->can('invite', $site), 404);
        abort_unless($this->invitations->removeMember($site, $memberId), 404);
    }

    /** The owner decides what somebody on the team may do outside the site. They never get it by joining a site. */
    public function setAccount(Tenant $site, User $actor, int $memberId, ?string $role): void
    {
        abort_unless($actor->can('invite', $site), 404);
        $member = $this->invitations->members($site)->firstWhere('id', $memberId);
        abort_unless($member && $member->role !== 'owner', 404);
        abort_unless(DB::connection(config('tenancy.database.central_connection'))->table('workspaces')->where(['id' => $site->workspace_id, 'owner_id' => $actor->getKey()])->exists(), 404);
        $this->invitations->setAccount($site, $memberId, $role);
    }

    /** Open invitations for the owner's team page. */
    public function pending(Tenant $site, User $actor): Collection
    {
        abort_unless($actor->can('invite', $site), 404);

        return $this->invitations->pending($site);
    }

    /** Withdraw an invitation that has not been accepted; its link stops working. */
    public function revoke(Tenant $site, User $actor, int $invitationId): void
    {
        abort_unless($actor->can('invite', $site), 404);
        abort_unless($this->invitations->revoke($site, $invitationId), 404);
    }

    /**
     * What a signed-in member who cannot manage the team may see: their own role and who the owner
     * is. Null for anyone outside the workspace (and for the owner, who gets the full page), so
     * non-members still receive a 404 and learn nothing about the site.
     *
     * @return array{role: string, owner: ?object}|null
     */
    public function memberNotice(Tenant $site, User $actor): ?array
    {
        $role = $this->invitations->roleOf($site, (int) $actor->getKey());
        if ($role === null || $role === 'owner') {
            return null;
        }

        return ['role' => $role, 'owner' => $this->invitations->owner($site)];
    }

    /** What stands in the way of one more person, for <x-needs>. @return list<array> */
    public function room(Tenant $site, User $actor): array
    {
        return $this->limits->missing($actor, (string) $site->workspace_id, 'staff.seats');
    }

    public function accept(User $user, string $token): bool
    {
        $review = $this->review($user, $token);
        // Its place was counted when it was sent, but the plan may have become smaller since.
        if ($review['usable'] && $this->limits->refusal((string) $review['site']->workspace_id, 'staff.seats', 0) !== null) {
            throw ValidationException::withMessages(['invitation' => 'The team of '.$review['site']->store_name.' has no room for another person. Ask the owner to make room, then open this link again.']);
        }

        $joined = $this->invitations->accept($user, $token);
        if ($joined && $review['site'] !== null) {
            \App\Services\Push\Alerts::site($review['site'], 'team', $user->name.' joined your team', 'At '.$review['site']->store_name.'.', \App\Services\Push\Alerts::path('sites.team', ['tenantId' => $review['site']->getKey()]), 'joined-'.$user->id, (int) $user->id);
        }

        return $joined;
    }

    /**
     * What the signed-in user may see before accepting. Details only when the invitation is still
     * usable by this account (same rules as accept()); otherwise nothing about the site leaks.
     *
     * @return array{usable: bool, site?: \App\Models\Tenant, role?: string, inviter?: ?string, expires_at?: \Carbon\CarbonInterface}
     */
    public function review(User $user, string $token): array
    {
        $invitation = $this->invitations->findByToken($token);
        if (! $invitation || $invitation->accepted_at || $invitation->expires_at->isPast()
            || $invitation->email !== strtolower($user->email) || ! $user->hasVerifiedEmail()) {
            return ['usable' => false];
        }

        $site = $this->invitations->siteOf($invitation);
        if (! $site) {
            return ['usable' => false];
        }

        return [
            'usable' => true,
            'site' => $site,
            'role' => $invitation->role,
            'inviter' => $this->invitations->inviterName($invitation),
            'expires_at' => $invitation->expires_at,
        ];
    }
}
