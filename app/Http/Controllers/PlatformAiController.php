<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\PlatformSettingsRepository;
use App\Services\Accounts;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\AiProviderClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

class PlatformAiController extends Controller
{
    use AiDatabase;

    /** What the list of changes calls each entry. */
    public const AUDIT = [
        'credential.saved' => 'Key saved', 'model.saved' => 'Model and prices saved', 'model.test' => 'Model tested',
        'price.override' => 'Price for one person saved', 'price.override_removed' => 'Price for one person removed',
        'purchase.settings' => 'Buying credits changed', 'legacy.imported' => 'Old editor key brought over',
    ];

    private const RATE = ['required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/'];

    private const RATE_WORDS = 'Write a price from 0 to 9999999, with at most six decimals.';

    /** The state of a key in plain words. */
    public static function healthWords(string $health): string
    {
        return match (true) {
            $health === 'healthy' => 'Working',
            $health === 'untested' => 'Not tested yet',
            $health === 'credential_error' => 'Key refused',
            $health === 'connection_error' => 'Not reachable',
            $health === 'http_404' => 'Model not found',
            $health === 'http_429' => 'Too many requests',
            str_starts_with($health, 'http_') => 'Provider error '.substr($health, 5),
            default => 'Answer not usable',
        };
    }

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
            'workspaces' => app(Accounts::class)->named($this->db()->table('workspaces')->whereNull('merged_into')->get()),
            'audits' => $this->db()->table('ai_audits as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->select('a.*', 'u.name')->orderByDesc('a.id')->limit(20)->get(),
            'purchase' => app(PlatformSettingsRepository::class)->read('ai_purchase'),
            'legacy' => ! empty(app(PlatformSettingsRepository::class)->read('editor_ai')['encrypted_api_key']),
        ]);
    }

    public function credential(Request $r, ?int $id = null)
    {
        $this->authorizeAdmin($r);
        $existing = $id ? $this->db()->table('ai_credentials')->where('id', $id)->firstOrFail() : null;
        // The key is on the list of fields that are never flashed (bootstrap/app.php).
        $r->validate([
            'label' => 'required|string|max:100',
            'provider' => ['required', Rule::in($existing ? [$existing->provider] : ['openai', 'anthropic'])],
            'api_key' => [$existing ? 'nullable' : 'required', 'string', 'min:20', 'max:1000'],
            'enabled' => 'nullable|boolean', 'consent' => 'nullable|boolean|accepted_if:enabled,1,true', 'knowledge_consent' => 'nullable|boolean',
            'timeout_seconds' => 'required|integer|min:5|max:20',
        ], [
            'label.required' => 'Give the key a name.', 'provider.in' => $existing ? 'The provider of a key can’t change. Add a new key instead.' : 'Choose OpenAI or Anthropic.',
            'api_key.required' => 'Paste the key.', 'api_key.min' => 'A key has at least 20 characters. Copy it again.',
            'consent.accepted_if' => 'Allow this first. Without it the key can’t be switched on.', 'timeout_seconds.*' => 'From 5 to 20 seconds.',
        ]);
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

        return back()->with('status', 'Key saved.');
    }

    public function model(Request $r, ?int $id = null)
    {
        $this->authorizeAdmin($r);
        if ($id) {
            $this->db()->table('ai_models')->where('id', $id)->firstOrFail();
        }
        $data = $r->validate([
            'credential_id' => ['bail', 'required', 'integer', Rule::exists($this->db()->getName().'.ai_credentials', 'id')], 'label' => 'required|string|max:100',
            'model' => ['required', 'string', 'max:100', 'regex:/\A[a-zA-Z0-9._:-]+\z/'], 'model_group' => 'nullable|in:standard,advanced', 'enabled' => 'nullable|boolean',
            'priority' => 'required|integer|min:1|max:999', 'max_output_tokens' => 'required|integer|min:256|max:4096',
            'reasoning_effort' => ['nullable', Rule::in(['none', 'minimal', 'low', 'medium', 'high'])],
            'input_rate' => self::RATE, 'cached_rate' => self::RATE, 'output_rate' => self::RATE,
        ], [
            'credential_id.*' => 'Choose one of your keys.', 'label.required' => 'Give the model a name.', 'model.required' => 'Copy the model ID from your provider.',
            'model.regex' => 'Only letters, numbers, dots, colons, hyphens and underscores.', 'priority.*' => 'From 1 to 999.', 'max_output_tokens.*' => 'From 256 to 4096 tokens.',
            'input_rate.*' => self::RATE_WORDS, 'cached_rate.*' => self::RATE_WORDS, 'output_rate.*' => self::RATE_WORDS,
        ]);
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

        return back()->with('status', 'Model saved. New prices count from the next request.');
    }

    public function override(Request $r)
    {
        $this->authorizeAdmin($r);
        $find = fn (mixed $email) => is_string($email) ? $this->db()->table('users')->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first() : null;
        $data = $r->validate([
            'email' => ['bail', 'required', 'email', static function (string $field, mixed $value, \Closure $fail) use ($find): void {
                if ($find($value) === null) {
                    $fail('Nobody has an account with this email address.');
                }
            }],
            'model_id' => ['bail', 'required', 'integer', Rule::exists($this->db()->getName().'.ai_models', 'id')],
            'input_rate' => self::RATE, 'cached_rate' => self::RATE, 'output_rate' => self::RATE,
        ], [
            'email.required' => 'Write the email address they sign in with.', 'email.email' => 'Write a full email address, like name@example.com.', 'model_id.*' => 'Choose one of your models.',
            'input_rate.*' => self::RATE_WORDS, 'cached_rate.*' => self::RATE_WORDS, 'output_rate.*' => self::RATE_WORDS,
        ]);
        $user = $find($data['email']);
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

        return back()->with('status', 'Price saved. It counts from their next request.');
    }

    public function removeOverride(Request $r, int $id)
    {
        $this->authorizeAdmin($r);
        $this->db()->transaction(function () use ($r, $id) {
            $this->db()->table('ai_price_overrides')->where('id', $id)->delete();
            $this->audit($r, 'price.override_removed', (string) $id);
        });

        return back()->with('status', 'Price removed. The normal price counts again.');
    }

    public function grant(Request $r, AiCredits $credits)
    {
        $this->authorizeAdmin($r);
        $d = $r->validate([
            'workspace_id' => ['bail', 'required', 'uuid', Rule::exists($this->db()->getName().'.workspaces', 'id')],
            'credits' => ['bail', 'required', 'regex:/\A\d{1,7}(?:\.\d{1,6})?\z/', 'gt:0'], 'reference' => 'required|uuid', 'reason' => 'required|string|max:250',
        ], ['workspace_id.*' => 'Choose who gets the credits.', 'credits.*' => 'Write more than 0 and at most 9999999 credits, with at most six decimals.', 'reason.required' => 'Write why, so you can look it up later.']);
        $credits->grant($d['workspace_id'], AiCredits::units($d['credits']), (int) $r->user()->id, $d['reference'], $d['reason']);

        return back()->with('status', 'Credits given.');
    }

    public function purchaseSettings(Request $r, PlatformSettingsRepository $settings)
    {
        $this->authorizeAdmin($r);
        $data = $r->validate(['enabled' => 'nullable|boolean', 'credits_per_rupee' => 'required|integer|min:1|max:100000'], ['credits_per_rupee.*' => 'Write a whole number from 1 to 100000.']);
        if ($r->boolean('enabled') && ($why = app(\App\Services\Billing\PlanCosts::class)->creditSale((int) $data['credits_per_rupee']))) {
            throw ValidationException::withMessages(['credits_per_rupee' => $why]);
        }
        $settings->write('ai_purchase', ['enabled' => $r->boolean('enabled'), 'credits_per_rupee' => (int) $data['credits_per_rupee']], $r->user()->id);
        $this->audit($r, 'purchase.settings', 'platform', $data);

        return back()->with('status', $r->boolean('enabled') ? 'Saved. Customers can buy credits.' : 'Saved. Customers can’t buy credits.');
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

        return back()->with('status', 'The key is here and still off. Check the prices of its model, then switch both on.');
    }

    public function testModel(Request $r, int $id, AiProviderClient $client)
    {
        $this->authorizeAdmin($r);
        $route = $this->db()->table('ai_models as m')->join('ai_credentials as c', 'c.id', '=', 'm.credential_id')->where('m.id', $id)->where('c.consent', true)->select('m.*', 'c.provider', 'c.secret', 'c.timeout_seconds')->firstOrFail();
        $result = $client->request($route, 'Explain which editor action you support.');
        $health = $result['error'] ?? 'healthy';
        $this->db()->table('ai_credentials')->where('id', $route->credential_id)->update(['health' => $health, 'cooldown_until' => null, 'updated_at' => now()]);
        $this->audit($r, 'model.test', (string) $id, ['status' => $health, 'usage' => $result['usage'] ?? null]);

        return $health === 'healthy'
            ? back()->with('status', 'It works. '.$route->label.' answered the sample question.')
            : back()->withErrors(['test' => 'The test of '.$route->label.' failed: '.mb_strtolower(self::healthWords($health)).'. Check the key and the model ID.']);
    }
}
