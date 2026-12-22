<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class PlatformWalletController extends Controller
{
    private function db(): \Illuminate\Database\ConnectionInterface
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        return view('platform.wallet', [
            'accounts' => $this->db()->table('wallet_accounts')->join('users', 'users.id', '=', 'wallet_accounts.user_id')
                ->select('wallet_accounts.*', 'users.name', 'users.email')->orderBy('users.name')->paginate(30),
            'withdrawals' => $this->db()->table('wallet_withdrawals')->join('users', 'users.id', '=', 'wallet_withdrawals.user_id')
                ->select('wallet_withdrawals.*', 'users.email')->whereIn('wallet_withdrawals.status', ['requested', 'approved'])
                ->orderBy('wallet_withdrawals.created_at')->limit(100)->get()
                ->each(fn ($row) => $row->payout_details = Crypt::decryptString($row->payout_details_encrypted)),
        ]);
    }

    public function fee(Request $request, int $userId): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate(['fee_minor' => ['required', 'integer', 'min:0', 'max:10000000']]);
        $this->db()->table('wallet_accounts')->where('user_id', $userId)->update([
            'security_fee_minor' => $data['fee_minor'], 'updated_at' => now(),
        ]);
        return back()->with('status', 'Security hold updated.');
    }

    public function review(Request $request, string $withdrawalId): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $action = $request->validate(['action' => ['required', 'in:approve,reject,paid']])['action'];
        $this->db()->transaction(function () use ($withdrawalId, $action, $request): void {
            $withdrawal = $this->db()->table('wallet_withdrawals')->where('id', $withdrawalId)->lockForUpdate()->first();
            abort_unless($withdrawal, 404);
            abort_unless(($action === 'paid' && $withdrawal->status === 'approved')
                || (in_array($action, ['approve', 'reject'], true) && $withdrawal->status === 'requested'), 409);
            if ($action === 'reject') {
                $account = $this->db()->table('wallet_accounts')->where('user_id', $withdrawal->user_id)->lockForUpdate()->first();
                $balance = (int) $account->balance_minor + (int) $withdrawal->amount_minor;
                $this->db()->table('wallet_accounts')->where('user_id', $withdrawal->user_id)
                    ->update(['balance_minor' => $balance, 'updated_at' => now()]);
                $this->db()->table('wallet_ledger')->insert(['user_id' => $withdrawal->user_id,
                    'delta_minor' => $withdrawal->amount_minor, 'balance_after_minor' => $balance,
                    'source_type' => 'withdrawal_refund', 'source_id' => $withdrawal->id, 'created_at' => now()]);
            }
            $this->db()->table('wallet_withdrawals')->where('id', $withdrawalId)->update([
                'status' => $action === 'approve' ? 'approved' : ($action === 'reject' ? 'rejected' : 'paid'),
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'updated_at' => now(),
            ]);
        });
        return back()->with('status', 'Withdrawal updated.');
    }
}
