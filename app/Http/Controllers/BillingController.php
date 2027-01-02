<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Ai\AiCredits;
use App\Services\Billing\Addons;
use App\Services\Billing\UsageMeter;
use App\Services\Billing\WalletBilling;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One place for a workspace's plan, what it includes and uses, the wallet that pays for it, AI credits and
 * every charge. Members see the plan and usage; only the owner sees the wallet and changes the plan
 * (BillingCheckoutController).
 */
final class BillingController extends Controller
{
    /** Wallet ledger lines in plain words. */
    public const LEDGER = [
        'deposit' => 'Money added', 'withdrawal' => 'Withdrawal', 'ai_purchase' => 'AI credits bought',
        'plan' => 'Plan payment', 'addon' => 'Add-ons', 'plan_credit' => 'Unused plan time returned',
        'parcel_fee' => 'Fee for a parcel', 'parcel_fee_back' => 'Parcel fee returned',
        'parcel_ship' => 'Delivery of a parcel', 'parcel_ship_back' => 'Delivery not used, returned', 'parcel_hold' => 'Held for a return', 'parcel_hold_back' => 'Held for a return, released',
        'parcel_correction' => 'Correction for a parcel', 'parcel_cash' => 'Cash on delivery received',
    ];

    public function __construct(private readonly AiCredits $credits, private readonly WalletBilling $billing, private readonly UsageMeter $usage, private readonly WalletService $wallet, private readonly Addons $addons) {}

    private function db(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    private function workspace(Request $r): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);

        return $this->credits->workspace($r->user(), $r->input('workspace'));
    }

    public function index(Request $r): \Illuminate\Http\Response
    {
        $workspace = $this->workspace($r);
        $owner = (int) $workspace->owner_id === (int) $r->user()->id;
        $sub = $this->billing->current($workspace->id);
        $plan = $sub ? $this->db()->table('billing_plans')->where('id', $sub->plan_id)->first() : null;
        $account = $owner ? $this->wallet->account($r->user()) : null;
        $spendable = $account ? ($this->db()->table('wallet_withdrawals')->where('user_id', $r->user()->id)->where('kind', 'closure')->where('status', '!=', 'rejected')->exists()
            ? 0 : max(0, (int) $account->balance_minor - (int) $account->security_fee_minor)) : 0;
        $ai = $this->credits->account($workspace->id);

        return response()->view('billing.index', [
            'workspace' => $workspace, 'owner' => $owner,
            'sub' => $sub, 'plan' => $plan, 'addons' => $sub ? $this->addons->held($workspace->id) : collect(), 'next' => $sub ? $this->billing->nextPrice($sub) : null,
            'usage' => $this->usage->rows($workspace->id, $sub?->plan_id),
            'account' => $account, 'spendable' => $spendable,
            'ai' => ['available' => AiCredits::display((int) $ai->balance - (int) $ai->reserved), 'reserved' => AiCredits::display((int) $ai->reserved)],
            'invoices' => $this->db()->table('billing_invoices as i')->join('billing_plans as p', 'p.id', '=', 'i.plan_id')->whereIn('i.workspace_id', $this->db()->table('workspaces')->where('id', $workspace->id)->orWhere('merged_into', $workspace->id)->pluck('id'))
                ->orderByDesc('i.created_at')->limit(24)->get(['i.*', 'p.name as plan_name']),
            'ledger' => $owner ? $this->db()->table('wallet_ledger')->where('user_id', $r->user()->id)->orderByDesc('id')->limit(30)->get() : collect(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function addon(Request $r, string $id): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $on = $r->boolean('auto_renew');
        $held = $this->billing->setAddonRenew($r->user(), $workspace, $id, $on);
        abort_unless($held !== null, 404);

        return redirect()->route('billing.index', ['workspace' => $workspace->id])->with('status', $held->name.($on ? ' renews with your plan.' : ' stays until '.\Illuminate\Support\Carbon::parse($held->period_ends_at)->toFormattedDateString().' and ends then.'));
    }

    public function renewal(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $on = $r->boolean('auto_renew');
        $this->billing->setAutoRenew($r->user(), $workspace, $on);

        return redirect()->route('billing.index', ['workspace' => $workspace->id])->with('status', $on ? 'Your plan renews from your wallet at the end of each period.' : 'Your plan ends at the end of this period.');
    }

    public function invoice(Request $r, string $id): \Illuminate\Http\Response
    {
        $invoice = $this->db()->table('billing_invoices')->where('id', $id)->first();
        abort_unless($invoice, 404);
        $workspace = $this->credits->workspace($r->user(), $invoice->workspace_id);
        abort_unless((int) $workspace->owner_id === (int) $r->user()->id || $r->user()->isSuperAdmin(), 404);

        return response()->view('billing.invoice', [
            'invoice' => $invoice, 'workspace' => $workspace,
            'plan' => $this->db()->table('billing_plans')->where('id', $invoice->plan_id)->first(),
            'payer' => $this->db()->table('users')->where('id', $invoice->payer_user_id)->first(['name', 'email']),
        ])->header('Cache-Control', 'no-store, private');
    }
}
