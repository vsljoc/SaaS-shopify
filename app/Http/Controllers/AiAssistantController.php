<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\AiCredits;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\AiPlans;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiAssistantController extends Controller
{
    use AiDatabase;

    public function __construct(private AiCredits $credits, private AiPlans $plans) {}

    private function workspace(Request $r): object
    {
        $r->validate(['workspace' => 'nullable|uuid']);

        return $this->credits->workspace($r->user(), $r->input('workspace'));
    }

    private function canManage(Request $r, object $w): bool
    {
        return $r->user()->isSuperAdmin() || (int) $w->owner_id === (int) $r->user()->id || $this->db()->table('workspace_memberships')->where(['workspace_id' => $w->id, 'user_id' => $r->user()->id, 'role' => 'admin'])->exists();
    }

    public function index(Request $r)
    {
        $w = $this->workspace($r);
        $this->plans->sync($w->id);

        return view('ai.assistants', ['workspace' => $w, 'workspaces' => $this->credits->workspaces($r->user()), 'canManage' => $this->canManage($r, $w),
            'used' => $this->db()->table('ai_assistants')->where('workspace_id', $w->id)->where('active', true)->count(),
            // Websites each assistant answers on now.
            'live' => $this->db()->table('ai_deployments')->where('workspace_id', $w->id)->where('enabled', true)->whereNotNull('verified_at')->selectRaw('assistant_id, count(*) as n')->groupBy('assistant_id')->pluck('n', 'assistant_id'),
            'limit' => $this->plans->limit($w->id, 'ai.assistants'), 'assistants' => $this->db()->table('ai_assistants')->where('workspace_id', $w->id)->orderBy('created_at')->paginate(20)->withQueryString()]);
    }

    public function save(Request $r, ?string $id = null)
    {
        $w = $this->workspace($r);
        abort_unless($this->canManage($r, $w), 403);
        $d = $r->validate(['name' => 'required|string|max:100', 'language' => 'required|string|max:60', 'tone' => 'required|in:friendly,professional,concise', 'purpose' => 'required|string|max:2000', 'contact' => 'nullable|string|max:250', 'share_contact' => 'nullable|boolean', 'instructions' => 'nullable|string|max:4000', 'active' => 'nullable|boolean']);
        $this->db()->transaction(function () use ($r, $w, $id, $d) {
            $this->db()->table('workspaces')->where('id', $w->id)->lockForUpdate()->firstOrFail();
            $old = $id ? $this->db()->table('ai_assistants')->where(['id' => $id, 'workspace_id' => $w->id])->firstOrFail() : null;
            $active = $r->boolean('active');
            if ($active && (! $old || ! $old->active)) {
                $count = $this->db()->table('ai_assistants')->whereIn('workspace_id', app(\App\Services\Billing\PlanLimits::class)->group($w->id))->where('active', true)->count();
                if ($count >= $this->plans->limit($w->id, 'ai.assistants')) {
                    throw ValidationException::withMessages(['name' => 'Your plan has no remaining assistant slots. Archive one or upgrade the plan.']);
                }
            }
            // Prevent unlimited inactive resource creation on plans without any assistant entitlement.
            if (! $old && $this->plans->limit($w->id, 'ai.assistants') === 0) {
                throw ValidationException::withMessages(['name' => 'AI assistants are not enabled on your current plan.']);
            }
            $data = $d;
            $data['active'] = $active;
            $data['share_contact'] = $r->boolean('share_contact');
            $data['updated_at'] = now();
            if ($id) {
                $this->db()->table('ai_assistants')->where('id', $id)->update($data);
            } else {
                $this->db()->table('ai_assistants')->insert($data + ['id' => (string) Str::uuid(), 'workspace_id' => $w->id, 'created_by' => $r->user()->id, 'created_at' => now()]);
            }
        });
        $this->plans->sync($w->id);

        return back()->with('status', $id ? 'Assistant saved.' : 'Assistant added. Next, add what it should know.');
    }
}
