<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Teams in a workspace's chat inbox (such as Sales or Support), each person's alert choices, and the nav badge count. */
final class ChatTeams
{
    use AiDatabase;

    public const MAX_TEAMS = 20;

    public function list(string $workspace): Collection
    {
        $teams = $this->db()->table('ai_chat_teams')->where('workspace_id', $workspace)->orderBy('name')->get();
        $members = $this->db()->table('ai_chat_team_members')->whereIn('team_id', $teams->pluck('id'))->get()->groupBy('team_id');

        return $teams->map(fn ($t) => tap($t, fn ($t) => $t->member_ids = collect($members[$t->id] ?? [])->pluck('user_id')->map(fn ($id) => (int) $id)->all()));
    }

    /** Teams a visitor may pick. */
    public function public(string $workspace): array
    {
        return $this->db()->table('ai_chat_teams')->where(['workspace_id' => $workspace, 'public' => true])->orderBy('name')->get(['id', 'name'])
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->all();
    }

    /** Only the owner or a workspace admin changes teams. */
    public function manages(User $user, object $workspace): bool
    {
        return (int) $workspace->owner_id === (int) $user->id
            || $this->db()->table('workspace_memberships')->where(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'role' => 'admin'])->exists();
    }

    /** @param list<int> $memberIds */
    public function save(object $workspace, ?string $id, string $name, bool $public, array $memberIds, Collection $workspaceMembers): void
    {
        $name = trim(strip_tags($name));
        if ($name === '' || mb_strlen($name) > 60) {
            throw ValidationException::withMessages(['name' => 'Give the team a name of up to 60 characters.']);
        }
        $ids = array_values(array_unique(array_map('intval', $memberIds)));
        if (array_diff($ids, $workspaceMembers->pluck('id')->map(fn ($i) => (int) $i)->all())) {
            throw ValidationException::withMessages(['members' => 'Only people of your account can join a team.']);
        }
        $this->db()->transaction(function () use ($workspace, $id, $name, $public, $ids) {
            $this->db()->table('workspaces')->where('id', $workspace->id)->lockForUpdate()->first();
            $clash = $this->db()->table('ai_chat_teams')->where('workspace_id', $workspace->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
            if ($clash) {
                throw ValidationException::withMessages(['name' => 'There is already a team with this name.']);
            }
            if ($id) {
                abort_unless($this->db()->table('ai_chat_teams')->where(['id' => $id, 'workspace_id' => $workspace->id])->exists(), 404);
                $this->db()->table('ai_chat_teams')->where('id', $id)->update(['name' => $name, 'public' => $public, 'updated_at' => now()]);
            } else {
                if ($this->db()->table('ai_chat_teams')->where('workspace_id', $workspace->id)->count() >= self::MAX_TEAMS) {
                    throw ValidationException::withMessages(['name' => 'You can have up to '.self::MAX_TEAMS.' teams.']);
                }
                $id = (string) Str::uuid();
                $this->db()->table('ai_chat_teams')->insert(['id' => $id, 'workspace_id' => $workspace->id, 'name' => $name, 'public' => $public, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->db()->table('ai_chat_team_members')->where('team_id', $id)->delete();
            $this->db()->table('ai_chat_team_members')->insert(array_map(fn ($u) => ['team_id' => $id, 'user_id' => $u], $ids));
        });
    }

    public function delete(object $workspace, string $id): void
    {
        $this->db()->transaction(function () use ($workspace, $id) {
            abort_unless($this->db()->table('ai_chat_teams')->where(['id' => $id, 'workspace_id' => $workspace->id])->exists(), 404);
            // Chats of the team go back to everyone.
            $this->db()->table('ai_chats')->where('team_id', $id)->update(['team_id' => null]);
            $this->db()->table('ai_chat_teams')->where('id', $id)->delete();
        });
    }

    /** Who hears about a chat: the assigned person, else the chat's team, else everyone. Always workspace members. */
    public function recipients(object $chat, Collection $workspaceMembers): Collection
    {
        if ($chat->assigned_user_id && ($one = $workspaceMembers->where('id', (int) $chat->assigned_user_id))->isNotEmpty()) {
            return $one->values();
        }
        if ($chat->team_id) {
            $ids = $this->db()->table('ai_chat_team_members')->where('team_id', $chat->team_id)->pluck('user_id')->map(fn ($i) => (int) $i)->all();
            $team = $workspaceMembers->whereIn('id', $ids);
            if ($team->isNotEmpty()) {
                return $team->values();
            }
        }

        return $workspaceMembers->values();
    }

    // ---- Alert settings -----------------------------------------------------------------------

    /** @return array{email: bool, push: bool} */
    public function settings(int $userId): array
    {
        $row = $this->db()->table('ai_chat_alert_settings')->where('user_id', $userId)->first();

        return ['email' => $row ? (bool) $row->email : true, 'push' => $row ? (bool) $row->push : true];
    }

    public function saveSettings(int $userId, bool $email, bool $push): void
    {
        $this->db()->table('ai_chat_alert_settings')->updateOrInsert(['user_id' => $userId], ['email' => $email, 'push' => $push, 'updated_at' => now(), 'created_at' => now()]);
    }

    // ---- Badge --------------------------------------------------------------------------------

    /**
     * Open chats that need this person: waiting chats nobody has taken that are for them (no team, or one of
     * their teams, or a team with nobody in it), and their own chats where the visitor wrote last.
     */
    public function needsMe(User $user): int
    {
        $workspaces = $this->db()->table('workspaces')->whereNull('merged_into')->where(fn ($q) => $q->where('owner_id', $user->id)
            ->orWhereIn('id', $this->db()->table('workspace_memberships')->select('workspace_id')->where('user_id', $user->id)))->pluck('id');
        if ($workspaces->isEmpty()) {
            return 0;
        }
        $myTeams = $this->db()->table('ai_chat_team_members')->where('user_id', $user->id)->pluck('team_id');

        return $this->db()->table('ai_chats as c')->whereIn('c.workspace_id', $workspaces)->where('c.status', 'open')->where('c.mode', 'human')
            ->where(function ($q) use ($user, $myTeams) {
                $q->where(fn ($w) => $w->whereNull('c.assigned_user_id')->whereNotNull('c.needs_person_at')->where(fn ($t) => $t->whereNull('c.team_id')->orWhereIn('c.team_id', $myTeams)
                    ->orWhereNotExists(fn ($m) => $m->from('ai_chat_team_members as tm')->whereColumn('tm.team_id', 'c.team_id'))))
                    ->orWhere(fn ($w) => $w->where('c.assigned_user_id', $user->id)->whereNotNull('c.last_visitor_at')
                        ->where(fn ($t) => $t->whereNull('c.last_agent_at')->orWhereColumn('c.last_visitor_at', '>', 'c.last_agent_at')));
            })->count();
    }
}
