<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\WebChats;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The team's inbox for website chats: waiting chats first, reply, assign, hand back to the AI, close. */
class AiInboxController extends Controller
{
    use AiDatabase;

    public const FILTERS = ['waiting' => 'Waiting', 'mine' => 'Mine', 'unassigned' => 'Unassigned', 'ai' => 'With AI', 'open' => 'Open', 'closed' => 'Closed', 'all' => 'All'];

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
            'names' => $this->names($messages), 'members' => $chats->members($workspace), 'bot' => $chat ? $this->db()->table('ai_deployments')->where('id', $chat->deployment_id)->value('name') : null,
            'typing' => $chat && $chats->typing($chat),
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
        $q = $this->db()->table('ai_chats as c')->join('ai_deployments as d', 'd.id', '=', 'c.deployment_id')->where('c.workspace_id', $workspace->id)->select('c.*', 'd.name as bot');
        match ($filter) {
            'waiting' => $q->where('c.status', 'open')->where('c.mode', 'human')->whereNotNull('c.needs_person_at'),
            'mine' => $q->where('c.status', 'open')->where('c.assigned_user_id', $user->id),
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

        return $rows->map(fn ($c) => tap($c, fn ($c) => $c->preview = $last[$c->id] ?? null));
    }

    public function poll(Request $r, string $chat, WebChats $chats)
    {
        $chat = $chats->chatFor($r->user(), $chat);
        $after = (int) ($r->validate(['after' => 'nullable|integer|min:0'])['after'] ?? 0);
        $messages = $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        $workspace = $this->db()->table('workspaces')->where('id', $chat->workspace_id)->first();

        return response()->json([
            'html' => $messages->isEmpty() ? '' : view('ai.inbox._messages', ['messages' => $messages, 'names' => $this->names($messages)])->render(),
            'last' => (int) ($messages->max('id') ?? $after),
            'typing' => $chats->typing($chat),
            'state' => view('ai.inbox._state', ['chat' => $chat, 'members' => $chats->members($workspace)])->render(),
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
