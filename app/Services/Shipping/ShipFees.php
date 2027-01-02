<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Shipping\Parcel;
use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the platform takes for each order a seller sends with a courier of their own: one fee for everybody, and another
 * one for a person where the platform owner set it. It comes out of the owner's wallet when the booking is asked for, and
 * goes back when the parcel was not booked or is cancelled before pickup.
 */
final class ShipFees
{
    public const SETTING = 'parcel_fees';

    public const TAKEN = 'parcel_fee';

    public const GIVEN_BACK = 'parcel_fee_back';

    /** With the platform's own courier (OwnCourier): the delivery itself, money held for a return, corrections and collected cash. */
    public const SHIP = 'parcel_ship';

    public const SHIP_BACK = 'parcel_ship_back';

    public const HOLD = 'parcel_hold';

    public const HOLD_BACK = 'parcel_hold_back';

    public const CORRECTION = 'parcel_correction';

    public const CASH = 'parcel_cash';

    public function __construct(private readonly PlatformSettingsRepository $settings, private readonly WalletService $wallet) {}

    public function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** @return array{prepaid: int, cod: int} */
    public function standard(): array
    {
        $saved = $this->settings->read(self::SETTING);

        return ['prepaid' => max(0, (int) ($saved['prepaid_minor'] ?? 0)), 'cod' => max(0, (int) ($saved['cod_minor'] ?? 0))];
    }

    /** @return array{prepaid: int, cod: int, credit: int, blocked: bool, own: bool} */
    public function of(?int $userId): array
    {
        $own = $userId === null ? null : $this->db()->table('ship_terms')->where('user_id', $userId)->first();
        $standard = $this->standard();

        return ['prepaid' => (int) ($own->prepaid_minor ?? $standard['prepaid']), 'cod' => (int) ($own->cod_minor ?? $standard['cod']), 'credit' => max(0, (int) ($own->credit_minor ?? 0)),
            'blocked' => (bool) ($own->blocked ?? false), 'own' => $own !== null && ($own->prepaid_minor !== null || $own->cod_minor !== null)];
    }

    /** Money there is for fees: what the wallet can spend, and below zero as far as this person was allowed. */
    public function available(int $userId): int
    {
        return $this->wallet->spendable($this->wallet->account(User::query()->findOrFail($userId)), $this->of($userId)['credit']);
    }

    /** Takes the fee of a parcel that is being made. Call in the transaction that makes it. */
    public function take(Parcel $parcel): void
    {
        if ($parcel->fee_minor <= 0 || $parcel->payer_id === null) {
            return;
        }
        $wallet = $this->wallet->lock($parcel->payer_id);
        $credit = $this->of($parcel->payer_id)['credit'];
        if ($parcel->fee_minor > $this->wallet->spendable($wallet, $credit)) {
            throw ValidationException::withMessages(['wallet' => 'The fee for this parcel is '.Money::format($parcel->fee_minor).', and your wallet has '.Money::format($this->wallet->spendable($wallet, $credit)).' to spend. Add money, then send it.']);
        }
        $this->wallet->move($wallet, -$parcel->fee_minor, self::TAKEN, $parcel->uid, $credit);
        $parcel->update(['fee_state' => Parcel::FEE_PAID]);
    }

    /** Gives it back, once. Returns what went back. */
    public function giveBack(Parcel $parcel): int
    {
        return $this->db()->transaction(function () use ($parcel): int {
            $now = Parcel::query()->lockForUpdate()->find($parcel->id);
            if ($now === null || $now->fee_state !== Parcel::FEE_PAID || $now->payer_id === null) {
                return 0;
            }
            $wallet = $this->wallet->lock($now->payer_id);
            $this->wallet->move($wallet, $now->fee_minor, $now->isOurs() ? self::SHIP_BACK : self::GIVEN_BACK, $now->uid);
            $held = $now->hold_state === Parcel::HELD ? $now->hold_minor : 0;
            $held > 0 && $this->wallet->move($wallet, $held, self::HOLD_BACK, $now->uid);
            $now->update(['fee_state' => Parcel::FEE_BACK] + ($held > 0 ? ['hold_state' => 'back'] : []));
            $parcel->fee_state = Parcel::FEE_BACK;
            $parcel->hold_state = $now->hold_state;
            $parcel->syncOriginalAttributes(['fee_state', 'hold_state']);

            return $now->fee_minor + $held;
        });
    }

    public function saveStandard(int $prepaid, int $cod, int $by): void
    {
        $this->settings->write(self::SETTING, ['prepaid_minor' => $prepaid, 'cod_minor' => $cod], $by);
    }

    /** @param array{prepaid_minor: ?int, cod_minor: ?int, credit_minor: int, blocked: bool, note: ?string} $terms */
    public function saveFor(int $userId, array $terms, int $by): void
    {
        $this->db()->table('ship_terms')->updateOrInsert(['user_id' => $userId], $terms + ['updated_by' => $by, 'updated_at' => now(), 'created_at' => now()]);
    }
}
