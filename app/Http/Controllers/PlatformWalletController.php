<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Rupees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PlatformWalletController extends Controller
{
    /** ₹1,00,000 in paise. */
    private const MOST_HELD = 10000000;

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
        $request->merge(['fee' => Rupees::normalize($request->input('fee'))]);
        $data = $request->validate(['fee' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/', static function (string $field, mixed $value, \Closure $fail): void {
            if (is_string($value) && preg_match('/^\d{1,6}(\.\d{1,2})?$/', $value) && Rupees::toMinor($value) > self::MOST_HELD) {
                $fail('At most ₹1,00,000 can be held.');
            }
        }]], ['fee.required' => 'Write the amount, or 0 for no hold.', 'fee.regex' => 'Write an amount in rupees, like 500 or 1,499.50.']);
        $this->db()->table('wallet_accounts')->where('user_id', $userId)->update([
            'security_fee_minor' => Rupees::toMinor($data['fee']), 'updated_at' => now(),
        ]);
        return back()->with('status', 'Hold saved.');
    }

    public function review(Request $request, string $withdrawalId): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $action = $request->validate(['action' => ['required', 'in:approve,reject,paid']])['action'];
        $this->db()->transaction(function () use ($withdrawalId, $action, $request): void {
            $withdrawal = $this->db()->table('wallet_withdrawals')->where('id', $withdrawalId)->lockForUpdate()->first();
            abort_unless($withdrawal, 404);
            if (! ($action === 'paid' ? $withdrawal->status === 'approved' : $withdrawal->status === 'requested')) {
                throw ValidationException::withMessages(['action' => 'Somebody already decided on this payout. This is how it stands now.']);
            }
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
        return back()->with('status', ['approve' => 'Approved. Send the money, then mark it as paid.', 'reject' => 'Refused. The money is back in the wallet.', 'paid' => 'Marked as paid.'][$action]);
    }
}
