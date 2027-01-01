<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\WalletService;
use App\Support\Rupees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class WalletController extends Controller
{
    public function __construct(private readonly WalletService $wallet) {}

    public function balance(Request $request): \Illuminate\Http\JsonResponse
    {
        $account = $this->wallet->account($request->user());
        $closing = \Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'))
            ->table('wallet_withdrawals')->where('user_id', $request->user()->id)
            ->where('kind', 'closure')->where('status', '!=', 'rejected')->exists();
        return response()->json(['available_minor' => $closing ? 0 : max(0, (int) $account->balance_minor - (int) $account->security_fee_minor),
            'currency' => 'INR'])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): View
    {
        $account = $this->wallet->account($request->user());
        $db = \Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'));
        return view('common.wallet', [
            'account' => $account, 'closing' => $this->wallet->closing($request->user()->id), 'takesDeposits' => $this->wallet->takesDeposits(), 'ways' => $this->wallet->waysToPay($request->user()),
            'deposits' => $db->table('wallet_deposits')->where('user_id', $request->user()->id)->latest()->limit(20)->get(),
            'withdrawals' => $db->table('wallet_withdrawals')->where('user_id', $request->user()->id)->latest()->limit(20)->get(),
        ]);
    }

    public function deposit(Request $request): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/'], 'provider' => ['nullable', 'in:'.implode(',', array_keys(\App\Payments\Gateways::PROVIDERS))]]);
        $checkout = $this->wallet->startDeposit($request->user(), Rupees::toMinor($data['amount']), provider: $data['provider'] ?? null);
        if (isset($checkout['go'])) {
            return redirect()->to($checkout['go']);
        }

        return back()->with('wallet_checkout', $checkout);
    }

    public function withdraw(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'kind' => ['required', 'in:ordinary,closure'],
            'payout_details' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $this->wallet->requestWithdrawal($request->user(), Rupees::toMinor($data['amount']),
            $data['kind'], $data['payout_details']);
        return back()->with('status', 'Withdrawal requested. Funds are reserved until an administrator reviews it.');
    }
}
