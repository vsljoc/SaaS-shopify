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

    public function index(Request $request): View
    {
        $account = $this->wallet->account($request->user());
        $db = \Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'));
        return view('common.wallet', [
            'account' => $account,
            'deposits' => $db->table('wallet_deposits')->where('user_id', $request->user()->id)->latest()->limit(20)->get(),
            'withdrawals' => $db->table('wallet_withdrawals')->where('user_id', $request->user()->id)->latest()->limit(20)->get(),
        ]);
    }

    public function deposit(Request $request): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/']]);
        $checkout = $this->wallet->startDeposit($request->user(), Rupees::toMinor($data['amount']));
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
