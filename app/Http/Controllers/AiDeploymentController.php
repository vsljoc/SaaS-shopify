<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\Schedule;
use App\Models\Tenant;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\KnowledgeService;
use App\Services\Ai\WebChats;
use App\Services\Ai\WidgetDeployments;
use App\Services\Ai\WidgetLook;
use App\Services\SiteConnections;
use App\Services\ToolSwitches;
use Illuminate\Http\Request;

class AiDeploymentController extends Controller
{
    use AiDatabase;

    public function index(Request $r, string $assistant, KnowledgeService $knowledge, SiteConnections $connections)
    {
        $a = $knowledge->assistant($r->user(), $assistant);
        $deployments = $this->db()->table('ai_deployments')->where('assistant_id', $assistant)->orderBy('created_at')->get();
        // A colleague may have chosen a site this person does not manage; it stays selectable for that chatbot.
        $sites = (app(ToolSwitches::class)->on('connections') ? $connections->sites($r->user()) : collect())->concat(Tenant::query()->whereIn('id', $deployments->pluck('tenant_id')->filter())->get())->unique('id')->values();

        return response()->view('ai.deployments', ['assistant' => $a, 'deployments' => $deployments, 'sites' => $sites,
            'schedules' => Schedule::query()->where('workspace_id', $a->workspace_id)->with('user:id,name')->orderByDesc('is_default')->orderBy('name')->get(),
            'bookingPages' => app(\App\Services\Ai\ChatBooking::class)->options($a->workspace_id), 'costs' => app(\App\Services\Ai\ChatCostGuard::class)])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $r, string $assistant, WidgetDeployments $deployments, ?string $deployment = null)
    {
        $data = $r->validate(['name' => 'required|string|max:100', 'site' => 'nullable|uuid', 'origin' => 'nullable|required_without:site|string|max:255', 'greeting' => 'required|string|max:250', 'theme' => 'required|in:'.implode(',', array_keys(WidgetLook::THEMES)),
            'title' => 'nullable|string|max:60', 'subtitle' => 'nullable|string|max:120', 'launcher_label' => 'nullable|string|max:40', 'own_colour' => 'nullable|boolean', 'accent' => ['nullable', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'ask_phone' => 'nullable|in:off,optional,required', 'fields' => 'nullable|array|max:'.WebChats::MAX_FIELDS, 'fields.*.label' => 'nullable|string|max:80', 'fields.*.type' => 'nullable|in:text,choice', 'fields.*.options' => 'nullable|string|max:500', 'fields.*.required' => 'nullable|boolean', 'position' => 'required|in:left,right', 'daily_limit' => ['required', 'regex:/\A\d{1,4}(?:\.\d{1,6})?\z/'], 'monthly_limit' => ['required', 'regex:/\A\d{1,4}(?:\.\d{1,6})?\z/'], 'enabled' => 'nullable|boolean', 'consent' => 'accepted',
            'ai_replies' => 'nullable|boolean', 'ask_name' => 'nullable|in:off,optional,required', 'ask_email' => 'nullable|in:off,optional,required', 'handover_message' => 'nullable|string|max:500',
            'quick_replies' => 'nullable|array|max:8', 'quick_replies.*.type' => 'required|in:message,link,person,booking', 'quick_replies.*.label' => 'nullable|string|max:40', 'quick_replies.*.value' => 'nullable|string|max:500',
            'hours_enabled' => 'nullable|boolean', 'hours' => 'nullable|array', 'hours_schedule' => 'nullable|integer', 'timezone' => 'nullable|string|max:64', 'offline_message' => 'nullable|string|max:500', 'booking' => 'nullable|string|max:40',
            'chat_ai_replies' => 'nullable|integer|min:1|max:'.\App\Services\Ai\ChatCostGuard::MAX_CHAT_REPLIES, 'visitor_hourly_replies' => 'nullable|integer|min:1|max:'.\App\Services\Ai\ChatCostGuard::MAX_HOURLY_REPLIES],
            ['origin.required_without' => 'Choose one of your sites, or enter the address of another website.',
                'consent.accepted' => 'Tick the box that allows visitor questions to be sent to the AI provider.',
                'daily_limit.regex' => 'The daily credits cap must be a number such as 10 or 2.5.', 'monthly_limit.regex' => 'The monthly credits cap must be a number such as 100 or 2.5.',
                'accent.regex' => 'Choose a colour such as #0f766e.'],
            ['site' => 'site', 'origin' => 'website address', 'chat_ai_replies' => 'AI replies per chat', 'visitor_hourly_replies' => 'AI replies per visitor per hour', 'daily_limit' => 'daily credits cap', 'monthly_limit' => 'monthly credits cap',
                'launcher_label' => 'text on the chat button', 'handover_message' => 'message when the chat goes to your team', 'fields' => 'questions', 'fields.*.label' => 'question', 'fields.*.type' => 'question type', 'fields.*.options' => 'choices',
                'quick_replies' => 'quick replies', 'quick_replies.*.type' => 'quick reply type', 'quick_replies.*.label' => 'quick reply label', 'quick_replies.*.value' => 'quick reply message or link']);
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
