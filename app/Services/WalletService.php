<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PlatformGateway;
use App\Models\User;
use App\Payments\GatewayException;
use App\Payments\GatewayResult;
use App\Payments\Gateways;
use App\Payments\PaymentRequest;
use App\Payments\RazorpayGateway;
use App\Services\Billing\PlatformGateways;
use App\Support\Money;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class WalletService
{
    private function db(): \Illuminate\Database\ConnectionInterface
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    public function account(User $user): object
    {
        $this->open((int) $user->id);

        return $this->db()->table('wallet_accounts')->where('user_id', $user->id)->first();
    }

    /** A wallet starts empty and without a hold; the platform owner can hold money back for one person (Payouts). */
    private function open(int $userId): void
    {
        $this->db()->table('wallet_accounts')->insertOrIgnore([
            'user_id' => $userId, 'currency' => 'INR', 'balance_minor' => 0,
            'security_fee_minor' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** After a request to close the account no money comes in or goes out. */
    public function closing(int $userId): bool
    {
        return $this->db()->table('wallet_withdrawals')->where('user_id', $userId)->where('kind', 'closure')->where('status', '!=', 'rejected')->exists();
    }

    private function gateways(): PlatformGateways
    {
        return app(PlatformGateways::class);
    }

    /** Whether the platform has a payment account for deposits. */
    public function takesDeposits(?User $user = null): bool
    {
        return $this->gateways()->for($user ?? auth()->user())->isNotEmpty();
    }

    /** The ways this person can pay, by provider. @return array<string, string> */
    public function waysToPay(User $user): array
    {
        return $this->gateways()->for($user)->map(static fn (PlatformGateway $g): string => Gateways::label($g->provider))->all();
    }

    /**
     * Razorpay opens a window on our page with key and order_id; the others have an address of their own to go to.
     *
     * @return array{deposit: string, amount: int, provider: string, key?: string, order_id?: string, go?: string}
     */
    public function startDeposit(User $user, int $amountMinor, int $least = 10000, int $most = 10000000, ?string $provider = null): array
    {
        if ($amountMinor < $least || $amountMinor > $most) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount between '.Money::format($least).' and '.Money::format($most).'.']);
        }
        if ($this->closing($user->id)) {
            throw ValidationException::withMessages(['amount' => 'Deposits are closed after an account closure request.']);
        }
        $ways = $this->gateways()->for($user);
        $chosen = $provider === null ? $ways->first() : $ways->get($provider);
        if (! $chosen) {
            throw ValidationException::withMessages(['amount' => $ways->isEmpty() ? 'Wallet deposits are unavailable right now.' : 'Choose one of the ways to pay shown.']);
        }
        $id = (string) Str::uuid();
        try {
            $started = PlatformGateways::make($chosen)->start(new PaymentRequest(
                reference: str_replace('-', '', $id), label: (string) config('platform.name').' payment', amountMinor: $amountMinor, email: $user->email, customer: 'user'.$user->id,
            ), [
                'return' => route('payments.back', $id), 'cancel' => route('payments.back', ['deposit' => $id, 'cancelled' => 1]),
                'callback' => $chosen->provider === 'paytm' ? route('payments.paytm', $id) : route('payments.back', $id),
            ]);
        } catch (GatewayException $failure) {
            report($failure);
            throw ValidationException::withMessages(['amount' => 'Payment could not be started. Please try again.']);
        }
        $go = array_filter(['url' => $started['redirect_url'] ?? null, 'form' => $started['form'] ?? null]);
        $this->db()->table('wallet_deposits')->insert([
            'id' => $id, 'user_id' => $user->id, 'amount_minor' => $amountMinor, 'provider' => $chosen->provider, 'mode' => $chosen->is_test_mode ? 'test' : 'live',
            'status' => 'pending', 'provider_order_id' => $started['gateway_order_id'], 'go' => $go === [] ? null : json_encode($go, JSON_UNESCAPED_SLASHES),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $deposit = ['deposit' => $id, 'amount' => $amountMinor, 'provider' => $chosen->provider];

        return $deposit + ($go === [] ? ['key' => (string) $started['client']['key'], 'order_id' => $started['gateway_order_id']] : ['go' => route('payments.go', $id)]);
    }

    /**
     * The buyer's browser says a payment was made. The provider itself says what was paid. When it can't be asked right
     * now, the webhook brings the money a little later.
     *
     * @param  array<string, string>  $response
     * @return ?string what went wrong, in words for the buyer; null when it is paid or still on its way
     */
    public function confirmDeposit(string $depositId, array $response): ?string
    {
        $deposit = $this->db()->table('wallet_deposits')->where('id', $depositId)->first();
        if (! $deposit || $deposit->status !== 'pending') {
            return null;
        }
        $problem = ValidationException::withMessages(['plan' => 'We could not confirm this payment. If money left your account, it reaches your wallet or goes back to you.']);
        try {
            $gateway = $this->gateways()->gateway($deposit->provider);
        } catch (GatewayException) {
            throw $problem;
        }
        if ($gateway instanceof RazorpayGateway && ! $gateway->signed((string) $deposit->provider_order_id, $response)) {
            throw $problem;
        }
        try {
            $result = $gateway->confirm(new PaymentRequest(str_replace('-', '', $depositId), '', (int) $deposit->amount_minor, gatewayOrderId: $deposit->provider_order_id), $response);
        } catch (GatewayException) {
            return null;
        }
        $this->credit($deposit->provider, $result);

        return $result->failed ? ($result->error ?: 'The payment did not go through.') : null;
    }

    /** Puts a payment into the wallet, once, when the provider says it is paid and the amount is the one that was asked for. */
    public function credit(string $provider, GatewayResult $result): void
    {
        if (! $result->paid || ! $result->paymentId || $result->currency !== 'INR') {
            return;
        }
        $this->db()->transaction(function () use ($provider, $result): void {
            $deposit = $this->db()->table('wallet_deposits')->where('provider_order_id', $result->gatewayOrderId)->where('provider', $provider)->lockForUpdate()->first();
            if (! $deposit || $deposit->status !== 'pending' || (int) $deposit->amount_minor !== $result->amountMinor) {
                return;
            }
            $this->open((int) $deposit->user_id);
            $account = $this->db()->table('wallet_accounts')->where('user_id', $deposit->user_id)->lockForUpdate()->first();
            $balance = (int) $account->balance_minor + (int) $deposit->amount_minor;
            $this->db()->table('wallet_accounts')->where('user_id', $deposit->user_id)->update(['balance_minor' => $balance, 'updated_at' => now()]);
            $this->db()->table('wallet_deposits')->where('id', $deposit->id)->update(['status' => 'paid', 'provider_payment_id' => $result->paymentId, 'go' => null, 'updated_at' => now()]);
            $this->db()->table('wallet_ledger')->insert(['user_id' => $deposit->user_id, 'delta_minor' => $deposit->amount_minor,
                'balance_after_minor' => $balance, 'source_type' => 'deposit', 'source_id' => $deposit->id, 'created_at' => now()]);
            $money = \App\Support\Money::format((int) $deposit->amount_minor);
            \App\Services\Push\Alerts::people([(int) $deposit->user_id], 'money', $money.' added to your wallet', 'You have '.\App\Support\Money::format($balance).' now.', \App\Services\Push\Alerts::path('wallet.index'), 'deposit-'.$deposit->id);
            \App\Services\Push\Alerts::platform($money.' paid into a wallet', 'By a customer, with '.ucfirst($provider).'.', \App\Services\Push\Alerts::path('platform.wallet.index'), 'platform-deposit-'.$deposit->id);
        });
    }

    /** Razorpay's own form of a payment, as its webhook sends it. */
    public function creditCapturedPayment(array $payment): void
    {
        if (is_string($payment['order_id'] ?? null) && is_string($payment['id'] ?? null)) {
            $this->credit('razorpay', new GatewayResult($payment['order_id'], ($payment['status'] ?? null) === 'captured', $payment['id'], (int) ($payment['amount'] ?? -1), $payment['currency'] ?? null));
        }
    }

    /** Money above the security hold, or 0 while an account closure is pending. Read inside a locked transaction. */
    public function spendable(object $lockedAccount, int $credit = 0): int
    {
        if ($this->closing((int) $lockedAccount->user_id)) {
            return 0;
        }

        return max(0, (int) $lockedAccount->balance_minor - (int) $lockedAccount->security_fee_minor + max(0, $credit));
    }

    /** Locks the wallet for the rest of the caller's transaction, creating it if needed. */
    public function lock(int $userId): object
    {
        $this->open($userId);

        return $this->db()->table('wallet_accounts')->where('user_id', $userId)->lockForUpdate()->first();
    }

    /**
     * Moves money in (+) or out (-) of a locked wallet with a ledger line. Call inside a transaction after lock().
     * Spending never goes into the security hold, and below zero only as far as $credit, which the platform owner gave
     * this person. Returns the new balance.
     */
    public function move(object $lockedAccount, int $delta, string $sourceType, string $sourceId, int $credit = 0): int
    {
        if ($delta < 0 && -$delta > $this->spendable($lockedAccount, $credit)) {
            throw ValidationException::withMessages(['wallet' => 'Your wallet does not have enough money to spend.']);
        }
        $balance = (int) $lockedAccount->balance_minor + $delta;
        $this->db()->table('wallet_accounts')->where('user_id', $lockedAccount->user_id)->update(['balance_minor' => $balance, 'updated_at' => now()]);
        $this->db()->table('wallet_ledger')->insert(['user_id' => $lockedAccount->user_id, 'delta_minor' => $delta,
            'balance_after_minor' => $balance, 'source_type' => $sourceType, 'source_id' => $sourceId, 'created_at' => now()]);
        $lockedAccount->balance_minor = $balance;

        return $balance;
    }

    public function requestWithdrawal(User $user, int $amountMinor, string $kind, string $payoutDetails): void
    {
        if ($amountMinor < 100 || ! in_array($kind, ['ordinary', 'closure'], true) || trim($payoutDetails) === '') {
            throw ValidationException::withMessages(['amount' => 'Enter a valid withdrawal request.']);
        }
        $this->account($user);
        $this->db()->transaction(function () use ($user, $amountMinor, $kind, $payoutDetails): void {
            $account = $this->db()->table('wallet_accounts')->where('user_id', $user->id)->lockForUpdate()->first();
            $pendingClosure = $this->db()->table('wallet_withdrawals')->where('user_id', $user->id)
                ->where('kind', 'closure')->where('status', '!=', 'rejected')->exists();
            $available = max(0, (int) $account->balance_minor - ($kind === 'closure' ? 0 : (int) $account->security_fee_minor));
            if ($pendingClosure || $amountMinor > $available || ($kind === 'closure' && $amountMinor !== (int) $account->balance_minor)) {
                throw ValidationException::withMessages(['amount' => 'The amount exceeds your available balance.']);
            }
            $id = (string) Str::uuid();
            $balance = (int) $account->balance_minor - $amountMinor;
            $this->db()->table('wallet_accounts')->where('user_id', $user->id)->update(['balance_minor' => $balance, 'updated_at' => now()]);
            $this->db()->table('wallet_withdrawals')->insert(['id' => $id, 'user_id' => $user->id, 'amount_minor' => $amountMinor,
                'kind' => $kind, 'status' => 'requested', 'payout_details_encrypted' => Crypt::encryptString($payoutDetails),
                'created_at' => now(), 'updated_at' => now()]);
            $this->db()->table('wallet_ledger')->insert(['user_id' => $user->id, 'delta_minor' => -$amountMinor,
                'balance_after_minor' => $balance, 'source_type' => 'withdrawal', 'source_id' => $id, 'created_at' => now()]);
        });
    }
}
