<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

    /** Whether the platform has a payment account for deposits. */
    public function takesDeposits(): bool
    {
        return (string) config('platform_billing.razorpay.key_id') !== '' && (string) config('platform_billing.razorpay.key_secret') !== '';
    }

    /** @return array{key: string, order_id: string, amount: int, deposit: string} */
    public function startDeposit(User $user, int $amountMinor, int $least = 10000, int $most = 10000000): array
    {
        if ($amountMinor < $least || $amountMinor > $most) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount between '.Money::format($least).' and '.Money::format($most).'.']);
        }
        if ($this->closing($user->id)) {
            throw ValidationException::withMessages(['amount' => 'Deposits are closed after an account closure request.']);
        }
        $key = (string) config('platform_billing.razorpay.key_id');
        $secret = (string) config('platform_billing.razorpay.key_secret');
        if ($key === '' || $secret === '') {
            throw ValidationException::withMessages(['amount' => 'Wallet deposits are unavailable right now.']);
        }
        $id = (string) Str::uuid();
        $response = Http::withBasicAuth($key, $secret)->timeout(10)->post('https://api.razorpay.com/v1/orders', [
            'amount' => $amountMinor, 'currency' => 'INR', 'receipt' => $id,
            'notes' => ['purpose' => 'wallet_deposit'],
        ]);
        if (! $response->successful() || ! is_string($response->json('id'))) {
            throw ValidationException::withMessages(['amount' => 'Payment could not be started. Please try again.']);
        }
        $this->db()->table('wallet_deposits')->insert([
            'id' => $id, 'user_id' => $user->id, 'amount_minor' => $amountMinor,
            'status' => 'pending', 'provider_order_id' => $response->json('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['key' => $key, 'order_id' => $response->json('id'), 'amount' => $amountMinor, 'deposit' => $id];
    }

    /**
     * The buyer's browser says a payment was made. The signature proves it belongs to our order, and the provider itself
     * says what was paid. When it can't be asked right now, the webhook brings the money a little later.
     *
     * @param  array<string, string>  $response
     */
    public function confirmDeposit(string $depositId, array $response): void
    {
        $order = (string) $this->db()->table('wallet_deposits')->where('id', $depositId)->value('provider_order_id');
        $paymentId = (string) ($response['razorpay_payment_id'] ?? '');
        $secret = (string) config('platform_billing.razorpay.key_secret');
        if ($order === '' || $secret === '' || preg_match('/\Apay_[A-Za-z0-9]{1,60}\z/', $paymentId) !== 1
            || ! hash_equals(hash_hmac('sha256', $order.'|'.$paymentId, $secret), (string) ($response['razorpay_signature'] ?? ''))) {
            throw ValidationException::withMessages(['plan' => 'We could not confirm this payment. If money left your account, it reaches your wallet or goes back to you.']);
        }
        $url = 'https://api.razorpay.com/v1/payments/'.$paymentId;
        $http = fn () => Http::withBasicAuth((string) config('platform_billing.razorpay.key_id'), $secret)->connectTimeout(5)->timeout(10);
        $payment = rescue(function () use ($http, $url): ?array {
            $payment = $http()->get($url);
            if ($payment->json('status') === 'authorized') {
                $payment = $http()->post($url.'/capture', ['amount' => $payment->json('amount'), 'currency' => $payment->json('currency')]);
            }

            return $payment->successful() ? $payment->json() : null;
        });
        if (is_array($payment)) {
            $this->creditCapturedPayment($payment);
        }
    }

    public function creditCapturedPayment(array $payment): void
    {
        $orderId = $payment['order_id'] ?? null;
        $paymentId = $payment['id'] ?? null;
        if (! is_string($orderId) || ! is_string($paymentId) || ($payment['currency'] ?? null) !== 'INR'
            || ($payment['status'] ?? null) !== 'captured') {
            return;
        }
        $this->db()->transaction(function () use ($orderId, $paymentId, $payment): void {
            $deposit = $this->db()->table('wallet_deposits')->where('provider_order_id', $orderId)->lockForUpdate()->first();
            if (! $deposit || $deposit->status !== 'pending' || (int) $deposit->amount_minor !== (int) ($payment['amount'] ?? -1)) {
                return;
            }
            $this->open((int) $deposit->user_id);
            $account = $this->db()->table('wallet_accounts')->where('user_id', $deposit->user_id)->lockForUpdate()->first();
            $balance = (int) $account->balance_minor + (int) $deposit->amount_minor;
            $this->db()->table('wallet_accounts')->where('user_id', $deposit->user_id)->update(['balance_minor' => $balance, 'updated_at' => now()]);
            $this->db()->table('wallet_deposits')->where('id', $deposit->id)->update(['status' => 'paid', 'provider_payment_id' => $paymentId, 'updated_at' => now()]);
            $this->db()->table('wallet_ledger')->insert(['user_id' => $deposit->user_id, 'delta_minor' => $deposit->amount_minor,
                'balance_after_minor' => $balance, 'source_type' => 'deposit', 'source_id' => $deposit->id, 'created_at' => now()]);
        });
    }

    /** Money above the security hold, or 0 while an account closure is pending. Read inside a locked transaction. */
    public function spendable(object $lockedAccount): int
    {
        if ($this->closing((int) $lockedAccount->user_id)) {
            return 0;
        }

        return max(0, (int) $lockedAccount->balance_minor - (int) $lockedAccount->security_fee_minor);
    }

    /** Locks the wallet for the rest of the caller's transaction, creating it if needed. */
    public function lock(int $userId): object
    {
        $this->open($userId);

        return $this->db()->table('wallet_accounts')->where('user_id', $userId)->lockForUpdate()->first();
    }

    /**
     * Moves money in (+) or out (-) of a locked wallet with a ledger line. Call inside a transaction after lock().
     * Spending never goes into the security hold. Returns the new balance.
     */
    public function move(object $lockedAccount, int $delta, string $sourceType, string $sourceId): int
    {
        if ($delta < 0 && -$delta > $this->spendable($lockedAccount)) {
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
