<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\Booking;
use App\Models\User;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiPlans;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which workspace a request acts on, and what the signed-in person may do there. */
final class CalendarAccess
{
    public const FEATURE = 'calendar.event_types';

    public function __construct(private readonly AiCredits $workspaces, private readonly AiPlans $plans) {}

    private function db(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public function workspaces(User $user): Collection
    {
        return $this->workspaces->workspaces($user);
    }

    /** The chosen workspace, or the person's own; 404 when they are not a member. */
    public function workspace(User $user, ?string $id): object
    {
        return $this->workspaces->workspace($user, $id);
    }

    /** Owners and admins manage everyone's calendar; other members see and act on their own meetings. */
    public function canManage(User $user, object $workspace): bool
    {
        return $user->isSuperAdmin() || (int) $workspace->owner_id === (int) $user->id
            || $this->db()->table('workspace_memberships')->where(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'role' => 'admin'])->exists();
    }

    public function canActOn(User $user, object $workspace, Booking $booking): bool
    {
        return $booking->workspace_id === $workspace->id
            && ($this->canManage($user, $workspace) || (int) $booking->host_id === (int) $user->id);
    }

    /** People who can host meetings in this workspace. */
    public function members(object $workspace): Collection
    {
        $ids = $this->db()->table('workspace_memberships')->where('workspace_id', $workspace->id)->pluck('user_id')
            ->push($workspace->owner_id)->unique();

        return User::on(config('tenancy.database.central_connection'))->whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'email']);
    }

    public function isMember(object $workspace, int $userId): bool
    {
        return (int) $workspace->owner_id === $userId
            || $this->db()->table('workspace_memberships')->where(['workspace_id' => $workspace->id, 'user_id' => $userId])->exists();
    }

    /** How many active meeting types the plan allows. */
    public function eventTypeLimit(object $workspace): int
    {
        return $this->plans->limit($workspace->id, self::FEATURE);
    }
}
