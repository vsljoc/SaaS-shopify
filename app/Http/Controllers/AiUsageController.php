<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\PlatformSettingsRepository;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiDatabase;
use App\Services\Ai\AiPlans;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiUsageController extends Controller
{
    use AiDatabase;

    public function __construct(private AiCredits $credits) {}

    private function context(Request $r): array
    {
        $r->validate(['workspace' => 'nullable|uuid']);
        $workspace = $this->credits->workspace($r->user(), $r->input('workspace'));
        app(AiPlans::class)->sync($workspace->id);
        $account = $this->credits->account($workspace->id);
        $this->credits->expire($account->id);

        return [$workspace, $this->credits->account($workspace->id)];
    }

    public function balance(Request $r)
    {
        [$w, $a] = $this->context($r);

        return response()->json(['workspace_id' => $w->id, 'workspace' => $w->name,
            'available' => AiCredits::display((int) $a->balance - (int) $a->reserved),
            'reserved' => AiCredits::display((int) $a->reserved), 'updated_at' => now()->toIso8601String(),
            'history_url' => route('ai.usage', ['workspace' => $w->id]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $r, PlatformSettingsRepository $settings)
    {
        [$workspace, $account] = $this->context($r);
        $r->validate(['status' => 'nullable|in:completed,failed,running,reserved', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $manager = $r->user()->isSuperAdmin() || (int) $workspace->owner_id === (int) $r->user()->id;
        $query = $this->db()->table('ai_requests as r')->join('users as u', 'u.id', '=', 'r.user_id')->where('r.account_id', $account->id)->select('r.*', 'u.name as actor_name');
        if (! $manager) {
            $query->where('r.user_id', $r->user()->id);
        }
        if ($r->filled('status')) {
            $query->where('r.status', $r->input('status'));
        }
        if ($r->filled('from')) {
            $query->whereDate('r.created_at', '>=', $r->input('from'));
        }
        if ($r->filled('to')) {
            $query->whereDate('r.created_at', '<=', $r->input('to'));
        }
        if ($r->boolean('export')) {
            $rows = $query->orderByDesc('r.created_at')->limit(5000)->get();

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Time ('.config('app.timezone').')', 'Actor', 'Action', 'Site', 'Assistant ID', 'Deployment ID', 'Model', 'Status', 'Input tokens', 'Cached tokens', 'Output tokens', 'Credits charged', 'Request ID'], ',', '"', '');
                foreach ($rows as $row) {
                    $cells = [$row->created_at, ($row->action === 'chat.visitor' ? 'Website visitor' : $row->actor_name), $row->action, $row->site_id, $row->assistant_id, $row->deployment_id, $row->model, $row->status, $row->input_tokens, $row->cached_tokens, $row->output_tokens, AiCredits::display((int) $row->charged), $row->id];
                    $cells = array_map(static fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v, $cells);
                    fputcsv($out, $cells, ',', '"', '');
                }
                fclose($out);
            }, 'ai-usage.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }

        return response()->view('ai.usage', ['workspace' => $workspace, 'account' => $account,
            'workspaces' => $this->credits->workspaces($r->user()), 'manager' => $manager,
            'requests' => $query->orderByDesc('r.created_at')->paginate(25, ['*'], 'requests_page')->withQueryString(),
            'ledger' => $manager ? $this->db()->table('ai_ledger')->where('account_id', $account->id)->orderByDesc('id')->paginate(25, ['*'], 'ledger_page')->withQueryString() : collect(),
            'purchase' => $settings->read('ai_purchase'),
            'spendable' => (int) $workspace->owner_id === (int) $r->user()->id ? app(WalletService::class)->spendable(app(WalletService::class)->account($r->user())) : 0,
            'grants' => $this->db()->table('ai_credit_grants')->where('account_id', $account->id)->where('remaining', '>', 0)->orderBy('expires_at')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function purchase(Request $r, PlatformSettingsRepository $settings, WalletService $wallet)
    {
        [$workspace, $account] = $this->context($r);
        abort_unless((int) $workspace->owner_id === (int) $r->user()->id, 403);
        $data = $r->validate(['rupees' => 'required|integer|min:1|max:100000', 'reference' => 'required|uuid', 'expected_rate' => 'required|integer|min:1|max:100000', 'confirm' => 'accepted']);
        $wallet->account($r->user());
        $this->db()->transaction(function () use ($r, $settings, $data, $account) {
            // Same wallet lock as withdrawals/closure; pending withdrawals already reduce wallet balance.
            $w = $this->db()->table('wallet_accounts')->where('user_id', $r->user()->id)->lockForUpdate()->firstOrFail();
            $a = $this->db()->table('ai_accounts')->where('id', $account->id)->lockForUpdate()->firstOrFail();
            $old = $this->db()->table('wallet_ledger')->where(['source_type' => 'ai_purchase', 'source_id' => $data['reference']])->first();
            if ($old) {
                $entry = $this->db()->table('ai_ledger')->where(['account_id' => $a->id, 'kind' => 'purchase', 'reference' => $data['reference']])->first();
                abort_unless($entry && (int) $old->user_id === (int) $r->user()->id && -(int) $old->delta_minor === (int) $data['rupees'] * 100, 409);

                return;
            }
            $price = $settings->read('ai_purchase');
            if (empty($price['enabled']) || (int) ($price['credits_per_rupee'] ?? 0) !== (int) $data['expected_rate']) {
                throw ValidationException::withMessages(['purchase' => 'Purchases are unavailable or pricing changed. Reload and review the current price.']);
            }
            if ($this->db()->table('wallet_withdrawals')->where('user_id', $r->user()->id)->where('kind', 'closure')->where('status', '!=', 'rejected')->exists()) {
                throw ValidationException::withMessages(['purchase' => 'Wallet closure is pending.']);
            }
            $paise = (int) $data['rupees'] * 100;
            if ($paise > (int) $w->balance_minor - (int) $w->security_fee_minor) {
                throw ValidationException::withMessages(['purchase' => 'Insufficient spendable wallet balance above the security hold.']);
            }
            $units = (int) $data['rupees'] * (int) $price['credits_per_rupee'] * 1000000;
            $balance = (int) $w->balance_minor - $paise;
            $this->db()->table('wallet_accounts')->where('user_id', $r->user()->id)->update(['balance_minor' => $balance, 'updated_at' => now()]);
            $this->db()->table('wallet_ledger')->insert(['user_id' => $r->user()->id, 'delta_minor' => -$paise, 'balance_after_minor' => $balance, 'source_type' => 'ai_purchase', 'source_id' => $data['reference'], 'created_at' => now()]);
            $this->db()->table('ai_accounts')->where('id', $a->id)->update(['balance' => (int) $a->balance + $units, 'updated_at' => now()]);
            $this->db()->table('ai_credit_grants')->insert(['id' => (string) Str::uuid(), 'account_id' => $a->id, 'kind' => 'purchase', 'source' => 'purchase:'.$data['reference'], 'remaining' => $units, 'created_at' => now(), 'updated_at' => now()]);
            $this->db()->table('ai_ledger')->insert(['account_id' => $a->id, 'actor_id' => $r->user()->id, 'kind' => 'purchase', 'reference' => $data['reference'], 'delta' => $units, 'balance_after' => (int) $a->balance + $units, 'reason' => 'INR '.$data['rupees'].' at '.$price['credits_per_rupee'].' credits per INR', 'created_at' => now()]);
        });

        return back()->with('status', 'AI credits purchased from your wallet.');
    }
}
