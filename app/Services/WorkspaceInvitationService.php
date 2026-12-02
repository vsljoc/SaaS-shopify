<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\WorkspaceInvitationNotification;
use App\Repositories\WorkspaceInvitationRepository;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Collection;

class WorkspaceInvitationService
{
    public function __construct(private readonly WorkspaceInvitationRepository $invitations) {}

    public function invite(Tenant $site, User $actor, string $email, string $role): void
    {
        abort_unless($actor->can('invite', $site), 403);
        if (! in_array($role, ['admin', 'staff'], true)) {
            throw ValidationException::withMessages(['role' => 'Choose a valid workspace role.']);
        }
        $email = strtolower(trim($email));
        $token = $this->invitations->create($site, $actor, $email, $role);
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

    public function accept(User $user, string $token): bool
    {
        return $this->invitations->accept($user, $token);
    }
}
