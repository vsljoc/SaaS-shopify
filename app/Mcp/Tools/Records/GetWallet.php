<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Records;

use App\Mcp\Tools\AccountTool;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** The key's own person only, whatever is asked. Reads the tables itself: opening the wallet screen creates a wallet. */
#[IsReadOnly]
final class GetWallet extends AccountTool
{
    private const PER_PAGE = 25;

    protected const SCOPES = ['wallet:read'];

    protected const SWITCH = 'wallet';

    protected string $name = 'get_wallet';

    protected string $title = 'Wallet';

    protected string $description = 'The person\'s wallet: balance, what can be spent, withdrawals being handled and the history, 25 lines at a time. Read only: money cannot be added, spent or paid out here.';

    public function __construct(private readonly WalletService $wallet) {}

    public function schema(JsonSchema $schema): array
    {
        return ['page' => $schema->integer()->description('Page of the history, 1 for the newest.')];
    }

    protected function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1', 'max:100000']];
    }

    protected function run(array $input): array
    {
        $db = DB::connection(config('tenancy.database.central_connection'));
        $user = $this->session()->user->getKey();
        $account = $db->table('wallet_accounts')->where('user_id', $user)->first();
        if (! $account) {
            return ['balance' => Money::format(0), 'can_be_spent' => Money::format(0), 'history' => [], 'note' => 'This wallet has not been used yet.'];
        }
        $money = static fn (int|string $minor): string => Money::format($minor, (string) $account->currency);
        $page = (int) ($input['page'] ?? 1);

        return [
            'balance' => $money($account->balance_minor), 'can_be_spent' => $money($this->wallet->spendable($account)), 'security_hold' => $money($account->security_fee_minor),
            // Never where the money goes.
            'open_withdrawals' => $db->table('wallet_withdrawals')->where('user_id', $user)->whereNull('reviewed_at')->orderByDesc('created_at')->limit(20)->get(['amount_minor', 'kind', 'status', 'created_at'])
                ->map(static fn (object $w): array => ['amount' => $money($w->amount_minor), 'kind' => $w->kind, 'status' => $w->status, 'asked_at' => (string) $w->created_at])->all(),
            'history' => $db->table('wallet_ledger')->where('user_id', $user)->orderByDesc('id')->forPage($page, self::PER_PAGE)->get(['delta_minor', 'balance_after_minor', 'source_type', 'created_at'])
                ->map(static fn (object $l): array => ['at' => (string) $l->created_at, 'change' => $money($l->delta_minor), 'balance' => $money($l->balance_after_minor), 'what' => str_replace('_', ' ', $l->source_type)])->all(),
            'page' => $page, 'pages' => max(1, (int) ceil($db->table('wallet_ledger')->where('user_id', $user)->count() / self::PER_PAGE)),
        ];
    }
}
