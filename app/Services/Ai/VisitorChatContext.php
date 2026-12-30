<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\User;

final class VisitorChatContext
{
    use AiDatabase;

    public function __construct(public readonly object $deployment, public readonly object $session, private WidgetDeployments $deployments, public readonly ?string $chatId = null) {}

    public function owner(): User
    {
        $workspace = $this->db()->table('workspaces')->where('id', $this->deployment->workspace_id)->firstOrFail();

        return User::on(config('tenancy.database.central_connection'))->findOrFail($workspace->owner_id);
    }

    public function check(string $assistant, string $audience): void
    {
        abort_unless($assistant === $this->deployment->assistant_id && $audience === 'public', 403);
        $d = $this->deployments->available($this->deployment->id, $this->deployment->origin);
        abort_unless($d->version === $this->session->deployment_version && $this->db()->table('ai_widget_sessions')->where('id', $this->session->id)->where('expires_at', '>', now())->exists(), 401);
    }

    public function reserve(object $account, int $actor, string $key, string $hash, int $maximum): object
    {
        return $this->db()->transaction(function () use ($account, $actor, $key, $hash, $maximum) {
            $this->db()->table('workspaces')->where('id', $this->deployment->workspace_id)->lockForUpdate()->firstOrFail();
            $this->check($this->deployment->assistant_id, 'public');
            $old = $this->db()->table('ai_requests')->where(['account_id' => $account->id, 'user_id' => $actor, 'idempotency_key' => $key])->first();
            if (! $old) {
                abort_if($maximum > AiCredits::units(config('ai_widget.request_credits')), 429);
                $requests = $this->db()->table('ai_requests')->where('account_id', $account->id)->where('action', 'chat.visitor');
                $session = (clone $requests)->where('visitor_session_id', $this->session->id);
                $deployment = (clone $requests)->where('deployment_id', $this->deployment->id);
                // A saved chat has its own cap in the chatbot's settings; it must not stop earlier because of this one.
                $questions = max((int) config('ai_widget.session_questions'), $this->chatId ? (int) ($this->deployment->chat_ai_replies ?? 30) + 10 : 0);
                abort_if((clone $session)->count() >= $questions, 429);
                foreach ([[$session, 5], [$deployment, 30], [$requests, 60]] as [$query, $rpm]) {
                    throw_if((clone $query)->where('created_at', '>', now()->subMinute())->count() >= $rpm, new ChatBusy);
                }
                throw_if((clone $session)->whereIn('status', ['reserved', 'running'])->exists() || (clone $requests)->whereIn('status', ['reserved', 'running'])->count() >= config('ai_widget.concurrent_requests'), new ChatBusy);
                foreach ([[$deployment, $this->deployment->daily_limit, $this->deployment->monthly_limit], [$requests, AiCredits::units(config('ai_widget.workspace_daily_credits')), AiCredits::units(config('ai_widget.workspace_monthly_credits'))]] as [$query, $daily, $monthly]) {
                    foreach ([[now()->startOfDay(), $daily], [now()->startOfMonth(), $monthly]] as [$start, $limit]) {
                        $used = (clone $query)->where(fn ($q) => $q->where('created_at', '>=', $start)->orWhereIn('status', ['reserved', 'running']))->selectRaw("COALESCE(SUM(CASE WHEN status = 'completed' THEN charged ELSE reserved END), 0) as total")->value('total');
                        abort_if((int) $used + $maximum > (int) $limit, 429);
                    }
                }
            }
            $request = app(AiCredits::class)->reserve($account, $actor, null, $key, $hash, $maximum, 'chat.visitor');
            abort_unless($request->action === 'chat.visitor' && hash_equals($request->payload_hash, $hash), 409);
            $this->db()->table('ai_requests')->where('id', $request->id)->update(['deployment_id' => $this->deployment->id, 'visitor_session_id' => $this->session->id] + ($this->chatId ? ['chat_id' => $this->chatId] : []));

            return $request;
        });
    }
}
