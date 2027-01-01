<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\User;
use App\Services\ToolSwitches;
use App\Services\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Paying for an order in one go. What the wallet has is used first; the rest is paid at a payment gateway, goes into the wallet
 * like any other deposit, and the order is carried out from there. So a payment is never lost: if the order cannot be
 * carried out any more, the money is in the wallet.
 *
 * A payment is reported twice, by the buyer's browser and by the provider's webhook. Whichever comes first finishes the
 * order; the other one finds it finished.
 */
final class PlanCheckout
{
    /** Razorpay takes ₹1 at least, and ₹5,00,000 at most unless it was asked for more. */
    private const LEAST = 100;

    private const MOST = 50000000;

    public function __construct(private readonly WalletBilling $billing, private readonly WalletService $wallet, private readonly ToolSwitches $tools) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** Whether the part the wallet does not have can be paid here. */
    public function takesPayments(): bool
    {
        return $this->wallet->takesDeposits() && $this->tools->on('wallet.deposit');
    }

    /**
     * $shown is the amount on the buyer's page. Nobody pays another one than they saw.
     *
     * @param  array<string, int>  $wanted
     * @return array{invoice: object}|array{pay: array<string, mixed>}
     */
    public function start(User $buyer, object $workspace, string $plan, string $interval, array $wanted, string $reference, int $shown, ?string $provider = null): array
    {
        if ((int) $workspace->owner_id !== (int) $buyer->id) {
            throw ValidationException::withMessages(['plan' => 'Only the owner of the account can change its plan.']);
        }
        if ($done = $this->db()->table('billing_invoices')->where(['reference' => $reference, 'workspace_id' => $workspace->id])->first()) {
            return ['invoice' => $done];
        }
        $quote = $this->agreed($workspace->id, $plan, $interval, $wanted, $shown);
        $account = $this->wallet->account($buyer);
        $short = $quote['due'] - $this->wallet->spendable($account);
        if ($short <= 0) {
            return ['invoice' => $this->billing->buy($buyer, $workspace->id, $quote, $reference)];
        }
        if (! $this->takesPayments()) {
            throw ValidationException::withMessages(['plan' => 'Your wallet needs '.WalletBilling::money($short).' more, and paying here is not possible right now.']);
        }

        return ['pay' => $this->payment($buyer, $workspace->id, $quote, $reference, max(self::LEAST, $short), $provider)];
    }

    /** What is left of a period is counted by the hour: a page that was opened just before the hour still counts. @param array<string, int> $wanted */
    private function agreed(string $workspace, string $plan, string $interval, array $wanted, int $shown): array
    {
        foreach ([0, 1] as $hours) {
            $quote = $this->billing->quote($workspace, $plan, $interval, $wanted, CarbonImmutable::now()->subHours($hours));
            if ($quote['due'] === $shown) {
                return $quote;
            }
        }
        throw ValidationException::withMessages(['changed' => 'The amount changed while this page was open. Look at it again, then pay.']);
    }

    /** @param array<string, mixed> $quote @return array<string, mixed> */
    private function payment(User $buyer, string $workspace, array $quote, string $reference, int $amount, ?string $provider): array
    {
        $row = $this->db()->table('billing_checkouts')->where('id', $reference)->first();
        if ($row && ($row->workspace_id !== $workspace || (int) $row->user_id !== (int) $buyer->id || $row->status !== 'open')) {
            throw ValidationException::withMessages(['plan' => 'Reload the page and try again.']);
        }
        // The same order again, after the payment window was closed: go on with the payment that was started.
        if ($row && json_decode($row->quote, true) == json_decode((string) json_encode($quote), true) && ($pay = json_decode($row->payment, true))['amount'] === $amount && in_array($provider, [null, $pay['provider'] ?? 'razorpay'], true) && $this->fresh($row->deposit_id)) {
            return $pay;
        }
        try {
            $pay = $this->wallet->startDeposit($buyer, $amount, self::LEAST, self::MOST, $provider);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['plan' => $e->getMessage()]);
        }
        $this->db()->table('billing_checkouts')->updateOrInsert(['id' => $reference], [
            'workspace_id' => $workspace, 'user_id' => $buyer->id, 'quote' => json_encode($quote, JSON_UNESCAPED_UNICODE), 'deposit_id' => $pay['deposit'],
            'payment' => json_encode($pay), 'created_at' => $row->created_at ?? now(), 'updated_at' => now(),
        ]);

        return $pay;
    }

    /** A payment page of Paytm or PhonePe closes after a while; then the order needs a new one. */
    private function fresh(string $deposit): bool
    {
        $row = $this->db()->table('wallet_deposits')->where('id', $deposit)->first(['provider', 'created_at', 'status']);

        return $row !== null && $row->status === 'pending' && ($row->provider === 'razorpay' || \Illuminate\Support\Carbon::parse($row->created_at)->gt(now()->subMinutes(12)));
    }

    /** The order that waits for a deposit, if there is one. */
    public function waitingFor(string $deposit): ?object
    {
        return $this->db()->table('billing_checkouts')->where('deposit_id', $deposit)->first();
    }

    /** The buyer comes back from the payment window. @param array<string, string> $response */
    public function paid(User $buyer, string $id, array $response): object
    {
        $row = $this->mine($buyer, $id);
        if ($row->status === 'open') {
            $this->wallet->confirmDeposit($row->deposit_id, $response);
        }

        return $this->status($buyer, $id);
    }

    /** Where the order stands: open, done or failed. Finishes it when the payment has arrived. */
    public function status(User $buyer, string $id): object
    {
        $this->finish($this->mine($buyer, $id)->deposit_id);

        return $this->mine($buyer, $id);
    }

    /** Carries out the order that waited for this deposit, once the money is there. */
    public function finish(string $deposit): void
    {
        $row = $this->db()->table('billing_checkouts')->where('deposit_id', $deposit)->where('status', 'open')->first();
        if (! $row || $this->db()->table('wallet_deposits')->where('id', $deposit)->value('status') !== 'paid') {
            return;
        }
        $buyer = User::on(config('tenancy.database.central_connection'))->findOrFail($row->user_id);
        try {
            $invoice = $this->billing->buy($buyer, $row->workspace_id, json_decode($row->quote, true), $row->id);
            $set = ['status' => 'done', 'invoice_id' => $invoice->id];
        } catch (ValidationException $e) {
            $set = ['status' => 'failed', 'message' => mb_substr('Your payment arrived and is in your wallet, but the order could not be finished: '.$e->getMessage(), 0, 300)];
        }
        $this->db()->table('billing_checkouts')->where('id', $row->id)->where('status', 'open')->update($set + ['updated_at' => now()]);
    }

    /** The provider says that the payment of one of our orders arrived. */
    public function finishOrder(string $providerOrder): void
    {
        $deposit = $this->db()->table('wallet_deposits')->where('provider_order_id', $providerOrder)->value('id');
        if ($deposit !== null) {
            $this->finish($deposit);
        }
    }

    private function mine(User $buyer, string $id): object
    {
        $row = $this->db()->table('billing_checkouts')->where('id', $id)->where('user_id', $buyer->id)->first();
        abort_unless($row !== null, 404);

        return $row;
    }
}
