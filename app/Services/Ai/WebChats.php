<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;
use App\Jobs\AnswerWebChat;
use App\Jobs\SendWebPush;
use App\Mail\WebChatAlertMail;
use App\Models\User;
use App\Services\ToolSwitches;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Saved website chats: the visitor writes, the AI answers in the queue, and a person can take over.
 * `mode` says who replies next (ai or human), `status` whether the chat is open or closed.
 */
class WebChats
{
    use AiDatabase;

    public const TYPING_SECONDS = 120;

    public const ALERT_GAP_MINUTES = 3;

    public const HISTORY = 8;

    public const DEFAULT_HANDOVER = 'Thanks! A member of our team will reply here as soon as they can.';

    /** Instead of a handover while the platform owner has the chat inbox switched off. */
    public const NO_PERSON = 'Sorry, I cannot help with that in this chat. Please contact us directly.';

    /** While other visitors are being answered, a reply waits this long, this many times. */
    public const BUSY_SECONDS = 6;

    public const BUSY_TRIES = 15;

    public const MAX_FIELDS = 5;

    public const CLOSED = 'This chat was closed. Write again any time to open it.';

    public const BACK_TO_AI = 'You are chatting with our AI assistant again.';

    public const ASK = ['off' => 'Do not ask', 'optional' => 'Optional', 'required' => 'Required'];

    public const QUICK_TYPES = ['message' => 'Sends a message', 'link' => 'Opens a page', 'person' => 'Asks for a person', 'booking' => 'Opens the booking page'];

    public function __construct(private WidgetDeployments $deployments, private ChatTeams $teams, private ChatBooking $booking, private ChatCostGuard $costs, private ToolSwitches $tools) {}

    public static function defaultQuickReplies(): array
    {
        return [
            ['type' => 'message', 'label' => 'I have a question', 'value' => 'I have a question'],
            ['type' => 'person', 'label' => 'Talk to a person', 'value' => ''],
        ];
    }

    public static function quickReplies(object $d): array
    {
        $list = is_string($d->quick_replies ?? null) ? json_decode($d->quick_replies, true) : null;

        return is_array($list) ? $list : self::defaultQuickReplies();
    }

    /** A visitor asking for a person in their own words. Checked before any AI is used. */
    public static function wantsPerson(string $text): bool
    {
        $who = '(a |an |the |some |)(real |actual |live |)(person|human|someone|somebody|agent|representative|operator|staff|team)';

        // "Customer service" alone or asked for is a person; "customer service hours?" is a question the AI can answer.
        return (bool) preg_match('/\b(talk|speak|chat|connect me)\s+(to|with)\s+'.$who.'\b|\b(real|live|actual)\s+(person|human|agent)\b|\bhuman\s+(please|agent|support)\b'
            .'|\A\W*customer\s+(service|support)(\s+(please|now))?\W*\z|\b(talk|speak|chat|connect me|transfer me|put me through|need|want|get me)\b.{0,20}\bcustomer\s+(service|support)\b(?!\s+(hours?|times?|number|phone|email|address))/iu', $text);
    }

    // ---- Visitor side -------------------------------------------------------------------------

    public function start(string $deployment, string $origin, ?string $page, ?string $ip = null): array
    {
        $d = $this->deployments->available($deployment, $origin);
        $session = $this->deployments->openSession($d);
        $token = Str::random(48);
        $id = (string) Str::uuid();
        $this->db()->table('ai_chats')->insert([
            'id' => $id, 'deployment_id' => $d->id, 'workspace_id' => $d->workspace_id, 'widget_session_id' => $session,
            'token_hash' => hash('sha256', $token), 'origin' => $d->origin, 'page_url' => $this->page($page, $d->origin),
            'mode' => 'ai', 'status' => 'open', 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            'visitor_hash' => ChatCostGuard::visitorHash($ip),
        ]);

        return ['token' => $token];
    }

    /** The chat behind a visitor's secret, only while its deployment is live for the chat's website. */
    public function open(string $deployment, string $token): array
    {
        abort_unless(strlen($token) === 48, 401);
        $chat = $this->db()->table('ai_chats')->where('deployment_id', $deployment)->where('token_hash', hash('sha256', $token))->first();
        abort_unless($chat, 401);

        return [$this->deployments->available($deployment, $chat->origin), $chat];
    }

    public function state(object $d, object $chat, int $after): array
    {
        $rows = $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        $names = $this->firstNames($rows->pluck('user_id')->filter()->unique()->all());

        $assistant = $rows->contains('role', 'ai') ? (string) $this->db()->table('ai_assistants')->where('id', $d->assistant_id)->value('name') : '';

        return [
            'messages' => $rows->map(fn ($m) => [
                'id' => (int) $m->id,
                'role' => $m->role,
                'text' => $m->body,
                // The AI goes by its own name, and always says that it is an AI.
                'author' => match ($m->role) {
                    'agent' => $names[$m->user_id] ?? 'Team',
                    'ai' => $assistant === '' ? 'AI assistant' : (preg_match('/\b(ai|assistant|bot)\b/i', $assistant) ? $assistant : $assistant.' · AI assistant'),
                    default => null,
                },
                'action' => $m->action ?? null,
                'sources' => array_map(fn ($c) => ['title' => (string) ($c['title'] ?? ''), 'quote' => (string) ($c['quote'] ?? '')], json_decode($m->citations ?? '[]', true) ?: []),
            ])->all(),
            'typing' => $typing = $this->typing($chat),
            // What the AI wrote so far; the finished message takes its place.
            'draft' => $typing ? Cache::get(self::draftKey($chat->id)) : null,
            'mode' => $chat->mode,
            'status' => $chat->status,
            'details' => $this->details($d, $chat),
            // Teams to choose from when asking for a person, and the hours while the team is away.
            'teams' => $chat->mode === 'ai' && $this->hasPeople() ? $this->teams->public($chat->workspace_id) : [],
            'person' => $chat->mode === 'ai' && $this->hasPeople(),
            'away' => ($h = BusinessHours::for($d))->open() || ! $this->hasPeople() ? null : $h->summary(),
            'booking' => $this->booking->target($d) !== null,
        ];
    }

    private static function draftKey(string $chat): string
    {
        return 'chat.draft.'.$chat;
    }

    /** People can only answer while the chat inbox is on (Platform → Sidebar & tools). */
    public function hasPeople(): bool
    {
        return $this->tools->on('inbox');
    }

    public function typing(object $chat): bool
    {
        // Older than two minutes counts as off, in case a worker stopped.
        return $chat->mode === 'ai' && $chat->status === 'open' && $chat->ai_typing_at && now()->subSeconds(self::TYPING_SECONDS)->lt($chat->ai_typing_at);
    }

    /** Asked once, after the first visitor message. Required fields block further messages. */
    public function details(object $d, object $chat): array
    {
        $fields = array_filter(['name' => $d->ask_name ?? 'optional', 'email' => $d->ask_email ?? 'optional', 'phone' => $d->ask_phone ?? 'off'], fn ($v) => $v !== 'off')
            + array_map(fn ($f) => $f['required'] ? 'required' : 'optional', self::fields($d));
        $written = $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('role', 'visitor')->exists();
        $needed = $fields && $written && ! $chat->details_at;

        return ['fields' => $fields, 'needed' => (bool) $needed, 'blocking' => $needed && in_array('required', $fields, true)];
    }

    /** The owner's own questions in the contact form: key => label, type, options, required. */
    public static function fields(object $d): array
    {
        $list = is_string($d->fields ?? null) ? json_decode($d->fields, true) : null;

        return is_array($list) ? $list : [];
    }

    public function send(object $d, object $chat, string $text, string $clientId): void
    {
        $text = trim(str_replace("\0", '', $text));
        abort_if($text === '', 422);
        $after = $this->db()->transaction(function () use ($d, $chat, $text, $clientId) {
            $chat = $this->db()->table('ai_chats')->where('id', $chat->id)->lockForUpdate()->firstOrFail();
            if ($this->db()->table('ai_chat_messages')->where(['chat_id' => $chat->id, 'client_id' => $clientId])->exists()) {
                return [];
            }
            abort_if($this->details($d, $chat)['blocking'], 422);
            $id = $this->db()->table('ai_chat_messages')->insertGetId(['chat_id' => $chat->id, 'role' => 'visitor', 'body' => $text, 'client_id' => $clientId, 'created_at' => now()]);
            $values = ['last_visitor_at' => now(), 'last_message_at' => now(), 'updated_at' => now(), 'status' => 'open', 'closed_at' => null];
            // A long chat keeps its visitor session alive; the AI's own per-session limits still apply.
            $this->db()->table('ai_widget_sessions')->where('id', $chat->widget_session_id)->update(['expires_at' => now()->addMinutes(config('ai_widget.session_minutes'))]);
            $after = [];
            if ($chat->mode !== 'ai' && ! $this->hasPeople()) {
                // Handed over before the inbox was switched off: the AI takes the chat back, or nobody would answer.
                $chat->mode = $values['mode'] = 'ai';
                $values += ['needs_person_at' => null, 'handover_sent_at' => null];
            }
            if ($chat->mode === 'ai') {
                if (! $d->ai_replies || self::wantsPerson($text) || $this->costs->blocked($d, $chat)) {
                    // A chat or visitor over its AI reply cap goes to the team like any other handover.
                    $after = $this->handover($d, $chat, $values);
                } elseif (ChatBooking::wantsBooking($text) && $this->booking->target($d)) {
                    // A wish to book gets the booking button straight away, without spending AI credits.
                    $this->booking->offer($chat->id);
                } else {
                    $values['ai_typing_at'] = now();
                    AnswerWebChat::dispatch($id)->afterCommit();
                }
                // The first question of a chat, and later ones at most once in a while. A handover rings by itself.
                if ($after === [] && Cache::add('push.question.'.$chat->id, 1, self::ALERT_GAP_MINUTES * 60)) {
                    $after = [fn () => \App\Services\Push\Alerts::account($chat->workspace_id, 'questions', ($chat->visitor_name ?: 'A visitor').' asks your chatbot'.($d->name ? ' · '.$d->name : ''), $text,
                        $this->hasPeople() ? \App\Services\Push\Alerts::path('ai.inbox.index', ['workspace' => $chat->workspace_id, 'chat' => $chat->id]) : '/dashboard', 'chat-'.$chat->id)];
                }
            } else {
                $this->offlineNote($d, $chat, $values);
                if ($chat->status === 'closed') {
                    // Writing in a closed chat puts it back in "Waiting", or nobody would notice.
                    $values['needs_person_at'] = now();
                }
                if (! $chat->alerted_at || now()->subMinutes(self::ALERT_GAP_MINUTES)->gte($chat->alerted_at)) {
                    $values['alerted_at'] = now();
                    $after = [fn () => $this->alert($chat, 'message', $text)];
                }
            }
            $this->db()->table('ai_chats')->where('id', $chat->id)->update($values);

            return $after;
        });
        foreach ($after as $run) {
            $run();
        }
    }

    public function askForPerson(object $d, object $chat, ?string $team = null): void
    {
        abort_unless($this->hasPeople(), 404);
        if ($team !== null && ! in_array($team, array_column($this->teams->public($chat->workspace_id), 'id'), true)) {
            abort(422);
        }
        $after = $this->db()->transaction(function () use ($d, $chat, $team) {
            $chat = $this->db()->table('ai_chats')->where('id', $chat->id)->lockForUpdate()->firstOrFail();
            if ($chat->mode !== 'ai') {
                return [];
            }
            $values = ['status' => 'open', 'closed_at' => null, 'updated_at' => now()];
            if ($team !== null) {
                $values['team_id'] = $team;
                $chat->team_id = $team;
            }
            $after = $this->handover($d, $chat, $values);
            $this->db()->table('ai_chats')->where('id', $chat->id)->update($values);

            return $after;
        });
        foreach ($after as $run) {
            $run();
        }
    }

    public function saveDetails(object $d, object $chat, array $input): void
    {
        $kinds = ['name' => ['min:1', 'max:120'], 'email' => ['email:rfc', 'max:190'], 'phone' => ['regex:/^[0-9+()\-.\s]{6,40}$/']];
        $rules = [];
        foreach (['name' => $d->ask_name, 'email' => $d->ask_email, 'phone' => $d->ask_phone ?? 'off'] as $field => $ask) {
            if ($ask !== 'off') {
                $rules[$field] = [$ask === 'required' ? 'required' : 'nullable', 'string', ...$kinds[$field]];
            }
        }
        $own = self::fields($d);
        // "Skip" sends nothing at all, which is fine unless something is required.
        foreach ($own as $key => $field) {
            $rules[$key] = [$field['required'] ? 'required' : 'nullable', 'string', 'max:500', ...($field['type'] === 'choice' ? [Rule::in($field['options'])] : [])];
        }
        $data = validator($input, $rules)->validate();
        $answers = [];
        foreach ($own as $key => $field) {
            $value = trim(strip_tags((string) ($data[$key] ?? '')));
            if ($value !== '') {
                $answers[$field['label']] = $value;
            }
        }
        $this->db()->table('ai_chats')->where('id', $chat->id)->update([
            'visitor_name' => isset($data['name']) ? trim(strip_tags($data['name'])) ?: null : $chat->visitor_name,
            'visitor_email' => isset($data['email']) ? mb_strtolower(trim($data['email'])) : $chat->visitor_email,
            'visitor_phone' => isset($data['phone']) ? trim($data['phone']) : ($chat->visitor_phone ?? null),
            'visitor_fields' => $answers ? json_encode($answers, JSON_UNESCAPED_UNICODE) : ($chat->visitor_fields ?? null),
            'details_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function forget(object $chat): void
    {
        $this->db()->transaction(function () use ($chat) {
            $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->delete();
            $this->db()->table('ai_chats')->where('id', $chat->id)->delete();
        });
    }

    // ---- The AI, from the queue ---------------------------------------------------------------

    public function answer(int $messageId, ChatPlayground $engine, int $waits = 0): void
    {
        $message = $this->db()->table('ai_chat_messages')->where('id', $messageId)->first();
        $chat = $message ? $this->db()->table('ai_chats')->where('id', $message->chat_id)->first() : null;
        if (! $chat || $chat->mode !== 'ai' || $chat->status !== 'open') {
            return;
        }
        // Three quick messages get one reply: the job of the newest one answers them all.
        if ($this->newerVisitorMessage($chat->id, $messageId)) {
            return;
        }
        $lastReply = (int) $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('role', '!=', 'visitor')->where('id', '<', $messageId)->max('id');
        $question = mb_substr($this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('role', 'visitor')->where('id', '>', $lastReply)->where('id', '<=', $messageId)->orderBy('id')->pluck('body')->implode("\n"), -2000);
        $history = $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('id', '<=', $lastReply)->orderByDesc('id')->limit(self::HISTORY)->get()->reverse()
            ->map(fn ($m) => ['role' => $m->role === 'visitor' ? 'visitor' : 'business', 'text' => mb_substr($m->body, 0, 1000)])->values()->all();

        $answer = null;
        $d = null;
        try {
            $d = $this->deployments->available($chat->deployment_id, $chat->origin);
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'studio-chat-message:'.$messageId)->toString();
            $answer = $engine->visitorAnswer($this->visitorContext($d, $chat), $question, $key, $history, static fn (string $text) => Cache::put(self::draftKey($chat->id), $text, 60));
        } catch (ChatBusy) {
            // Other visitors are being answered right now. This one waits a moment and keeps seeing "is writing".
            if ($waits < self::BUSY_TRIES) {
                $this->db()->table('ai_chats')->where('id', $chat->id)->where('mode', 'ai')->update(['ai_typing_at' => now()]);
                AnswerWebChat::dispatch($messageId, $waits + 1)->delay(now()->addSeconds(self::BUSY_SECONDS));

                return;
            }
        } catch (\Throwable $error) {
            // Any AI problem becomes a normal handover. A visitor never sees a technical message.
            if (! $error instanceof HttpExceptionInterface && ! $error instanceof ValidationException) {
                report($error);
            }
        }

        Cache::forget(self::draftKey($chat->id));
        $after = $this->db()->transaction(function () use ($chat, $messageId, $answer, $d) {
            $chat = $this->db()->table('ai_chats')->where('id', $chat->id)->lockForUpdate()->first();
            // A person took over, the chat was closed, or a newer message will be answered instead.
            if (! $chat || $chat->mode !== 'ai' || $chat->status !== 'open' || $this->newerVisitorMessage($chat->id, $messageId)) {
                return [];
            }
            $values = ['ai_typing_at' => null, 'updated_at' => now()];
            if (($answer['kind'] ?? null) === 'booking' && $d && $this->booking->target($d)) {
                // Asked to book in words the quick check does not know, such as another language.
                $this->booking->offer($chat->id);
                $values['last_message_at'] = now();
                $after = [fn () => rescue(fn () => $this->costs->afterReply($chat->deployment_id))];
            } elseif (! ($answer['answered'] ?? false)) {
                $d ??= $this->db()->table('ai_deployments')->where('id', $chat->deployment_id)->first();
                $after = $this->handover($d, $chat, $values);
            } else {
                $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chat->id, 'role' => 'ai', 'body' => $answer['answer'], 'citations' => json_encode(array_map(fn ($c) => ['title' => $c['title'], 'quote' => $c['quote']], $answer['citations'] ?? [])), 'created_at' => now()]);
                $values['last_message_at'] = now();
                $after = [fn () => rescue(fn () => $this->costs->afterReply($chat->deployment_id))];
            }
            $this->db()->table('ai_chats')->where('id', $chat->id)->update($values);

            return $after;
        });
        foreach ($after as $run) {
            $run();
        }
    }

    /** The reply job crashed or ran out of time: the chat goes to the team, so the visitor is never left waiting. */
    public function recover(int $messageId): void
    {
        $chatId = $this->db()->table('ai_chat_messages')->where('id', $messageId)->value('chat_id');
        if (! $chatId) {
            return;
        }
        $after = $this->db()->transaction(function () use ($chatId, $messageId) {
            $chat = $this->db()->table('ai_chats')->where('id', $chatId)->lockForUpdate()->first();
            $answered = $chat && $this->db()->table('ai_chat_messages')->where('chat_id', $chatId)->where('id', '>', $messageId)->exists();
            if (! $chat || $chat->mode !== 'ai' || $chat->status !== 'open' || $answered) {
                // Answered already, or a newer message has its own job.
                return [];
            }
            $values = ['updated_at' => now()];
            $after = $this->handover($this->db()->table('ai_deployments')->where('id', $chat->deployment_id)->first(), $chat, $values);
            $this->db()->table('ai_chats')->where('id', $chatId)->update($values);

            return $after;
        });
        foreach ($after as $run) {
            $run();
        }
    }

    private function newerVisitorMessage(string $chat, int $id): bool
    {
        return $this->db()->table('ai_chat_messages')->where('chat_id', $chat)->where('role', 'visitor')->where('id', '>', $id)->exists();
    }

    private function visitorContext(object $d, object $chat): VisitorChatContext
    {
        $find = fn ($id) => $id ? $this->db()->table('ai_widget_sessions')->where(['id' => $id, 'deployment_id' => $d->id, 'deployment_version' => $d->version])->where('expires_at', '>', now())->first() : null;
        $session = $find($chat->widget_session_id);
        if (! $session) {
            // Saving the deployment ends visitor sessions; a saved chat on the same website carries on.
            $id = $this->deployments->openSession($d);
            $this->db()->table('ai_chats')->where('id', $chat->id)->update(['widget_session_id' => $id]);
            $session = $find($id);
        }

        return new VisitorChatContext($d, $session, $this->deployments, $chat->id);
    }

    /** Call inside a transaction holding the chat. Adds to $values and returns what to run after commit. */
    private function handover(?object $d, object $chat, array &$values): array
    {
        if (! $this->hasPeople()) {
            $contact = $d ? $this->db()->table('ai_assistants')->where(['id' => $d->assistant_id, 'share_contact' => true])->value('contact') : null;
            $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chat->id, 'role' => 'system', 'body' => self::NO_PERSON.($contact ? ' '.$contact : ''), 'created_at' => now()]);
            $values = array_replace($values, ['ai_typing_at' => null, 'last_message_at' => now()]);

            return [];
        }
        $values['mode'] = 'human';
        $values['ai_typing_at'] = null;
        if (! $chat->handover_sent_at) {
            // One handover message, not one per visitor message. Outside business hours it says when the team is back.
            $hours = $d ? BusinessHours::for($d) : null;
            if ($hours && ! $hours->open()) {
                $this->offlineNote($d, $chat, $values);
            } else {
                $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chat->id, 'role' => 'system', 'body' => ($d?->handover_message ?: self::DEFAULT_HANDOVER), 'created_at' => now()]);
            }
            $values['handover_sent_at'] = now();
            $values['last_message_at'] = now();
        }
        if ($chat->needs_person_at) {
            return [];
        }
        $values['needs_person_at'] = now();
        $values['alerted_at'] = now();
        $preview = (string) $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('role', 'visitor')->orderByDesc('id')->value('body');

        return [fn () => $this->alert($chat, 'person', $preview)];
    }

    /** Outside business hours, tell the visitor when the team is back: at most once every few hours per chat. */
    private function offlineNote(object $d, object $chat, array &$values): void
    {
        $hours = BusinessHours::for($d);
        if ($hours->open() || ($chat->offline_sent_at && now()->subHours(BusinessHours::OFFLINE_GAP_HOURS)->lt($chat->offline_sent_at))) {
            return;
        }
        $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chat->id, 'role' => 'system', 'body' => mb_substr($hours->offlineMessage($d->offline_message ?? null), 0, 700), 'created_at' => now()]);
        $values['offline_sent_at'] = now();
        $values['last_message_at'] = now();
    }

    // ---- Team side ----------------------------------------------------------------------------

    /** Workspace owner and members answer chats. Platform staff are not given visitors' chats. */
    public function team(User $user, string $workspace): object
    {
        $w = $this->db()->table('workspaces')->where('id', $workspace)->first();
        abort_unless($w && ((int) $w->owner_id === (int) $user->id || $this->db()->table('workspace_memberships')->where(['workspace_id' => $w->id, 'user_id' => $user->id])->exists()), 404);

        return $w;
    }

    public function teamWorkspaces(User $user)
    {
        return $this->db()->table('workspaces')->whereNull('merged_into')->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('id', $this->db()->table('workspace_memberships')->select('workspace_id')->where('user_id', $user->id)))->orderBy('name')->get();
    }

    public function members(object $workspace)
    {
        $ids = $this->db()->table('workspace_memberships')->where('workspace_id', $workspace->id)->pluck('user_id')->push($workspace->owner_id)->unique();

        return User::on(config('tenancy.database.central_connection'))->whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'email']);
    }

    public function chatFor(User $user, string $id): object
    {
        $chat = $this->db()->table('ai_chats')->where('id', $id)->first();
        abort_unless($chat, 404);
        $this->team($user, $chat->workspace_id);

        return $chat;
    }

    public function reply(User $user, object $chat, string $text): void
    {
        $text = trim(str_replace("\0", '', $text));
        abort_if($text === '', 422);
        $this->db()->transaction(function () use ($user, $chat, $text) {
            $chat = $this->db()->table('ai_chats')->where('id', $chat->id)->lockForUpdate()->firstOrFail();
            $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chat->id, 'role' => 'agent', 'user_id' => $user->id, 'body' => $text, 'created_at' => now()]);
            // The first person who replies gets the chat, and the AI stops.
            $this->db()->table('ai_chats')->where('id', $chat->id)->update([
                'mode' => 'human', 'status' => 'open', 'closed_at' => null, 'ai_typing_at' => null, 'needs_person_at' => null,
                'assigned_user_id' => $chat->assigned_user_id ?? $user->id, 'last_message_at' => now(), 'last_agent_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function setMode(User $user, object $chat, string $mode): void
    {
        $this->db()->transaction(function () use ($user, $chat, $mode) {
            $chat = $this->db()->table('ai_chats')->where('id', $chat->id)->lockForUpdate()->firstOrFail();
            if ($chat->mode === $mode) {
                return;
            }
            if ($mode === 'ai') {
                $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chat->id, 'role' => 'system', 'body' => self::BACK_TO_AI, 'created_at' => now()]);
                $values = ['mode' => 'ai', 'needs_person_at' => null, 'handover_sent_at' => null, 'last_message_at' => now()];
            } else {
                $values = ['mode' => 'human', 'ai_typing_at' => null, 'assigned_user_id' => $chat->assigned_user_id ?? $user->id];
            }
            $this->db()->table('ai_chats')->where('id', $chat->id)->update($values + ['updated_at' => now()]);
        });
    }

    public function assign(object $chat, ?int $userId): void
    {
        if ($userId !== null) {
            $workspace = $this->db()->table('workspaces')->where('id', $chat->workspace_id)->firstOrFail();
            abort_unless($this->members($workspace)->contains('id', $userId), 422);
        }
        $this->db()->table('ai_chats')->where('id', $chat->id)->update(['assigned_user_id' => $userId, 'updated_at' => now()]);
    }

    public function assignTeam(object $chat, ?string $teamId): void
    {
        abort_if($teamId !== null && ! $this->db()->table('ai_chat_teams')->where(['id' => $teamId, 'workspace_id' => $chat->workspace_id])->exists(), 422);
        $this->db()->table('ai_chats')->where('id', $chat->id)->update(['team_id' => $teamId, 'updated_at' => now()]);
    }

    public function setStatus(object $chat, string $status): void
    {
        $this->db()->transaction(function () use ($chat, $status) {
            $chat = $this->db()->table('ai_chats')->where('id', $chat->id)->lockForUpdate()->firstOrFail();
            if ($chat->status === $status) {
                return;
            }
            if ($status === 'closed') {
                $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chat->id, 'role' => 'system', 'body' => self::CLOSED, 'created_at' => now()]);
                $values = ['status' => 'closed', 'closed_at' => now(), 'ai_typing_at' => null, 'needs_person_at' => null];
            } else {
                // Opened again with the visitor's last message unanswered: it waits for a person.
                $last = $this->db()->table('ai_chat_messages')->where('chat_id', $chat->id)->where('role', '!=', 'system')->orderByDesc('id')->value('role');
                $values = ['status' => 'open', 'closed_at' => null] + ($chat->mode === 'human' && $last === 'visitor' ? ['needs_person_at' => now()] : []);
            }
            $this->db()->table('ai_chats')->where('id', $chat->id)->update($values + ['updated_at' => now()]);
        });
    }

    public function prune(): int
    {
        $this->db()->table('ai_chat_viewers')->where('seen_at', '<', now()->subDay())->delete();
        $this->db()->table('ai_chat_handoffs')->where('expires_at', '<', now()->subDay())->delete();
        $ids = $this->db()->table('ai_chats')->where('last_message_at', '<', now()->subDays(config('ai_widget.chat_retention_days')))->limit(1000)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }
        $this->db()->table('ai_chat_messages')->whereIn('chat_id', $ids)->delete();

        return $this->db()->table('ai_chats')->whereIn('id', $ids)->delete();
    }

    // ---- Helpers ------------------------------------------------------------------------------

    /** Alerts go to the assigned person, else to everyone on the workspace team. */
    private function alert(object $chat, string $kind, string $preview): void
    {
        // An alert problem is logged; it must never undo or fail the chat itself.
        try {
            $this->sendAlert($chat, $kind, $preview);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    private function sendAlert(object $chat, string $kind, string $preview): void
    {
        $chat = $this->db()->table('ai_chats')->where('id', $chat->id)->first();
        if (! $chat) {
            return;
        }
        $workspace = $this->db()->table('workspaces')->where('id', $chat->workspace_id)->first();
        $members = $workspace ? $this->members($workspace) : collect();
        $to = $this->teams->recipients($chat, $members);
        $deployment = (string) $this->db()->table('ai_deployments')->where('id', $chat->deployment_id)->value('name');
        $who = $chat->visitor_name ?: ($chat->visitor_email ?: 'A visitor');
        $link = route('ai.inbox.index', ['workspace' => $chat->workspace_id, 'chat' => $chat->id]);
        $team = $chat->team_id ? $this->db()->table('ai_chat_teams')->where('id', $chat->team_id)->value('name') : null;
        foreach ($to as $user) {
            $wants = $this->teams->settings((int) $user->id);
            if ($wants['email']) {
                Mail::to($user->email)->queue(new WebChatAlertMail($kind, $deployment, $who, mb_substr($preview, 0, 300), $link));
            }
            if ($wants['push']) {
                SendWebPush::dispatch((int) $user->id, [
                    'title' => ($kind === 'person' ? $who.' wants a person' : $who.' wrote').($team ? ' · '.$team : ''),
                    'body' => mb_substr($preview, 0, 180), 'url' => $link, 'tag' => 'chat-'.$chat->id,
                ]);
            }
        }
    }

    private function firstNames(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return User::on(config('tenancy.database.central_connection'))->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($n) => Str::before(trim((string) $n), ' ') ?: 'Team')->all();
    }

    /** Only the page path on the chat's own website, never its query string. */
    private function page(?string $page, string $origin): ?string
    {
        $parts = $page ? parse_url($page) : null;
        if (! $parts || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $url = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (! hash_equals($origin, $url)) {
            return null;
        }

        return mb_substr($url.($parts['path'] ?? '/'), 0, 500);
    }
}
