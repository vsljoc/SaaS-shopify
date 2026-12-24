<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\PlatformSettingsRepository;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\AiProviderClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PlatformAiController extends Controller
{
    use AiDatabase;

    private function authorizeAdmin(Request $r): void
    {
        abort_unless($r->user()?->isSuperAdmin(), 403);
    }

    private function audit(Request $r, string $action, string $target, array $details = []): void
    {
        $this->db()->table('ai_audits')->insert(['actor_id' => $r->user()->id, 'action' => $action, 'target' => $target, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    public function index(Request $r)
    {
        $this->authorizeAdmin($r);

        return view('platform.ai', [
            'credentials' => $this->db()->table('ai_credentials')->select('id', 'label', 'provider', 'enabled', 'consent', 'knowledge_consent', 'timeout_seconds', 'health')->orderBy('id')->get(),
            'models' => $this->db()->table('ai_models')->orderBy('priority')->get(),
            'overrides' => $this->db()->table('ai_price_overrides as o')->join('users as u', 'u.id', '=', 'o.user_id')->join('ai_models as m', 'm.id', '=', 'o.model_id')->select('o.*', 'u.email', 'm.label')->get(),
            'workspaces' => $this->db()->table('workspaces')->orderBy('name')->get(),
            'audits' => $this->db()->table('ai_audits')->orderByDesc('id')->limit(20)->get(),
            'purchase' => app(PlatformSettingsRepository::class)->read('ai_purchase'),
            'legacy' => ! empty(app(PlatformSettingsRepository::class)->read('editor_ai')['encrypted_api_key']),
        ]);
    }

    public function credential(Request $r, ?int $id = null)
    {
        $this->authorizeAdmin($r);
        $existing = $id ? $this->db()->table('ai_credentials')->where('id', $id)->firstOrFail() : null;
        $validator = Validator::make($r->all(), ['label' => 'required|string|max:100', 'provider' => ['required', Rule::in(['openai', 'anthropic'])], 'api_key' => [$existing ? 'nullable' : 'required', 'string', 'min:20', 'max:1000'], 'enabled' => 'nullable|boolean', 'consent' => 'nullable|boolean', 'knowledge_consent' => 'nullable|boolean', 'timeout_seconds' => 'required|integer|min:5|max:20']);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        } // Never flash a submitted key.
        if ($existing && $existing->provider !== $r->input('provider')) {
            return back()->withErrors(['provider' => 'Create a new credential to change provider.']);
        }
        if ($r->boolean('enabled') && ! $r->boolean('consent')) {
            return back()->withErrors(['consent' => 'Confirm processing consent before enabling this provider.']);
        }
        $data = ['label' => $r->string('label')->toString(), 'provider' => $r->input('provider'), 'enabled' => $r->boolean('enabled'), 'consent' => $r->boolean('consent'), 'knowledge_consent' => $r->boolean('knowledge_consent'), 'timeout_seconds' => (int) $r->input('timeout_seconds'), 'updated_at' => now()];
        if ($r->filled('api_key')) {
            $data += ['secret' => Crypt::encryptString($r->input('api_key')), 'health' => 'untested', 'cooldown_until' => null];
        }
        $this->db()->transaction(function () use ($r, $id, $data) {
            if ($id) {
                $this->db()->table('ai_credentials')->where('id', $id)->update($data);
            } else {
                $id = $this->db()->table('ai_credentials')->insertGetId($data + ['created_at' => now()]);
            }
            $this->audit($r, 'credential.saved', (string) $id, ['enabled' => $data['enabled'], 'key_rotated' => $r->filled('api_key')]);
        });

        return back()->with('status', 'Provider credential saved.');
    }

    public function model(Request $r, ?int $id = null)
    {
        $this->authorizeAdmin($r);
        if ($id) {
            $this->db()->table('ai_models')->where('id', $id)->firstOrFail();
        }
        $data = $r->validate(['credential_id' => 'required|integer', 'label' => 'required|string|max:100', 'model' => ['required', 'string', 'max:100', 'regex:/\A[a-zA-Z0-9._:-]+\z/'], 'enabled' => 'nullable|boolean', 'priority' => 'required|integer|min:1|max:999', 'max_output_tokens' => 'required|integer|min:256|max:4096', 'reasoning_effort' => ['nullable', Rule::in(['none', 'minimal', 'low', 'medium', 'high'])], 'input_rate' => ['required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/'], 'cached_rate' => ['required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/'], 'output_rate' => ['required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/']]);
        $r->validate(['model_group' => 'nullable|in:standard,advanced']);
        $data['model_group'] = $r->input('model_group', 'standard');
        $credential = $this->db()->table('ai_credentials')->where('id', $data['credential_id'])->firstOrFail();
        if ($credential->provider !== 'openai') {
            $data['reasoning_effort'] = null;
        }
        foreach (['input_rate', 'output_rate', 'cached_rate'] as $field) {
            $data[$field] = AiCredits::units($data[$field]);
        }
        $data['enabled'] = $r->boolean('enabled');
        $data['updated_at'] = now();
        $this->db()->transaction(function () use ($r, $id, $data) {
            if ($id) {
                $old = $this->db()->table('ai_models')->where('id', $id)->lockForUpdate()->firstOrFail();
                $this->db()->table('ai_models')->where('id', $id)->update($data + ['version' => $old->version + 1]);
            } else {
                $id = $this->db()->table('ai_models')->insertGetId($data + ['created_at' => now()]);
            }
            $this->audit($r, 'model.saved', (string) $id, $data);
        });

        return back()->with('status', 'Model and credit rates saved. Lower priority numbers run first; up to three enabled routes are attempted.');
    }

    public function override(Request $r)
    {
        $this->authorizeAdmin($r);
        $data = $r->validate(['email' => 'required|email', 'model_id' => 'required|integer', 'input_rate' => ['required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/'], 'cached_rate' => ['required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/'], 'output_rate' => ['required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/']]);
        $user = $this->db()->table('users')->where('email', $data['email'])->firstOrFail();
        $this->db()->table('ai_models')->where('id', $data['model_id'])->firstOrFail();
        $this->db()->transaction(function () use ($r, $user, $data) {
            $this->db()->table('users')->where('id', $user->id)->lockForUpdate()->first();
            $where = ['user_id' => $user->id, 'model_id' => $data['model_id']];
            $old = $this->db()->table('ai_price_overrides')->where($where)->first();
            $rates = [];
            foreach (['input_rate', 'output_rate', 'cached_rate'] as $f) {
                $rates[$f] = AiCredits::units($data[$f]);
            }
            $this->db()->table('ai_price_overrides')->updateOrInsert($where, $rates + ['version' => ($old->version ?? 0) + 1, 'created_at' => $old->created_at ?? now(), 'updated_at' => now()]);
            $this->audit($r, 'price.override', (string) $user->id, $rates + ['model_id' => $data['model_id']]);
        });

        return back()->with('status', 'Individual prices saved for new requests.');
    }

    public function removeOverride(Request $r, int $id)
    {
        $this->authorizeAdmin($r);
        $this->db()->transaction(function () use ($r, $id) {
            $this->db()->table('ai_price_overrides')->where('id', $id)->delete();
            $this->audit($r, 'price.override_removed', (string) $id);
        });

        return back()->with('status', 'Default model pricing restored.');
    }

    public function grant(Request $r, AiCredits $credits)
    {
        $this->authorizeAdmin($r);
        $d = $r->validate(['workspace_id' => 'required|uuid', 'credits' => ['required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/'], 'reference' => 'required|uuid', 'reason' => 'required|string|max:250']);
        $this->db()->table('workspaces')->where('id', $d['workspace_id'])->firstOrFail();
        $credits->grant($d['workspace_id'], AiCredits::units($d['credits']), (int) $r->user()->id, $d['reference'], $d['reason']);

        return back()->with('status', 'Credits added. Repeated submission cannot grant twice.');
    }

    public function purchaseSettings(Request $r, PlatformSettingsRepository $settings)
    {
        $this->authorizeAdmin($r);
        $data = $r->validate(['enabled' => 'nullable|boolean', 'credits_per_rupee' => 'required|integer|min:1|max:100000']);
        $settings->write('ai_purchase', ['enabled' => $r->boolean('enabled'), 'credits_per_rupee' => (int) $data['credits_per_rupee']], $r->user()->id);
        $this->audit($r, 'purchase.settings', 'platform', $data);

        return back()->with('status', 'Credit purchase settings saved.');
    }

    public function importLegacy(Request $r, PlatformSettingsRepository $settings)
    {
        $this->authorizeAdmin($r);
        $this->db()->transaction(function () use ($r, $settings) {
            $record = $this->db()->table('platform_settings')->where('key', 'editor_ai')->lockForUpdate()->first();
            $old = $record ? json_decode($record->value, true) : [];
            if (empty($old['encrypted_api_key']) || ! empty($old['migrated_credential_id'])) {
                return;
            }
            $id = $this->db()->table('ai_credentials')->insertGetId(['label' => 'Imported editor key', 'provider' => 'openai', 'secret' => $old['encrypted_api_key'], 'enabled' => false, 'consent' => (bool) ($old['consent'] ?? false), 'created_at' => now(), 'updated_at' => now()]);
            $this->db()->table('ai_models')->insert(['credential_id' => $id, 'label' => 'Imported editor model', 'model' => $old['model'], 'enabled' => false, 'input_rate' => 0, 'output_rate' => 0, 'cached_rate' => 0, 'created_at' => now(), 'updated_at' => now()]);
            unset($old['encrypted_api_key']);
            $old['enabled'] = false;
            $old['migrated_credential_id'] = $id;
            $settings->write('editor_ai', $old, $r->user()->id);
            $this->audit($r, 'legacy.imported', (string) $id);
        });

        return back()->with('status', 'Legacy key imported disabled. Review model pricing and enable the key and model when ready.');
    }

    public function testModel(Request $r, int $id, AiProviderClient $client)
    {
        $this->authorizeAdmin($r);
        $route = $this->db()->table('ai_models as m')->join('ai_credentials as c', 'c.id', '=', 'm.credential_id')->where('m.id', $id)->where('c.consent', true)->select('m.*', 'c.provider', 'c.secret', 'c.timeout_seconds')->firstOrFail();
        $result = $client->request($route, 'Explain which editor action you support.');
        $health = $result['error'] ?? 'healthy';
        $this->db()->table('ai_credentials')->where('id', $route->credential_id)->update(['health' => $health, 'cooldown_until' => null, 'updated_at' => now()]);
        $this->audit($r, 'model.test', (string) $id, ['status' => $health, 'usage' => $result['usage'] ?? null]);

        return back()->with('status', 'Provider test: '.$health.'. This explicit test uses the provider account, not customer credits.');
    }
}
