<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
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
        $db = $this->db();
        $db->table('wallet_accounts')->insertOrIgnore([
            'user_id' => $user->id, 'currency' => 'INR', 'balance_minor' => 0,
            'security_fee_minor' => 200000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $db->table('wallet_accounts')->where('user_id', $user->id)->first();
    }

    public function startDeposit(User $user, int $amountMinor): array
    {
        if ($amountMinor < 10000 || $amountMinor > 10000000) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount between ₹100 and ₹1,00,000.']);
        }
        if ($this->db()->table('wallet_withdrawals')->where('user_id', $user->id)
            ->where('kind', 'closure')->where('status', '!=', 'rejected')->exists()) {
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
        return ['key' => $key, 'order_id' => $response->json('id'), 'amount' => $amountMinor];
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
            $this->db()->table('wallet_accounts')->insertOrIgnore([
                'user_id' => $deposit->user_id, 'currency' => 'INR', 'balance_minor' => 0,
                'security_fee_minor' => 200000, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $account = $this->db()->table('wallet_accounts')->where('user_id', $deposit->user_id)->lockForUpdate()->first();
            $balance = (int) $account->balance_minor + (int) $deposit->amount_minor;
            $this->db()->table('wallet_accounts')->where('user_id', $deposit->user_id)->update(['balance_minor' => $balance, 'updated_at' => now()]);
            $this->db()->table('wallet_deposits')->where('id', $deposit->id)->update(['status' => 'paid', 'provider_payment_id' => $paymentId, 'updated_at' => now()]);
            $this->db()->table('wallet_ledger')->insert(['user_id' => $deposit->user_id, 'delta_minor' => $deposit->amount_minor,
                'balance_after_minor' => $balance, 'source_type' => 'deposit', 'source_id' => $deposit->id, 'created_at' => now()]);
        });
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
