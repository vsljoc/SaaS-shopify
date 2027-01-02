<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AiChatbotRequest;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\Schedule;
use App\Models\Tenant;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\AiPlans;
use App\Services\Ai\KnowledgeService;
use App\Services\Ai\WidgetDeployments;
use App\Services\SiteConnections;
use App\Services\ToolSwitches;
use Illuminate\Http\Request;

class AiDeploymentController extends Controller
{
    use AiDatabase;

    public function index(Request $r, string $assistant, KnowledgeService $knowledge, SiteConnections $connections, AiPlans $plans)
    {
        $a = $knowledge->assistant($r->user(), $assistant);
        $deployments = $this->db()->table('ai_deployments')->where('assistant_id', $assistant)->orderBy('created_at')->get();
        // A colleague may have chosen a site this person does not manage; it stays selectable for that chatbot.
        $sites = (app(ToolSwitches::class)->on('connections') ? $connections->sites($r->user()) : collect())->concat(Tenant::query()->whereIn('id', $deployments->pluck('tenant_id')->filter())->get())->unique('id')->values();

        return response()->view('ai.deployments', ['assistant' => $a, 'deployments' => $deployments, 'sites' => $sites,
            // A site shows one chatbot, so the sites of the others are not offered.
            'taken' => $this->db()->table('ai_deployments')->whereIn('tenant_id', $sites->pluck('id'))->pluck('name', 'tenant_id'),
            'used' => $this->db()->table('ai_deployments')->where('workspace_id', $a->workspace_id)->count(), 'limit' => $plans->limit($a->workspace_id, 'ai.deployments'),
            'schedules' => Schedule::query()->where('workspace_id', $a->workspace_id)->with('user:id,name')->orderByDesc('is_default')->orderBy('name')->get(),
            'bookingPages' => $pages = app(\App\Services\Ai\ChatBooking::class)->options($a->workspace_id),
            // The other way round: booking pages that show a chatbot, by chatbot. Switched-off pages stay in the list of the one they have.
            'shownOn' => BookingPage::query()->where('workspace_id', $a->workspace_id)->whereNotNull('chat_deployment_id')->orderBy('title')->get(['id', 'title', 'slug', 'is_active', 'chat_deployment_id', 'main_domain'])->groupBy('chat_deployment_id'),
            'pagesFree' => $pages->whereNull('chat_deployment_id'),
            'costs' => app(\App\Services\Ai\ChatCostGuard::class)])->header('Cache-Control', 'private, no-store');
    }

    public function save(AiChatbotRequest $r, string $assistant, WidgetDeployments $deployments, ?string $deployment = null)
    {
        $deployments->save($r->user(), $assistant, $r->validated(), $deployment);

        return back()->with('status', 'Chatbot saved. Chats that were open start again.');
    }

    public function verify(Request $r, string $assistant, string $deployment, WidgetDeployments $deployments)
    {
        $deployments->verify($r->user(), $assistant, $deployment);

        return back()->with('status', 'The website is yours. Now switch the chatbot on.');
    }

    public function destroy(Request $r, string $assistant, string $deployment, KnowledgeService $knowledge)
    {
        $a = $knowledge->assistant($r->user(), $assistant);
        $r->validate(['confirm' => 'accepted']);
        $this->db()->transaction(function () use ($a, $deployment) {
            $this->db()->table('workspaces')->where('id', $a->workspace_id)->lockForUpdate()->firstOrFail();
            $this->db()->table('ai_deployments')->where(['id' => $deployment, 'assistant_id' => $a->id])->delete();
        });

        return back()->with('status', 'Chatbot removed. Its costs stay in your credit history.');
    }
}
