<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\AiDatabase;
use App\Services\Ai\KnowledgeService;
use App\Services\Ai\WidgetDeployments;
use Illuminate\Http\Request;

class AiDeploymentController extends Controller
{
    use AiDatabase;

    public function index(Request $r, string $assistant, KnowledgeService $knowledge)
    {
        $a = $knowledge->assistant($r->user(), $assistant);

        return response()->view('ai.deployments', ['assistant' => $a, 'deployments' => $this->db()->table('ai_deployments')->where('assistant_id', $assistant)->orderBy('created_at')->get(),
            'bookingPages' => app(\App\Services\Ai\ChatBooking::class)->options($a->workspace_id), 'costs' => app(\App\Services\Ai\ChatCostGuard::class)])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $r, string $assistant, WidgetDeployments $deployments, ?string $deployment = null)
    {
        $data = $r->validate(['name' => 'required|string|max:100', 'origin' => 'required|string|max:255', 'greeting' => 'required|string|max:250', 'theme' => 'required|in:teal,blue,plum', 'position' => 'required|in:left,right', 'daily_limit' => ['required', 'regex:/\A\d{1,4}(?:\.\d{1,6})?\z/'], 'monthly_limit' => ['required', 'regex:/\A\d{1,4}(?:\.\d{1,6})?\z/'], 'enabled' => 'nullable|boolean', 'consent' => 'accepted',
            'ai_replies' => 'nullable|boolean', 'ask_name' => 'nullable|in:off,optional,required', 'ask_email' => 'nullable|in:off,optional,required', 'handover_message' => 'nullable|string|max:500',
            'quick_replies' => 'nullable|array|max:8', 'quick_replies.*.type' => 'required|in:message,link,person,booking', 'quick_replies.*.label' => 'nullable|string|max:40', 'quick_replies.*.value' => 'nullable|string|max:500',
            'hours_enabled' => 'nullable|boolean', 'hours' => 'nullable|array', 'timezone' => 'nullable|string|max:64', 'offline_message' => 'nullable|string|max:500', 'booking' => 'nullable|string|max:40',
            'chat_ai_replies' => 'nullable|integer|min:1|max:'.\App\Services\Ai\ChatCostGuard::MAX_CHAT_REPLIES, 'visitor_hourly_replies' => 'nullable|integer|min:1|max:'.\App\Services\Ai\ChatCostGuard::MAX_HOURLY_REPLIES]);
        $deployments->save($r->user(), $assistant, $data, $deployment);

        return back()->with('status', 'Deployment saved. Existing visitor sessions have been invalidated.');
    }

    public function verify(Request $r, string $assistant, string $deployment, WidgetDeployments $deployments)
    {
        $deployments->verify($r->user(), $assistant, $deployment);

        return back()->with('status', 'Website origin verified. You can now enable visitor chat.');
    }

    public function destroy(Request $r, string $assistant, string $deployment, KnowledgeService $knowledge)
    {
        $a = $knowledge->assistant($r->user(), $assistant);
        $r->validate(['confirm' => 'accepted']);
        $this->db()->transaction(function () use ($a, $deployment) {
            $this->db()->table('workspaces')->where('id', $a->workspace_id)->lockForUpdate()->firstOrFail();
            $this->db()->table('ai_deployments')->where(['id' => $deployment, 'assistant_id' => $a->id])->delete();
        });

        return back()->with('status', 'Deployment removed and sessions revoked. Billing history retained.');
    }
}
