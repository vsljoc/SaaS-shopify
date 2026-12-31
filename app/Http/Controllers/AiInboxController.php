<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\ChatBooking;
use App\Services\Ai\ChatTeams;
use App\Services\Push\WebPush;
use App\Services\Ai\WebChats;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The team's inbox for website chats: waiting chats first, reply, assign, hand back to the AI, close. */
class AiInboxController extends Controller
{
    use AiDatabase;

    public const FILTERS = ['waiting' => 'Waiting', 'mine' => 'Mine', 'teams' => 'My teams', 'unassigned' => 'Unassigned', 'ai' => 'With AI', 'open' => 'Open', 'closed' => 'Closed', 'all' => 'All'];

    public function index(Request $r, WebChats $chats)
    {
        $user = $r->user();
        $workspaces = $chats->teamWorkspaces($user);
        abort_if($workspaces->isEmpty(), 404);
        $workspace = $r->filled('workspace') ? $chats->team($user, (string) $r->query('workspace')) : $workspaces->first();
        [$filter, $search] = $this->filters($r);
        $chat = $r->filled('chat') ? $chats->chatFor($user, (string) $r->query('chat')) : null;
        abort_if($chat && $chat->workspace_id !== $workspace->id, 404);
        $messages = $chat ? $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->orderByDesc('id')->limit(300)->get()->reverse()->values() : collect();

        return response()->view('ai.inbox', [
            'workspaces' => $workspaces, 'workspace' => $workspace, 'filter' => $filter, 'search' => $search,
            'list' => $this->chatList($workspace, $user, $filter, $search), 'chat' => $chat, 'messages' => $messages,
            'names' => $this->names($messages), 'members' => $chats->members($workspace), 'teams' => app(ChatTeams::class)->list($workspace->id), 'bot' => $chat ? $this->db()->table('ai_deployments')->where('id', $chat->deployment_id)->value('name') : null,
            'typing' => $chat && $chats->typing($chat),
            'presence' => $chat ? $this->presence($chat->id, $user->id, false) : null,
            'aiCost' => $chat ? ['replies' => $messages->where('role', 'ai')->count(), 'credits' => \App\Services\Ai\AiCredits::display(app(\App\Services\Ai\ChatCostGuard::class)->chatUsed($chat))] : null,
            'canBook' => $chat && ($d = $this->db()->table('ai_deployments')->where('id', $chat->deployment_id)->first()) && app(ChatBooking::class)->target($d) !== null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** The chat list alone, polled by the page every few seconds. */
    public function listPartial(Request $r, WebChats $chats)
    {
        $w = $chats->team($r->user(), (string) $r->query('workspace'));
        [$filter, $search] = $this->filters($r);

        return response()->view('ai.inbox._list', ['list' => $this->chatList($w, $r->user(), $filter, $search), 'workspace' => $w, 'filter' => $filter, 'search' => $search, 'chat' => (object) ['id' => (string) $r->query('chat')]])->header('Cache-Control', 'private, no-store');
    }

    private function chatList(object $workspace, User $user, string $filter, string $search): Collection
    {
        $q = $this->db()->table('ai_chats as c')->join('ai_deployments as d', 'd.id', '=', 'c.deployment_id')->leftJoin('ai_chat_teams as t', 't.id', '=', 'c.team_id')
            ->where('c.workspace_id', $workspace->id)->select('c.*', 'd.name as bot', 't.name as team_name');
        match ($filter) {
            'waiting' => $q->where('c.status', 'open')->where('c.mode', 'human')->whereNotNull('c.needs_person_at'),
            'mine' => $q->where('c.status', 'open')->where('c.assigned_user_id', $user->id),
            'teams' => $q->where('c.status', 'open')->whereIn('c.team_id', $this->db()->table('ai_chat_team_members')->select('team_id')->where('user_id', $user->id)),
            'unassigned' => $q->where('c.status', 'open')->where('c.mode', 'human')->whereNull('c.assigned_user_id'),
            'ai' => $q->where('c.status', 'open')->where('c.mode', 'ai'),
            'open' => $q->where('c.status', 'open'),
            'closed' => $q->where('c.status', 'closed'),
            default => null,
        };
        if ($search !== '') {
            $like = '%'.mb_strtolower(addcslashes($search, '%_\\')).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(c.visitor_name) LIKE ?', [$like])->orWhereRaw('LOWER(c.visitor_email) LIKE ?', [$like])
                ->orWhereExists(fn ($m) => $m->from('ai_chat_messages as m')->whereColumn('m.chat_id', 'c.id')->whereRaw('LOWER(m.body) LIKE ?', [$like])));
        }
        // Waiting chats come first, longest wait at the top.
        $rows = $q->orderByRaw('CASE WHEN c.needs_person_at IS NULL OR c.status = ? THEN 1 ELSE 0 END', ['closed'])->orderBy('c.needs_person_at')->orderByDesc('c.last_message_at')->limit(100)->get();
        $last = $rows->isEmpty() ? collect() : $this->db()->table('ai_chat_messages')->whereIn('id', $this->db()->table('ai_chat_messages')->selectRaw('MAX(id)')->whereIn('chat_id', $rows->pluck('id'))->where('role', '!=', 'system')->groupBy('chat_id'))->get()->keyBy('chat_id');

        // How much the visitor wrote since anyone last replied, in chats that people answer.
        $human = $rows->where('mode', 'human')->where('status', 'open')->pluck('id');
        $open = $human->isEmpty() ? collect() : $this->db()->table('ai_chat_messages as m')->whereIn('m.chat_id', $human)->where('m.role', 'visitor')
            ->whereRaw("m.id > COALESCE((SELECT MAX(r.id) FROM ai_chat_messages r WHERE r.chat_id = m.chat_id AND r.role IN ('agent', 'ai')), 0)")
            ->groupBy('m.chat_id')->selectRaw('m.chat_id, COUNT(*) as n')->pluck('n', 'chat_id');

        return $rows->map(fn ($c) => tap($c, function ($c) use ($last, $open) {
            $c->preview = $last[$c->id] ?? null;
            $c->unanswered = (int) ($open[$c->id] ?? 0);
        }));
    }

    public function poll(Request $r, string $chat, WebChats $chats)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $q = $r->validate(['after' => 'nullable|integer|min:0', 'typing' => 'nullable|boolean']);
        $after = (int) ($q['after'] ?? 0);
        $presence = $this->presence($chat->id, $r->user()->id, (bool) ($q['typing'] ?? false));
        $messages = $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        $workspace = $this->db()->table('workspaces')->where('id', $chat->workspace_id)->first();

        return response()->json([
            'html' => $messages->isEmpty() ? '' : view('ai.inbox._messages', ['messages' => $messages, 'names' => $this->names($messages)])->render(),
            'last' => (int) ($messages->max('id') ?? $after),
            'typing' => $chats->typing($chat),
            'presence' => $presence,
            'state' => view('ai.inbox._state', ['chat' => $chat, 'members' => $chats->members($workspace), 'teams' => app(ChatTeams::class)->list($workspace->id)])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function reply(Request $r, string $chat, WebChats $chats)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $data = $r->validate(['text' => 'required|string|max:5000']);
        $chats->reply($r->user(), $chat, $data['text']);

        return $r->expectsJson() ? response()->json(['ok' => true]) : $this->back($chat);
    }

    public function mode(Request $r, string $chat, WebChats $chats)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $chats->setMode($r->user(), $chat, $r->validate(['mode' => 'required|in:ai,human'])['mode']);

        return $this->back($chat);
    }

    public function assign(Request $r, string $chat, WebChats $chats)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $id = $r->validate(['user_id' => 'nullable|integer'])['user_id'] ?? null;
        $chats->assign($chat, $id !== null ? (int) $id : null);

        return $this->back($chat);
    }

    public function team(Request $r, string $chat, WebChats $chats)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $chats->assignTeam($chat, $r->validate(['team_id' => 'nullable|uuid'])['team_id'] ?? null);

        return $this->back($chat);
    }

    /** Posts a "Book a time" button into the chat from a team member. */
    public function booking(Request $r, string $chat, WebChats $chats, ChatBooking $booking)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $d = $this->db()->table('ai_deployments')->where('id', $chat->deployment_id)->first();
        abort_unless($d && $booking->target($d), 422);
        $booking->offer($chat->id, $r->user()->id);

        return $this->back($chat);
    }

    /**
     * Marks this person as looking at the chat and says who else is: "Ravi is writing a reply" or "Mia is here".
     * Seen in the last 20 seconds counts as here; a keystroke in the last 8 as writing.
     */
    private function presence(string $chat, int $userId, bool $typing): ?string
    {
        $values = ['seen_at' => now()] + ($typing ? ['typing_at' => now()] : []);
        if ($this->db()->table('ai_chat_viewers')->where(['chat_id' => $chat, 'user_id' => $userId])->exists()) {
            $this->db()->table('ai_chat_viewers')->where(['chat_id' => $chat, 'user_id' => $userId])->update($values + ($typing ? [] : ['typing_at' => null]));
        } else {
            $this->db()->table('ai_chat_viewers')->insert($values + ['chat_id' => $chat, 'user_id' => $userId]);
        }
        $others = $this->db()->table('ai_chat_viewers as v')->join('users as u', 'u.id', '=', 'v.user_id')->where('v.chat_id', $chat)
            ->where('v.user_id', '!=', $userId)->where('v.seen_at', '>', now()->subSeconds(20))->orderBy('u.name')->get(['u.name', 'v.typing_at']);
        if ($others->isEmpty()) {
            return null;
        }
        $first = fn ($n) => \Illuminate\Support\Str::before(trim((string) $n), ' ') ?: 'Someone';
        $writing = $others->filter(fn ($o) => $o->typing_at && now()->subSeconds(8)->lt($o->typing_at))->map(fn ($o) => $first($o->name));
        $here = $others->map(fn ($o) => $first($o->name))->diff($writing);
        $parts = [];
        if ($writing->isNotEmpty()) {
            $parts[] = $writing->join(', ', ' and ').($writing->count() === 1 ? ' is' : ' are').' writing a reply';
        }
        if ($here->isNotEmpty()) {
            $parts[] = $here->join(', ', ' and ').($here->count() === 1 ? ' is' : ' are').' also here';
        }

        return implode(' · ', $parts).'.';
    }

    /** Chats waiting for this person, for the badge in the menu. */
    public function count(Request $r, ChatTeams $teams)
    {
        return response()->json(['count' => $teams->needsMe($r->user())])->header('Cache-Control', 'private, no-store');
    }

    // ---- Inbox settings: teams, and each person's alerts ----------------------------------------

    public function settings(Request $r, WebChats $chats, ChatTeams $teams, WebPush $push)
    {
        $workspaces = $chats->teamWorkspaces($r->user());
        abort_if($workspaces->isEmpty(), 404);
        $workspace = $r->filled('workspace') ? $chats->team($r->user(), (string) $r->query('workspace')) : $workspaces->first();

        return response()->view('ai.inbox-settings', [
            'workspaces' => $workspaces, 'workspace' => $workspace, 'teams' => $teams->list($workspace->id), 'members' => $chats->members($workspace),
            'manage' => $teams->manages($r->user(), $workspace), 'alerts' => $teams->settings($r->user()->id), 'vapid' => rescue(fn () => $push->publicKey(), ''), // teams and emails work without it
            'devices' => $this->db()->table('web_push_subscriptions')->where('user_id', $r->user()->id)->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function saveTeam(Request $r, WebChats $chats, ChatTeams $teams, ?string $team = null)
    {
        $workspace = $chats->team($r->user(), (string) $r->query('workspace'));
        abort_unless($teams->manages($r->user(), $workspace), 403);
        $data = $r->validate(['name' => 'required|string|max:60', 'public' => 'nullable|boolean', 'members' => 'nullable|array|max:200', 'members.*' => 'integer']);
        $teams->save($workspace, $team, $data['name'], $r->boolean('public'), $data['members'] ?? [], $chats->members($workspace));

        return redirect()->route('ai.inbox.settings', ['workspace' => $workspace->id])->with('status', $team ? 'Team saved.' : 'Team added.');
    }

    public function deleteTeam(Request $r, string $team, WebChats $chats, ChatTeams $teams)
    {
        $workspace = $chats->team($r->user(), (string) $r->query('workspace'));
        abort_unless($teams->manages($r->user(), $workspace), 403);
        $teams->delete($workspace, $team);

        return redirect()->route('ai.inbox.settings', ['workspace' => $workspace->id])->with('status', 'Team deleted. Its chats now go to everyone.');
    }

    public function saveAlerts(Request $r, ChatTeams $teams)
    {
        $teams->saveSettings($r->user()->id, $r->boolean('email'), $r->boolean('push'));

        return back()->with('status', 'Your alert settings are saved.');
    }

    public function subscribe(Request $r, WebPush $push)
    {
        $push->subscribe($r->user()->id, $r->only('endpoint', 'keys'), $r->userAgent());

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $r, WebPush $push)
    {
        $push->unsubscribe($r->user()->id, (string) $r->validate(['endpoint' => 'required|string|max:1000'])['endpoint']);

        return response()->json(['ok' => true]);
    }

    public function status(Request $r, string $chat, WebChats $chats)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $chats->setStatus($chat, $r->validate(['status' => 'required|in:open,closed'])['status']);

        return $this->back($chat);
    }

    public function destroy(Request $r, string $chat, WebChats $chats)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $chats->forget($chat);

        return redirect()->route('ai.inbox.index', ['workspace' => $chat->workspace_id])->with('status', 'Chat deleted.');
    }

    private function back(object $chat)
    {
        return redirect()->route('ai.inbox.index', ['workspace' => $chat->workspace_id, 'chat' => $chat->id]);
    }

    private function filters(Request $r): array
    {
        $filter = (string) $r->query('filter', 'open');

        return [array_key_exists($filter, self::FILTERS) ? $filter : 'open', trim(mb_substr((string) $r->query('q', ''), 0, 100))];
    }

    private function names(Collection $messages): array
    {
        $ids = $messages->pluck('user_id')->filter()->unique()->all();

        return $ids ? User::on(config('tenancy.database.central_connection'))->whereIn('id', $ids)->pluck('name', 'id')->all() : [];
    }
}
