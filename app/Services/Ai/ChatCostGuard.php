<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Mail\ChatBudgetMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Keeps a website chatbot's AI spending in check. A chat that reaches its reply cap, or a visitor who reaches the
 * hourly cap, goes to the team without the visitor noticing. The owner is emailed once a month at 80% of the
 * chatbot's monthly budget and once when it runs out.
 */
final class ChatCostGuard
{
    use AiDatabase;

    public const WARN_AT = 0.8;

    public const MAX_CHAT_REPLIES = 200;

    public const MAX_HOURLY_REPLIES = 200;

    /** A daily-rotating keyed hash of the visitor's address. */
    public static function visitorHash(?string $ip): ?string
    {
        return $ip ? hash_hmac('sha256', $ip.'|'.now()->toDateString(), (string) config('app.key')) : null;
    }

    /** Why the AI should not answer this chat now, or null when it may. */
    public function blocked(object $deployment, object $chat): ?string
    {
        $replies = $this->db()->table('ai_chat_messages')->where(['chat_id' => $chat->id, 'role' => 'ai'])->count();
        if ($replies >= max(1, (int) ($deployment->chat_ai_replies ?? 30))) {
            return 'chat';
        }
        if ($chat->visitor_hash) {
            $hour = $this->db()->table('ai_chat_messages as m')->join('ai_chats as c', 'c.id', '=', 'm.chat_id')
                ->where(['c.deployment_id' => $deployment->id, 'c.visitor_hash' => $chat->visitor_hash, 'm.role' => 'ai'])
                ->where('m.created_at', '>', now()->subHour())->count();
            if ($hour >= max(1, (int) ($deployment->visitor_hourly_replies ?? 20))) {
                return 'visitor';
            }
        }

        return null;
    }

    /** Credits a chatbot used this month (completed requests, plus any still running). */
    public function monthUsed(object $deployment): int
    {
        return (int) $this->db()->table('ai_requests')->where(['deployment_id' => $deployment->id, 'action' => 'chat.visitor'])
            ->where(fn ($q) => $q->where('created_at', '>=', now()->startOfMonth())->orWhereIn('status', ['reserved', 'running']))
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'completed' THEN charged ELSE reserved END), 0) as total")->value('total');
    }

    /** Credits the AI spent on one chat. */
    public function chatUsed(object $chat): int
    {
        // Replies from before chats were recorded on the request are found through the visitor session.
        return (int) $this->db()->table('ai_requests')->where(['action' => 'chat.visitor', 'status' => 'completed'])
            ->where(fn ($q) => $q->where('chat_id', $chat->id)->when($chat->widget_session_id, fn ($q) => $q->orWhere('visitor_session_id', $chat->widget_session_id)))->sum('charged');
    }

    /** After each AI reply: warn the owner once a month at 80%, and once when the next reply would not fit. */
    public function afterReply(string $deploymentId): void
    {
        $d = $this->db()->table('ai_deployments')->where('id', $deploymentId)->first();
        if (! $d || (int) $d->monthly_limit <= 0) {
            return;
        }
        $month = now()->format('Y-m');
        $used = $this->monthUsed($d);
        $limit = (int) $d->monthly_limit;
        $out = $used + AiCredits::units((string) config('ai_widget.request_credits')) > $limit;
        $kind = null;
        // Claim the email with a conditional update, so two replies at once send it only once.
        if ($out && $d->budget_out_for !== $month
            && $this->db()->table('ai_deployments')->where('id', $d->id)->where(fn ($q) => $q->whereNull('budget_out_for')->orWhere('budget_out_for', '!=', $month))
                ->update(['budget_out_for' => $month, 'budget_warned_for' => $month])) {
            $kind = 'out';
        } elseif (! $out && $used >= $limit * self::WARN_AT && $d->budget_warned_for !== $month
            && $this->db()->table('ai_deployments')->where('id', $d->id)->where(fn ($q) => $q->whereNull('budget_warned_for')->orWhere('budget_warned_for', '!=', $month))
                ->update(['budget_warned_for' => $month])) {
            $kind = 'warn';
        }
        if (! $kind) {
            return;
        }
        $owner = User::on(config('tenancy.database.central_connection'))->find($this->db()->table('workspaces')->where('id', $d->workspace_id)->value('owner_id'));
        if ($owner) {
            Mail::to($owner->email)->queue(new ChatBudgetMail($kind, $d->name, AiCredits::display($used), AiCredits::display($limit),
                route('ai.deployments.index', $d->assistant_id)));
        }
    }
}
